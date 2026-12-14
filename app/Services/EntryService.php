<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\ProcessPayoutJob;
use App\Models\Campaign;
use App\Models\CampaignContestDetail;
use App\Models\CampaignPitchDetail;
use App\Models\CampaignRippleDetail;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\EntryEditRequest;
use App\Models\EntryRippleEarning;
use App\Models\Payout;
use App\Notifications\EntryApproved;
use App\Notifications\EntryEditRequested;
use App\Notifications\EntryLive;
use App\Notifications\EntryNotSelected;
use App\Notifications\EntryRejected;
use App\Notifications\EntrySubmitted;
use App\Notifications\EntryWon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class EntryService
{
    public function __construct(
        private readonly PayoutService $payoutService,
        private readonly ReferralService $referralService,
        private readonly ProductFulfillmentService $productFulfillment,
        private readonly EscrowService $escrow,
    ) {}

    /**
     * Create or update a draft entry for a creator.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveDraft(CreatorProfile $creator, Campaign $campaign, array $data): Entry
    {
        $this->validateCanSubmit($creator, $campaign);

        return DB::transaction(function () use ($creator, $campaign, $data) {
            // A submitted entry is never turned back into a draft: resubmitting
            // it would send it through review (and payment) a second time.
            // Edits after submission go through the brand's edit request.
            $submitted = Entry::where('campaign_id', $campaign->id)
                ->where('creator_profile_id', $creator->id)
                ->where('status', '!=', 'draft')
                ->exists();

            abort_if($submitted, 403, 'You have already submitted an entry for this campaign.');

            $entry = Entry::updateOrCreate(
                [
                    'campaign_id' => $campaign->id,
                    'creator_profile_id' => $creator->id,
                ],
                [
                    'type' => $campaign->type,
                    'content_type_id' => $data['content_type_id'] ?? null,
                    'video_url' => $data['video_url'] ?? null,
                    'video_duration_sec' => $data['video_duration_sec'] ?? null,
                    'caption' => $data['caption'] ?? null,
                    'tags' => $data['tags'] ?? [],
                    'requirements_acknowledged' => $data['requirements_acknowledged'] ?? false,
                    'status' => 'draft',
                ]
            );

            if (! empty($data['platform_ids'])) {
                $entry->platforms()->sync($data['platform_ids']);
            }

            if ($campaign->productPolicy !== null) {
                $this->productFulfillment->linkEntry($entry);
            }

            // Record consent once; it is never silently withdrawn by a later save.
            if ($campaign->ad_usage_rights
                && ! empty($data['usage_rights_accepted'])
                && $entry->usage_rights_accepted_at === null) {
                $entry->update(['usage_rights_accepted_at' => now()]);
            }

            if ($campaign->type === 'pitch' && isset($data['proposed_bid'])) {
                $entry->pitchDetails()->updateOrCreate(
                    ['entry_id' => $entry->id],
                    [
                        'proposed_bid' => $data['proposed_bid'],
                        'pitch' => $data['pitch_text'] ?? null,
                    ]
                );
            }

            return $entry;
        });
    }

    /**
     * Submit a draft entry for review.
     *
     * @param  array<string, mixed>  $data
     */
    public function submit(CreatorProfile $creator, Campaign $campaign, array $data): Entry
    {
        $entry = DB::transaction(function () use ($creator, $campaign, $data) {
            $entry = $this->saveDraft($creator, $campaign, $data);

            abort_unless(
                $entry->requirements_acknowledged,
                422,
                'You must acknowledge all requirements before submitting.'
            );

            abort_unless(
                ! $campaign->ad_usage_rights || $entry->usage_rights_accepted_at !== null,
                422,
                'You must accept the ad usage rights for this campaign before submitting.'
            );

            $entry->update([
                'status' => 'pending_review',
                'submitted_at' => now(),
            ]);

            // Resubmitting answers the brand's open edit request (the wizard
            // resubmits through here).
            $entry->editRequests()
                ->where('status', 'pending')
                ->update(['status' => 'addressed', 'addressed_at' => now()]);

            $entry = $entry->fresh();

            // Notify the brand
            $brandUser = $campaign->brand->user ?? null;
            if ($brandUser) {
                $brandUser->notify(new EntrySubmitted($entry));
            }

            return $entry;
        });

        // Qualify any pending creator referral on first entry submitted. Runs
        // after commit so a reward failure can never undo the submission.
        $this->referralService->qualify($entry->creator->user);

        return $entry;
    }

    /**
     * Approve a Ripple entry — triggers initial fee payout, marks as approved.
     * The fee must fit in what is left of the campaign budget; a $0 fee
     * creates no payout.
     */
    public function approveRipple(Entry $entry): Entry
    {
        abort_unless($entry->type === 'ripple', 403, 'This entry is not a Ripple entry.');
        abort_unless($entry->status === 'pending_review', 403, 'Only pending entries can be approved.');

        $payout = null;

        $entry = DB::transaction(function () use ($entry, &$payout) {
            // Locking the terms serialises approvals, so two can't both spend
            // the last of the budget, and waits for a cancel in progress.
            $rippleDetails = CampaignRippleDetail::where('campaign_id', $entry->campaign_id)
                ->lockForUpdate()
                ->first();

            $this->ensureCampaignIsRunning($entry->campaign_id);

            $gross = bcadd((string) ($rippleDetails?->initial_fee ?? '0'), '0', 2);

            if ($rippleDetails) {
                $remaining = bcsub((string) $rippleDetails->total_budget, (string) $rippleDetails->budget_spent, 2);

                abort_if(
                    bccomp($gross, $remaining, 2) > 0,
                    422,
                    'There is not enough budget left in this campaign to pay another upfront fee.',
                );
            }

            $this->claimStatus($entry, ['pending_review'], [
                'status' => 'approved',
                'approved_at' => now(),
            ], 'Only pending entries can be approved.');

            if ($rippleDetails && bccomp($gross, '0', 2) > 0) {
                $payout = $this->payoutService->createPayout($entry, 'ripple_initial_fee', $gross);

                EntryRippleEarning::create([
                    'entry_id' => $entry->id,
                    'campaign_ripple_details_id' => $rippleDetails->id,
                    'milestone_number' => 0,
                    'views_at_milestone' => 0,
                    'amount' => $gross,
                    'type' => 'initial_fee',
                    'triggered_at' => now(),
                    'payout_id' => $payout->id,
                ]);

                $rippleDetails->increment('budget_spent', (float) $gross);
            }

            return $entry->fresh();
        });

        if ($payout) {
            ProcessPayoutJob::dispatch($payout->id);
        }

        // Notify creator
        $creatorUser = $entry->creator->user ?? null;
        if ($creatorUser) {
            $creatorUser->notify(new EntryApproved($entry));
        }

        return $entry;
    }

    /**
     * Approve a Pitch entry — accept the bid, lock escrow.
     *
     * The accepted bid (the proposed bid unless the brand names another
     * price) must sit inside the brand's bid range and, together with every
     * other accepted bid, inside the budget cap held in escrow.
     */
    public function approvePitch(Entry $entry, ?float $acceptedBid = null): Entry
    {
        abort_unless($entry->type === 'pitch', 403, 'This entry is not a Pitch entry.');
        abort_unless($entry->status === 'pending_review', 403, 'Only pending entries can be approved.');

        $entry = DB::transaction(function () use ($entry, $acceptedBid) {
            // Locking the terms serialises acceptances, so two can't share the
            // last of the budget, and waits for a cancel in progress.
            $terms = CampaignPitchDetail::where('campaign_id', $entry->campaign_id)
                ->lockForUpdate()
                ->first();

            $this->ensureCampaignIsRunning($entry->campaign_id);

            $pitchDetails = $entry->pitchDetails;
            $bid = number_format($acceptedBid ?? (float) ($pitchDetails?->proposed_bid ?? 0), 2, '.', '');

            $this->ensureBidFitsTerms($entry, $terms, $bid);

            $this->claimStatus($entry, ['pending_review'], [
                'status' => 'approved',
                'approved_at' => now(),
            ], 'Only pending entries can be approved.');

            if ($pitchDetails) {
                $pitchDetails->update([
                    'accepted_bid' => $bid,
                    'bid_accepted_at' => now(),
                ]);
            }

            return $entry->fresh();
        });

        // Notify creator
        $creatorUser = $entry->creator->user ?? null;
        if ($creatorUser) {
            $creatorUser->notify(new EntryApproved($entry));
        }

        return $entry;
    }

    /**
     * Pay a live Pitch deal that has no payment yet. Posting pays a deal
     * automatically (see markLive), so this is only a fallback — e.g. for
     * entries that went live before automatic payment existed. A deal is
     * never paid twice.
     */
    public function confirmPitchLive(Entry $entry): Entry
    {
        abort_unless($entry->type === 'pitch', 403);
        abort_unless($entry->status === 'live', 403, 'Entry must be live before confirming.');

        $payout = DB::transaction(function () use ($entry): Payout {
            // One payment per deal, even if the button is clicked twice at once.
            Entry::whereKey($entry->id)->lockForUpdate()->first();

            abort_if($this->hasPitchPayment($entry), 403, 'This deal has already been paid.');

            $gross = number_format((float) ($entry->pitchDetails?->accepted_bid ?? 0), 2, '.', '');

            abort_unless((float) $gross > 0, 422, 'This deal has no accepted price to pay.');

            $this->ensureEscrowCanStillPay($entry->campaign, $gross);

            return $this->payoutService->createPayout($entry, 'pitch_payment', $gross);
        });

        ProcessPayoutJob::dispatch($payout->id);

        return $entry->fresh();
    }

    /**
     * Mark an entry as live (creator has posted publicly).
     * For Pitch entries, automatically releases the payout on posting, so the
     * creator must give the link to the post.
     *
     * @param  array<string, string|null>  $platformUrls  platform id => posted URL
     */
    public function markLive(Entry $entry, array $platformUrls = []): Entry
    {
        abort_unless(
            in_array($entry->status, ['approved', 'won']),
            403,
            'Only approved or winning entries can go live.'
        );

        $platformUrls = array_filter($platformUrls, fn (?string $url): bool => filled($url));

        if (
            $entry->type === 'pitch'
            && $platformUrls === []
            && ! $entry->platforms()->whereNotNull('entry_platforms.posted_url')->exists()
        ) {
            throw ValidationException::withMessages([
                'platform_urls' => 'Add the link to your live post before marking it as live.',
            ]);
        }

        $payout = null;

        $entry = DB::transaction(function () use ($entry, $platformUrls, &$payout) {
            // Claimed in one statement, so a double submit can't pay twice.
            $this->claimStatus($entry, ['approved', 'won'], [
                'status' => 'live',
                'live_at' => now(),
            ], 'Only approved or winning entries can go live.');

            foreach ($platformUrls as $platformId => $url) {
                $entry->platforms()->updateExistingPivot($platformId, [
                    'posted_url' => $url,
                ]);
            }

            // Auto-release payout for Pitch entries on posting
            if ($entry->type === 'pitch' && ! $this->hasPitchPayment($entry)) {
                $pitchDetails = $entry->pitchDetails ?? $entry->load('pitchDetails')->pitchDetails;
                $gross = number_format((float) ($pitchDetails?->accepted_bid ?? 0), 2, '.', '');

                if ((float) $gross > 0) {
                    $this->ensureEscrowCanStillPay($entry->campaign, $gross);
                    $payout = $this->payoutService->createPayout($entry, 'pitch_payment', $gross);
                }
            }

            return $entry->fresh();
        });

        if ($payout) {
            ProcessPayoutJob::dispatch($payout->id);
        }

        // Notify brand that the content is live
        $brandUser = $entry->campaign?->brand?->user;
        if ($brandUser) {
            $brandUser->notify(new EntryLive($entry));
        }

        return $entry;
    }

    /**
     * Select a winner for a Contest campaign.
     */
    public function selectContestWinner(Campaign $campaign, Entry $entry): Entry
    {
        abort_unless($campaign->type === 'contest', 403, 'Only contest campaigns have winners.');
        abort_unless(
            in_array($campaign->status, ['active', 'closed']),
            403,
            'Campaign must be active or closed to select a winner.'
        );
        abort_unless(
            $entry->campaign_id === $campaign->id,
            404,
            'Entry does not belong to this campaign.'
        );
        abort_unless(
            $entry->status === 'pending_review',
            403,
            'Only pending entries can be selected as winners.'
        );

        $payouts = DB::transaction(function () use ($campaign, $entry): array {
            // Locking the contest terms serialises winner picks with the prize
            // split, the deadline job and cancelling, so the prize is paid once.
            $contestDetails = CampaignContestDetail::where('campaign_id', $campaign->id)
                ->lockForUpdate()
                ->first();

            // Read under the lock: another pick, the split or a cancel may have
            // committed since this request loaded the campaign.
            abort_unless(
                in_array(Campaign::whereKey($campaign->id)->value('status'), ['active', 'closed'], true)
                    && ($contestDetails?->isUndecided() ?? true),
                403,
                'Campaign must be active or closed to select a winner.'
            );

            $this->claimStatus($entry, ['pending_review'], ['status' => 'won'], 'Only pending entries can be selected as winners.');

            if ($contestDetails) {
                $contestDetails->update([
                    'winner_entry_id' => $entry->id,
                    'winner_selected_at' => now(),
                ]);
            }

            $campaign->entries()
                ->where('id', '!=', $entry->id)
                ->where('status', 'pending_review')
                ->update(['status' => 'not_selected']);

            $gross = number_format((float) ($contestDetails?->prize_amount ?? 0), 2, '.', '');
            $collected = [$this->payoutService->createPayout($entry, 'contest_prize', $gross)];

            if ($contestDetails && (float) ($contestDetails->runner_up_prize ?? 0) > 0) {
                $runnerUp = $campaign->entries()
                    ->where('id', '!=', $entry->id)
                    ->where('status', 'not_selected')
                    ->first();

                if ($runnerUp) {
                    $ruGross = number_format((float) $contestDetails->runner_up_prize, 2, '.', '');
                    $collected[] = $this->payoutService->createPayout($runnerUp, 'contest_runner_up', $ruGross);
                }
            }

            $campaign->update(['status' => 'completed']);

            return $collected;
        });

        foreach ($payouts as $payout) {
            ProcessPayoutJob::dispatch($payout->id);
        }

        // e.g. a runner-up prize with no second entry goes back to the brand.
        $this->escrow->refundUnawardedPrize($campaign);

        $fresh = $entry->fresh();

        // Notify contest winner
        $creatorUser = $fresh->creator->user ?? null;
        if ($creatorUser) {
            $creatorUser->notify(new EntryWon($fresh));
        }

        // Notify all non-selected creators
        $campaign->entries()
            ->where('id', '!=', $entry->id)
            ->where('status', 'not_selected')
            ->with('creator.user', 'campaign')
            ->get()
            ->each(function ($notSelected): void {
                $notSelected->creator?->user?->notify(new EntryNotSelected($notSelected));
            });

        return $fresh;
    }

    /**
     * Reject an entry with a reason.
     */
    public function reject(Entry $entry, string $reason): Entry
    {
        abort_unless(
            $entry->status === 'pending_review',
            403,
            'Only pending entries can be rejected.'
        );

        $entry->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
        ]);

        $entry = $entry->fresh();

        // Notify creator
        $creatorUser = $entry->creator->user ?? null;
        if ($creatorUser) {
            $creatorUser->notify(new EntryRejected($entry));
        }

        return $entry;
    }

    /**
     * Create an edit request on an entry.
     */
    public function requestEdit(Entry $entry, int|string $requestedByUserId, string $notes): EntryEditRequest
    {
        abort_unless(
            $entry->status === 'pending_review',
            403,
            'Edit requests can only be made on pending entries.'
        );

        $editRequest = $entry->editRequests()->create([
            'requested_by_user_id' => $requestedByUserId,
            'notes' => $notes,
            'status' => 'pending',
        ]);

        $entry->update(['status' => 'draft']);

        // Notify creator
        $creatorUser = $entry->creator->user ?? null;
        if ($creatorUser) {
            $creatorUser->notify(new EntryEditRequested($editRequest->load('entry.campaign')));
        }

        return $editRequest;
    }

    /**
     * Mark an edit request as addressed and resubmit.
     */
    public function addressEditRequest(Entry $entry, EntryEditRequest $editRequest): Entry
    {
        $editRequest->update([
            'status' => 'addressed',
            'addressed_at' => now(),
        ]);

        $entry->update([
            'status' => 'pending_review',
            'submitted_at' => now(),
        ]);

        return $entry->fresh();
    }

    /**
     * Get entries for a campaign (brand review dashboard).
     *
     * @param  string|null  $search  Matches creator display name or account name.
     * @param  string  $sort  One of: newest, oldest, views, bid.
     */
    public function campaignEntries(
        Campaign $campaign,
        ?string $status = null,
        int $perPage = 15,
        ?string $search = null,
        string $sort = 'newest',
    ): LengthAwarePaginator {
        $query = $campaign->entries()
            ->with([
                'creator.user.socialAccounts.platform:id,name,slug',
                'creator.niches',
                'contentType',
                'platforms',
                'pitchDetails',
                'editRequests' => fn ($q) => $q->latest(),
            ])
            ->where('status', '!=', 'draft');

        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== null && $search !== '') {
            $query->whereHas('creator', fn ($q) => $q
                ->where('display_name', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
            );
        }

        match ($sort) {
            'oldest' => $query->orderBy('submitted_at'),
            'views' => $query->orderByDesc(
                DB::table('entry_platforms')
                    ->selectRaw('coalesce(sum(verified_view_count), 0)')
                    ->whereColumn('entry_platforms.entry_id', 'entries.id')
            ),
            'bid' => $query->orderByDesc(
                DB::table('entry_pitch_details')
                    ->selectRaw('coalesce(max(proposed_bid), 0)')
                    ->whereColumn('entry_pitch_details.entry_id', 'entries.id')
            ),
            default => $query->latest('submitted_at'),
        };

        return $query->paginate($perPage);
    }

    /**
     * Get entries for a creator (my entries).
     */
    public function creatorEntries(CreatorProfile $creator, ?string $status = null, int $perPage = 12): LengthAwarePaginator
    {
        $query = $creator->entries()
            ->with(['campaign.brand', 'contentType', 'platforms', 'pitchDetails'])
            ->latest();

        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }

        return $query->paginate($perPage);
    }

    /**
     * Load an entry with all relationships for display.
     */
    public function loadFullEntry(Entry $entry): Entry
    {
        return $entry->load([
            'campaign.brand',
            'campaign.platforms',
            'campaign.contentTypes',
            'campaign.contestDetails',
            'campaign.rippleDetails',
            'campaign.pitchDetails',
            'creator.user.socialAccounts.platform',
            'creator.niches',
            'contentType',
            'platforms',
            'pitchDetails',
            'rippleEarnings',
            'editRequests.requestedBy',
            'payouts',
        ]);
    }

    /**
     * Validate that a creator can submit to a campaign. Public so controllers
     * can check before storing an upload.
     */
    public function validateCanSubmit(CreatorProfile $creator, Campaign $campaign): void
    {
        abort_unless(
            in_array($campaign->status, ['active', 'closed']),
            403,
            'This campaign is not accepting entries.'
        );

        // Product campaigns: the creator must be hired and holding the product.
        // A hired creator keeps the right to deliver after the campaign closes.
        $hiredForProduct = $this->productFulfillment->assertCanSubmit($creator, $campaign) !== null;

        if ($campaign->status === 'closed' && ! $hiredForProduct) {
            // Allow saving drafts of existing entries but not new submissions
            $hasExisting = Entry::where('campaign_id', $campaign->id)
                ->where('creator_profile_id', $creator->id)
                ->exists();
            abort_unless($hasExisting, 403, 'This campaign is closed and not accepting new entries.');
        }

        // Deadline enforcement: no new entries once the deadline has passed.
        // Existing entries may still be edited (e.g. after an edit request)
        // and hired product creators may still deliver.
        if (
            config('features.deadline_enforcement')
            && $campaign->deadline !== null
            && $campaign->deadline->isPast()
            && ! $hiredForProduct
        ) {
            $hasExisting = Entry::where('campaign_id', $campaign->id)
                ->where('creator_profile_id', $creator->id)
                ->exists();
            abort_unless($hasExisting, 403, 'The deadline for this campaign has passed.');
        }

        // For Pitch campaigns, check that the creator has an approved application
        if ($campaign->type === 'pitch') {
            $hasApproved = $campaign->applications()
                ->where('creator_profile_id', $creator->id)
                ->where('status', 'approved')
                ->exists();
            abort_unless($hasApproved, 403, 'You need an approved application before submitting to this Pitch campaign.');
        }

        // Check max creators limit (creators the brand already hired and
        // shipped a product to are exempt — the brand chose them).
        if ($campaign->max_creators !== null && ! $hiredForProduct) {
            $approvedCount = $campaign->entries()
                ->whereNotIn('status', ['draft', 'rejected', 'not_selected', 'disqualified'])
                ->where('creator_profile_id', '!=', $creator->id)
                ->count();

            $hasExisting = $campaign->entries()
                ->where('creator_profile_id', $creator->id)
                ->exists();

            if (! $hasExisting && $approvedCount >= $campaign->max_creators) {
                abort(403, 'This campaign has reached its maximum number of creators.');
            }
        }
    }

    /**
     * Entries can only be approved while the campaign runs: a cancelled
     * campaign's budget has gone back to the brand. Call it holding the
     * campaign's terms lock: the status is read fresh, because a cancel may
     * have committed since the campaign was loaded.
     */
    private function ensureCampaignIsRunning(string $campaignId): void
    {
        abort_unless(
            in_array(Campaign::whereKey($campaignId)->value('status'), ['active', 'closed'], true),
            403,
            'This campaign is no longer running.'
        );
    }

    /**
     * Move an entry from one of the given statuses in a single conditional
     * update, so two requests racing on the same entry can't both act on it.
     *
     * @param  list<string>  $from
     * @param  array<string, mixed>  $values
     */
    private function claimStatus(Entry $entry, array $from, array $values, string $message): void
    {
        $claimed = Entry::whereKey($entry->id)->whereIn('status', $from)->update($values);

        abort_if($claimed === 0, 403, $message);

        $entry->forceFill($values)->syncOriginalAttributes(array_keys($values));
    }

    /**
     * An accepted bid must sit inside the brand's bid range and, with the
     * campaign's other accepted bids, inside the budget cap held in escrow.
     *
     * @throws ValidationException
     */
    private function ensureBidFitsTerms(Entry $entry, ?CampaignPitchDetail $terms, string $bid): void
    {
        if (bccomp($bid, '0', 2) <= 0) {
            $this->refuseBid('Enter the amount to accept.');
        }

        if ($terms?->min_bid !== null && bccomp($bid, (string) $terms->min_bid, 2) < 0) {
            $this->refuseBid("The accepted bid must be at least {$this->money($terms->min_bid)}, the campaign's minimum bid.");
        }

        if ($terms?->max_bid !== null && bccomp($bid, (string) $terms->max_bid, 2) > 0) {
            $this->refuseBid("The accepted bid can't be more than {$this->money($terms->max_bid)}, the campaign's maximum bid.");
        }

        // Escrow holds the budget cap, so accepted bids can never add up to more.
        $committed = number_format((float) DB::table('entry_pitch_details')
            ->join('entries', 'entries.id', '=', 'entry_pitch_details.entry_id')
            ->where('entries.campaign_id', $entry->campaign_id)
            ->where('entries.id', '!=', $entry->id)
            ->whereIn('entries.status', ['approved', 'live'])
            ->sum('entry_pitch_details.accepted_bid'), 2, '.', '');

        $left = bcsub((string) ($terms?->budget_cap ?? '0'), $committed, 2);

        if (bccomp($bid, $left, 2) > 0) {
            $left = bccomp($left, '0', 2) > 0 ? $left : '0';
            $this->refuseBid("Accepting this bid would go over the campaign budget: {$this->money($left)} is left.");
        }
    }

    /**
     * @throws ValidationException
     */
    private function refuseBid(string $message): never
    {
        throw ValidationException::withMessages(['accepted_bid' => $message]);
    }

    /**
     * After a cancellation only the money still in escrow (accepted bids
     * are kept back) can be paid out.
     */
    private function ensureEscrowCanStillPay(?Campaign $campaign, string $gross): void
    {
        if ($campaign?->status !== 'cancelled') {
            return;
        }

        abort_if(
            bccomp($this->escrow->unspentAmount($campaign), $gross, 2) < 0,
            403,
            'This campaign was cancelled and its budget refunded, so this deal can no longer be paid.'
        );
    }

    private function hasPitchPayment(Entry $entry): bool
    {
        return Payout::where('entry_id', $entry->id)
            ->where('payout_type', 'pitch_payment')
            ->exists();
    }

    private function money(string|float|int $amount): string
    {
        return '$'.number_format((float) $amount, 2);
    }
}
