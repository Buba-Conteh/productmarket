<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CampaignContestDetail;
use App\Models\CampaignPitchDetail;
use App\Models\CampaignRippleDetail;
use App\Models\EscrowTransaction;
use App\Models\PlatformSetting;
use App\Notifications\CampaignCancelled;
use App\Notifications\CampaignClosed;
use App\Services\Social\ViewSyncService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Exceptions\IncompletePayment;
use RuntimeException;
use Stripe\Exception\ApiErrorException;

final class CampaignService
{
    /** @var list<string> */
    private const array CANCELLABLE_STATUSES = ['draft', 'active', 'closed', 'pending_escrow'];

    /** Closed Ripple campaign: live posts still earn. */
    public const string CLOSING_EARNING = 'earning';

    /** Earning period over, but a hired creator still has to deliver. */
    public const string CLOSING_PRODUCTS = 'products';

    /** Earning period over: final view check, then the refund. */
    public const string CLOSING_FINISHING = 'finishing';

    /** Longest the view check before a cancellation may start new requests. */
    private const int FINAL_VIEW_CHECK_SECONDS = 15;

    public function __construct(
        private readonly ProductFulfillmentService $productFulfillment,
        private readonly ProductFundingService $productFunding,
        private readonly EscrowService $escrow,
    ) {}

    /**
     * Create a new campaign in draft status.
     *
     * @param  array<string, mixed>  $data
     */
    public function createDraft(BrandProfile $brand, array $data): Campaign
    {
        return DB::transaction(function () use ($brand, $data) {
            $settings = PlatformSetting::current();

            $campaign = $brand->campaigns()->create([
                'type' => $data['type'],
                'title' => $data['title'],
                'brief' => $data['brief'] ?? '',
                'requirements' => $data['requirements'] ?? [],
                'required_hashtags' => $data['required_hashtags'] ?? [],
                'target_regions' => $data['target_regions'] ?? null,
                'inspiration_links' => $data['inspiration_links'] ?? [],
                'platform_fee_pct' => $settings->platform_fee_pct ?? 15.00,
                'status' => 'draft',
                'deadline' => $data['deadline'] ?? null,
                'max_creators' => $data['max_creators'] ?? null,
                'ai_brief_used' => $data['ai_brief_used'] ?? false,
                'ad_usage_rights' => (bool) ($data['ad_usage_rights'] ?? false),
            ]);

            if (! empty($data['platform_ids'])) {
                $campaign->platforms()->sync($data['platform_ids']);
            }

            if (! empty($data['content_type_ids'])) {
                $campaign->contentTypes()->sync($data['content_type_ids']);
            }

            $this->syncTypeDetails($campaign, $data);

            $this->productFulfillment->syncPolicy($campaign, $data['product_policy'] ?? null);

            return $campaign;
        });
    }

    /**
     * Update a campaign. Draft campaigns allow all fields; active/closed campaigns
     * restrict changes to content fields only (financial terms are locked).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateCampaign(Campaign $campaign, array $data): Campaign
    {
        $editableStatuses = ['draft', 'active', 'closed'];
        abort_unless(in_array($campaign->status, $editableStatuses, true), 403, 'This campaign cannot be edited.');

        return DB::transaction(function () use ($campaign, $data) {
            $campaign->update([
                'title' => $data['title'] ?? $campaign->title,
                'brief' => $data['brief'] ?? $campaign->brief,
                'requirements' => $data['requirements'] ?? $campaign->requirements,
                'required_hashtags' => $data['required_hashtags'] ?? $campaign->required_hashtags,
                'target_regions' => $data['target_regions'] ?? $campaign->target_regions,
                'inspiration_links' => $data['inspiration_links'] ?? $campaign->inspiration_links,
                'deadline' => $data['deadline'] ?? $campaign->deadline,
                'max_creators' => $data['max_creators'] ?? $campaign->max_creators,
                'ai_brief_used' => $data['ai_brief_used'] ?? $campaign->ai_brief_used,
                'ad_usage_rights' => (bool) ($data['ad_usage_rights'] ?? $campaign->ad_usage_rights),
            ]);

            if (isset($data['platform_ids'])) {
                $campaign->platforms()->sync($data['platform_ids']);
            }

            if (isset($data['content_type_ids'])) {
                $campaign->contentTypes()->sync($data['content_type_ids']);
            }

            // Financial terms are only editable on draft campaigns
            if ($campaign->status === 'draft') {
                $this->syncTypeDetails($campaign, $data);
            }

            // Product terms are locked once published (no-op unless draft).
            $this->productFulfillment->syncPolicy($campaign, $data['product_policy'] ?? null);

            return $campaign->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @deprecated Use updateCampaign() instead
     */
    public function updateDraft(Campaign $campaign, array $data): Campaign
    {
        return $this->updateCampaign($campaign, $data);
    }

    /**
     * Publish a draft campaign — moves it to pending_escrow status.
     * For now (pre-Stripe escrow), we move directly to active.
     */
    public function publish(Campaign $campaign): Campaign
    {
        abort_unless($campaign->status === 'draft', 403, 'Only draft campaigns can be published.');

        $this->validateReadyToPublish($campaign);

        $escrowAmount = $this->calculateEscrowAmount($campaign);

        // Collect the escrow deposit from the brand BEFORE opening the DB
        // transaction (never make external API calls inside a transaction).
        $paymentIntentId = $this->fundEscrow($campaign, $escrowAmount);

        $published = DB::transaction(function () use ($campaign, $escrowAmount, $paymentIntentId) {
            EscrowTransaction::create([
                'campaign_id' => $campaign->id,
                'brand_profile_id' => $campaign->brand_profile_id,
                'total_held' => $escrowAmount,
                'total_released' => 0,
                'total_refunded' => 0,
                'stripe_payment_intent_id' => $paymentIntentId,
                'status' => 'held',
                'held_at' => now(),
            ]);

            $campaign->update([
                'status' => 'active',
                'published_at' => now(),
            ]);

            // Decided at publish, so campaigns already live keep running
            // past their deadline as they did before.
            if ($campaign->type === 'ripple' && config('features.ripple_closing_refund')) {
                $campaign->rippleDetails()->update(['auto_close_at_deadline' => true]);
            }

            return $campaign->fresh();
        });

        // Qualify any pending brand referral on first campaign published. Runs
        // after commit: the reward is a Stripe call that must not undo the publish.
        $brandUser = $published->brand?->user;
        if ($brandUser) {
            app(ReferralService::class)->qualify($brandUser);
        }

        return $published;
    }

    /**
     * Close a campaign — stops accepting new entries.
     *
     * With the closing refund on, closing a Ripple campaign also starts its
     * earning period; RippleClosingService ends it and refunds the unused
     * budget afterwards.
     */
    public function close(Campaign $campaign): Campaign
    {
        abort_unless($campaign->status === 'active', 403, 'Only active campaigns can be closed.');

        DB::transaction(function () use ($campaign): void {
            $this->lockTerms($campaign);

            // Conditional, so a cancel that committed after this campaign was
            // loaded isn't overwritten.
            $closed = Campaign::whereKey($campaign->id)->where('status', 'active')->update(['status' => 'closed']);
            abort_unless($closed === 1, 403, 'Only active campaigns can be closed.');

            if ($campaign->type === 'ripple' && config('features.ripple_closing_refund')) {
                $campaign->rippleDetails()->update([
                    'earning_ends_at' => now()->addDays(PlatformSetting::current()->days('ripple_earning_days')),
                    'review_reminder_sent_at' => null,
                ]);
            }
        });

        $fresh = $campaign->fresh();

        // Notify all creators who have non-draft entries
        $fresh->entries()
            ->whereNotIn('status', ['draft', 'rejected', 'disqualified'])
            ->with('creator.user')
            ->get()
            ->each(function ($entry) use ($fresh): void {
                $entry->creator?->user?->notify(new CampaignClosed($fresh));
            });

        return $fresh;
    }

    /**
     * Republish a closed or cancelled campaign — moves it back to active.
     * For cancelled campaigns a fresh escrow record is created.
     */
    public function republish(Campaign $campaign): Campaign
    {
        abort_unless(
            in_array($campaign->status, ['closed', 'cancelled']),
            403,
            'Only closed or cancelled campaigns can be republished.'
        );

        // It would be closed again within the hour.
        abort_if(
            $campaign->rippleDetails?->auto_close_at_deadline
                && $campaign->deadline?->isPast(),
            422,
            'The deadline for this campaign has passed. Set a new deadline before republishing it.'
        );

        $wasClosed = $campaign->status === 'closed';

        // A cancelled campaign had its escrow refunded, so republishing must
        // collect a deposit again — only what its earlier deposits no longer
        // cover. Charge before opening the transaction.
        $paymentIntentId = null;
        $escrowAmount = '0.00';
        if ($campaign->status === 'cancelled') {
            $escrowAmount = $this->republishEscrowAmount($campaign);

            if (bccomp($escrowAmount, '0', 2) > 0) {
                $paymentIntentId = $this->fundEscrow($campaign, (float) $escrowAmount);
            }
        }

        return DB::transaction(function () use ($campaign, $escrowAmount, $paymentIntentId, $wasClosed) {
            // A closed Ripple campaign may have ended since it was loaded; its
            // budget is then on its way back to the brand.
            if ($wasClosed) {
                $this->lockTerms($campaign);

                abort_unless(
                    Campaign::whereKey($campaign->id)->lockForUpdate()->value('status') === 'closed',
                    403,
                    'This campaign has ended and can no longer be republished.'
                );
            }

            if ($paymentIntentId !== null) {
                EscrowTransaction::create([
                    'campaign_id' => $campaign->id,
                    'brand_profile_id' => $campaign->brand_profile_id,
                    'total_held' => $escrowAmount,
                    'total_released' => 0,
                    'total_refunded' => 0,
                    'stripe_payment_intent_id' => $paymentIntentId,
                    'status' => 'held',
                    'held_at' => now(),
                ]);
            }

            $campaign->update(['status' => 'active']);

            if ($campaign->type === 'ripple') {
                $campaign->rippleDetails()->update(['earning_ends_at' => null, 'review_reminder_sent_at' => null]);
            }

            return $campaign->fresh();
        });
    }

    /**
     * Why the brand can't cancel (or end) this campaign right now, or null
     * when it can.
     *
     *  - An ended contest with entries awaiting a decision: creators did the
     *    work, so the prize can't go back to the brand until it decides.
     *  - A closed Ripple campaign in its earning period: creators were told
     *    they earn until then, and it refunds itself afterwards.
     */
    public function cancelBlockedReason(Campaign $campaign): ?string
    {
        if ($campaign->type === 'contest') {
            $ended = $campaign->status === 'closed'
                || ($campaign->status === 'active' && $campaign->deadline?->isPast());

            return $ended && $campaign->entries()->where('status', 'pending_review')->exists()
                ? 'This contest has ended and creators are waiting for a result. Pick a winner, or reject the remaining entries to get your prize money back.'
                : null;
        }

        return match ($this->rippleClosingStage($campaign)) {
            self::CLOSING_EARNING => "Creators keep earning until {$campaign->rippleDetails->earning_ends_at->toFormattedDayDateString()}. This campaign then ends by itself and your unused budget is refunded.",
            self::CLOSING_PRODUCTS => 'The earning period has ended, but a creator is still making content with your product. Once that job is settled, this campaign ends by itself and your unused budget is refunded.',
            self::CLOSING_FINISHING => 'The earning period has ended. We are checking the final views, then this campaign ends by itself and your unused budget is refunded.',
            default => null,
        };
    }

    /**
     * Where a closed Ripple campaign with an earning period stands, or null
     * for any other campaign. It stays closed for a while after the period
     * ends: RippleClosingService runs hourly and waits for product jobs and
     * the final view check.
     */
    public function rippleClosingStage(Campaign $campaign): ?string
    {
        $endsAt = $campaign->type === 'ripple' && $campaign->status === 'closed'
            ? $campaign->rippleDetails?->earning_ends_at
            : null;

        return match (true) {
            $endsAt === null => null,
            $endsAt->isFuture() => self::CLOSING_EARNING,
            $campaign->hasOpenProductJobs() => self::CLOSING_PRODUCTS,
            default => self::CLOSING_FINISHING,
        };
    }

    /**
     * Cancel a campaign — refunds unspent escrow budget to the brand.
     *
     * Money owed to creators is kept in escrow: payouts not yet transferred
     * and accepted Pitch bids not yet paid (an accepted bid is locked in
     * escrow). Nothing new is approved or paid after cancelling.
     *
     * The cancellation is claimed under the campaign's lock, so a second
     * click, an approval, a milestone payout or a winner pick can't act on
     * money that is being refunded. Stripe is asked for the refund after
     * the transaction; if it refuses, the cancellation is taken back.
     */
    public function cancel(Campaign $campaign): Campaign
    {
        abort_unless(
            in_array($campaign->status, self::CANCELLABLE_STATUSES, true),
            403,
            'This campaign cannot be cancelled.'
        );

        $blocked = $this->cancelBlockedReason($campaign);
        abort_if($blocked !== null, 403, (string) $blocked);

        $this->recordFinalViews($campaign);

        $claim = DB::transaction(fn (): array => $this->claimCancellation($campaign));

        $this->refundCancellation($campaign, $claim);

        $cancelled = $campaign->refresh();

        // Return unreserved product reimbursement funds to the brand. Money
        // still reserved for authorized purchases is refunded later, as each
        // reservation is released (see ProductFundingService).
        $this->productFunding->refundAvailable($cancelled);

        // Notify all creators who have non-draft entries
        $cancelled->entries()
            ->whereNotIn('status', ['draft', 'rejected', 'disqualified'])
            ->with('creator.user')
            ->get()
            ->each(function ($entry) use ($cancelled): void {
                $entry->creator?->user?->notify(new CampaignCancelled($cancelled));
            });

        return $cancelled;
    }

    /**
     * Fund a campaign's escrow by charging the brand's default payment method into
     * the platform's Stripe balance (separate charges & transfers model — creators
     * are later paid via Connect transfers in PayoutService).
     *
     * Returns the Stripe PaymentIntent ID to store on the escrow transaction. In
     * stub mode returns a placeholder so local/dev/test flows work without a card.
     *
     * Aborts (422) with a brand-facing message if the brand has no payment method
     * or the charge fails / needs additional authentication.
     */
    private function fundEscrow(Campaign $campaign, float $amount): string
    {
        if (config('escrow.stub_mode', true)) {
            return 'pending_'.$campaign->id.'_'.now()->timestamp;
        }

        $brandUser = $campaign->brand?->user;

        abort_unless($brandUser?->hasStripeId(), 422, 'Brand user missing Stripe ID.');

        $billingService = app(BillingService::class);
        $paymentMethodId = $billingService->getPaymentMethodId($brandUser, 'brand');

        abort_unless(
            $paymentMethodId,
            422,
            'Add a billing payment method before publishing this campaign.',
        );

        try {
            // Off-session charge using subscription payment method (if subscribed) or default payment method.
            $payment = $brandUser->charge(
                (int) round($amount * 100),
                $paymentMethodId,
                [
                    'currency' => config('escrow.currency', 'usd'),
                    'off_session' => true,
                    'description' => "Escrow deposit for campaign {$campaign->id}",
                    'metadata' => [
                        'campaign_id' => $campaign->id,
                        'brand_profile_id' => $campaign->brand_profile_id,
                        'type' => 'escrow_deposit',
                    ],
                ],
            );

            return $payment->id;
        } catch (IncompletePayment $e) {
            Log::warning('Escrow charge requires authentication', [
                'campaign_id' => $campaign->id,
                'payment_intent' => $e->payment->id ?? null,
            ]);

            abort(422, 'Your bank requires additional authentication for this payment. Please update your card in billing and try again.');
        } catch (ApiErrorException $e) {
            Log::error('Escrow funding failed', [
                'campaign_id' => $campaign->id,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);

            abort(422, 'Escrow payment failed. Please check your payment method and try again.');
        }
    }

    /**
     * Check the views of a Ripple campaign's live posts before it is
     * cancelled, so milestones reached since the last scheduled sync are paid
     * rather than refunded. A post that can't be read keeps its last verified
     * views, and a slow platform can't hold the request up for long.
     */
    private function recordFinalViews(Campaign $campaign): void
    {
        if ($campaign->type !== 'ripple' || ! config('social_oauth.sync.enabled', true)) {
            return;
        }

        $views = app(ViewSyncService::class);
        $stopAt = now()->addSeconds(self::FINAL_VIEW_CHECK_SECONDS);

        $entries = $campaign->entries()
            ->whereIn('status', ['live', 'approved'])
            ->whereHas('platforms', fn ($q) => $q->whereNotNull('entry_platforms.posted_url'))
            ->with('creator')
            ->get();

        foreach ($entries as $entry) {
            if (now()->greaterThan($stopAt)) {
                Log::warning('Final view check ran out of time before cancelling', ['campaign_id' => $campaign->id]);

                return;
            }

            $views->syncEntry($entry);
        }
    }

    /**
     * Mark the campaign cancelled and record the refund of its latest
     * deposit (what is not owed to creators), under the campaign's lock.
     *
     * @return array{status: string, deposit: EscrowTransaction|null, refundable: string, refunded_at: CarbonInterface|null}
     */
    private function claimCancellation(Campaign $campaign): array
    {
        $this->lockTerms($campaign);

        // Read under the lock: another request may have just cancelled it.
        $status = (string) Campaign::whereKey($campaign->id)->lockForUpdate()->value('status');

        abort_unless(
            in_array($status, self::CANCELLABLE_STATUSES, true),
            403,
            'This campaign cannot be cancelled.'
        );

        $blocked = $this->cancelBlockedReason($campaign->fresh());
        abort_if($blocked !== null, 403, (string) $blocked);

        // Same order as EscrowService::release(), which also locks deposits.
        $deposit = EscrowTransaction::where('campaign_id', $campaign->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->last();

        $claim = ['status' => $status, 'deposit' => null, 'refundable' => '0.00', 'refunded_at' => null];

        if ($deposit !== null && $deposit->status !== 'refunded') {
            $claim['deposit'] = $deposit;
            $claim['refundable'] = $this->escrow->refundableOnCancel($campaign, $deposit);
            $claim['refunded_at'] = $deposit->refunded_at;

            $this->escrow->recordCancelRefund($deposit, $claim['refundable']);
        }

        Campaign::whereKey($campaign->id)->update(['status' => 'cancelled']);

        return $claim;
    }

    /**
     * Send the refund recorded by claimCancellation() to the brand's card.
     * If Stripe refuses it, the refund and the cancellation are taken back,
     * so the escrow never shows money it did not return and the brand can
     * try again. Placeholder deposits (escrow stub mode) hold no real money.
     *
     * @param  array{status: string, deposit: EscrowTransaction|null, refundable: string, refunded_at: CarbonInterface|null}  $claim
     */
    private function refundCancellation(Campaign $campaign, array $claim): void
    {
        $deposit = $claim['deposit'];

        if ($deposit === null || bccomp($claim['refundable'], '0', 2) <= 0) {
            return;
        }

        try {
            $refundId = $this->escrow->refundToBrand($deposit, $claim['refundable']);
        } catch (ApiErrorException|RuntimeException $e) {
            Log::error('Stripe escrow refund failed', [
                'escrow_id' => $deposit->id,
                'campaign_id' => $campaign->id,
                'refundable' => $claim['refundable'],
                'error' => $e->getMessage(),
            ]);

            DB::transaction(function () use ($campaign, $claim, $deposit): void {
                $this->lockTerms($campaign);

                Campaign::whereKey($campaign->id)
                    ->where('status', 'cancelled')
                    ->update(['status' => $claim['status']]);

                $this->escrow->undoCancelRefund($deposit, $claim['refundable'], $claim['refunded_at']);
            });

            abort(422, "We couldn't refund the campaign budget, so the campaign has not been cancelled. Please try again in a few minutes.");
        }

        if ($refundId !== null) {
            $deposit->update(['stripe_refund_id' => $refundId]);
        }
    }

    /**
     * Lock the campaign's terms row. Every action that commits or refunds
     * campaign money takes this lock first — approvals, milestone payouts,
     * winner picks, the prize split and cancelling — so they run one at a
     * time and each sees what the others did.
     */
    private function lockTerms(Campaign $campaign): void
    {
        $terms = match ($campaign->type) {
            'contest' => CampaignContestDetail::query(),
            'ripple' => CampaignRippleDetail::query(),
            'pitch' => CampaignPitchDetail::query(),
            default => null,
        };

        $terms?->where('campaign_id', $campaign->id)->lockForUpdate()->first();
    }

    /**
     * Paginated list of campaigns for a brand.
     */
    public function brandCampaigns(
        BrandProfile $brand,
        ?string $status = null,
        int $perPage = 12,
        ?string $search = null,
    ): LengthAwarePaginator {
        $query = $brand->campaigns()
            ->with([
                'platforms',
                'contentTypes',
                'contestDetails',
                'rippleDetails',
                'pitchDetails',
                'escrowTransaction:escrow_transactions.id,escrow_transactions.campaign_id,escrow_transactions.status,escrow_transactions.total_held,escrow_transactions.total_released,escrow_transactions.total_refunded',
                'productPolicy',
            ])
            ->withCount([
                'entries',
                'entries as pending_entries_count' => fn ($q) => $q->where('status', 'pending_review'),
            ])
            ->latest();

        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== null && $search !== '') {
            $query->where('title', 'like', '%'.$search.'%');
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Paginated list of active campaigns for creator discovery.
     *
     * @param  array<string, mixed>  $filters
     */
    public function discoveryCampaigns(array $filters = [], int $perPage = 12): LengthAwarePaginator
    {
        $query = Campaign::query()
            ->where('status', 'active')
            ->with([
                'brand',
                'platforms',
                'contentTypes',
                // Pay details drive the card's prize/budget and net-pay lines.
                'contestDetails',
                'rippleDetails',
                'pitchDetails',
                // Status only — powers the "Escrow funded" badge without
                // exposing Stripe IDs or amounts to creators.
                'escrowTransaction:escrow_transactions.id,escrow_transactions.campaign_id,escrow_transactions.status',
                // Powers the "Free product" badge.
                'productPolicy',
            ])
            ->withCount('entries');

        $this->applyDiscoveryFilters($query, $filters);

        $sortBy = $filters['sort'] ?? 'latest';
        match ($sortBy) {
            'deadline' => $query->orderByRaw('deadline IS NULL, deadline ASC'),
            'popular' => $query->orderBy('entries_count', 'desc'),
            default => $query->latest(),
        };

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Active campaign counts per type for the discovery type tabs.
     *
     * Every discovery filter except the type itself is applied, so each tab
     * shows how many results it would return with the current filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array{all: int, contest: int, ripple: int, pitch: int}
     */
    public function discoveryTypeCounts(array $filters = []): array
    {
        $query = Campaign::query()->where('status', 'active');

        $this->applyDiscoveryFilters($query, $filters, includeType: false);

        $counts = $query
            ->selectRaw('type, count(*) as aggregate')
            ->groupBy('type')
            ->pluck('aggregate', 'type')
            ->map(fn (mixed $count): int => (int) $count);

        return [
            'all' => (int) $counts->sum(),
            'contest' => $counts->get('contest', 0),
            'ripple' => $counts->get('ripple', 0),
            'pitch' => $counts->get('pitch', 0),
        ];
    }

    /**
     * Total active campaigns open to creators, regardless of filters.
     */
    public function openCampaignCount(): int
    {
        return Campaign::query()->where('status', 'active')->count();
    }

    /**
     * Apply the creator discovery filters shared by the feed and its counts.
     *
     * @param  Builder<Campaign>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyDiscoveryFilters(Builder $query, array $filters, bool $includeType = true): void
    {
        if ($includeType && ! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['free_product'])) {
            $query->whereHas('productPolicy');
        }

        if (! empty($filters['platform_id'])) {
            $query->whereHas('platforms', fn ($q) => $q->where('platforms.id', $filters['platform_id']));
        }

        if (! empty($filters['content_type_id'])) {
            $query->whereHas('contentTypes', fn ($q) => $q->where('content_types.id', $filters['content_type_id']));
        }

        if (! empty($filters['search'])) {
            // whereLike is case-insensitive on every database (ilike on PostgreSQL).
            $search = '%'.$filters['search'].'%';
            $query->where(function ($q) use ($search) {
                $q->whereLike('title', $search)
                    ->orWhereLike('brief', $search)
                    ->orWhereHas('brand', fn ($brand) => $brand->whereLike('company_name', $search));
            });
        }
    }

    /**
     * Load a campaign with all details for display.
     */
    public function loadFullCampaign(Campaign $campaign): Campaign
    {
        return $campaign->load([
            'brand',
            'platforms',
            'contentTypes',
            'contestDetails',
            'rippleDetails',
            'pitchDetails',
            'escrowTransaction',
            'resources',
            'productPolicy',
        ])->loadCount('entries');
    }

    /**
     * Calculate the escrow amount based on campaign type.
     */
    public function calculateEscrowAmount(Campaign $campaign): float
    {
        return match ($campaign->type) {
            'contest' => (float) ($campaign->contestDetails?->prize_amount ?? 0)
                       + (float) ($campaign->contestDetails?->runner_up_prize ?? 0),
            'ripple' => (float) ($campaign->rippleDetails?->total_budget ?? 0),
            'pitch' => (float) ($campaign->pitchDetails?->budget_cap ?? 0),
            default => 0,
        };
    }

    /**
     * What republishing a cancelled campaign collects. A live campaign is
     * funded with its whole budget, net of refunds; what it already spent,
     * or still owes creators, stays counted in its earlier deposits, and
     * still counts against its budget. So only the difference is charged —
     * charging the full budget again would collect money it can never spend.
     */
    private function republishEscrowAmount(Campaign $campaign): string
    {
        $budget = number_format($this->calculateEscrowAmount($campaign), 2, '.', '');
        $missing = bcsub($budget, $this->escrow->netDeposited($campaign), 2);

        return bccomp($missing, '0', 2) > 0 ? $missing : '0.00';
    }

    /**
     * Validate a campaign is ready to publish.
     */
    private function validateReadyToPublish(Campaign $campaign): void
    {
        $errors = [];

        if (empty($campaign->title)) {
            $errors[] = 'Campaign title is required.';
        }

        if (empty($campaign->brief)) {
            $errors[] = 'Campaign brief is required.';
        }

        if ($campaign->platforms()->count() === 0) {
            $errors[] = 'At least one platform must be selected.';
        }

        $escrowAmount = $this->calculateEscrowAmount($campaign);
        if ($escrowAmount <= 0) {
            $errors[] = 'Campaign budget must be greater than zero.';
        }

        // Drafts saved before this was validated on the form.
        $ripple = $campaign->type === 'ripple' ? $campaign->rippleDetails : null;
        if ($ripple && bccomp((string) $ripple->initial_fee, (string) $ripple->total_budget, 2) > 0) {
            $errors[] = "The upfront fee per creator can't be more than the total campaign budget.";
        }

        // It would be closed at its deadline as soon as it went live.
        if ($ripple && config('features.ripple_closing_refund') && $campaign->deadline?->isPast()) {
            $errors[] = 'The deadline has passed. Choose a new one before publishing.';
        }

        if (! empty($errors)) {
            abort(422, implode(' ', $errors));
        }
    }

    /**
     * Create or update type-specific detail tables.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncTypeDetails(Campaign $campaign, array $data): void
    {
        match ($campaign->type) {
            'contest' => $campaign->contestDetails()->updateOrCreate(
                ['campaign_id' => $campaign->id],
                [
                    'prize_amount' => $data['prize_amount'] ?? 0,
                    'runner_up_prize' => $data['runner_up_prize'] ?? null,
                ]
            ),
            'ripple' => $campaign->rippleDetails()->updateOrCreate(
                ['campaign_id' => $campaign->id],
                [
                    'initial_fee' => $data['initial_fee'] ?? 0,
                    'rpm_rate' => $data['rpm_rate'] ?? 0,
                    'milestone_interval' => $data['milestone_interval'] ?? 100000,
                    'max_payout_per_creator' => $data['max_payout_per_creator'] ?? null,
                    'total_budget' => $data['total_budget'] ?? 0,
                    'budget_spent' => 0,
                ]
            ),
            'pitch' => $campaign->pitchDetails()->updateOrCreate(
                ['campaign_id' => $campaign->id],
                [
                    'product_name' => $data['product_name'] ?? '',
                    'product_description' => $data['product_description'] ?? null,
                    'product_url' => $data['product_url'] ?? null,
                    'product_images' => $data['product_images'] ?? null,
                    'budget_cap' => $data['budget_cap'] ?? null,
                    'min_bid' => $data['min_bid'] ?? null,
                    'max_bid' => $data['max_bid'] ?? null,
                ]
            ),
            default => null,
        };
    }
}
