<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\EscrowTransaction;
use App\Models\PlatformSetting;
use App\Notifications\CampaignCancelled;
use App\Notifications\CampaignClosed;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Stripe\Exception\ApiErrorException;

final class CampaignService
{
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
     */
    public function close(Campaign $campaign): Campaign
    {
        abort_unless($campaign->status === 'active', 403, 'Only active campaigns can be closed.');

        $campaign->update(['status' => 'closed']);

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

        // A cancelled campaign had its escrow refunded, so republishing must
        // collect the deposit again. Charge before opening the transaction.
        $paymentIntentId = null;
        $escrowAmount = 0.0;
        if ($campaign->status === 'cancelled') {
            $escrowAmount = $this->calculateEscrowAmount($campaign);
            $paymentIntentId = $this->fundEscrow($campaign, $escrowAmount);
        }

        return DB::transaction(function () use ($campaign, $escrowAmount, $paymentIntentId) {
            if ($campaign->status === 'cancelled') {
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

            return $campaign->fresh();
        });
    }

    /**
     * Cancel a campaign — refunds unspent escrow budget to the brand.
     *
     * Money owed to creators is kept in escrow: payouts not yet transferred
     * and accepted Pitch bids not yet paid (an accepted bid is locked in
     * escrow). Nothing new is approved or paid after cancelling.
     */
    public function cancel(Campaign $campaign): Campaign
    {
        abort_unless(
            in_array($campaign->status, ['draft', 'active', 'pending_escrow']),
            403,
            'This campaign cannot be cancelled.'
        );

        $cancelled = DB::transaction(function () use ($campaign) {
            $escrow = $campaign->escrowTransaction;

            if ($escrow && $escrow->status !== 'refunded') {
                $refundable = $this->escrow->refundableOnCancel($campaign, $escrow);

                $stripeRefundId = null;

                if (bccomp($refundable, '0', 2) > 0) {
                    $stripeRefundId = $this->issueStripeRefund($escrow, $refundable);
                }

                $escrow->update([
                    'total_refunded' => bcadd((string) $escrow->total_refunded, $refundable, 2),
                    'stripe_refund_id' => $stripeRefundId,
                    'status' => 'refunded',
                    'refunded_at' => now(),
                ]);
            }

            $campaign->update(['status' => 'cancelled']);

            return $campaign->fresh();
        });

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
     * Issue a Stripe refund for unspent escrow. Returns the Stripe refund ID on success.
     * Skips silently for placeholder PaymentIntent IDs (pre-Stripe-integration campaigns).
     */
    private function issueStripeRefund(EscrowTransaction $escrow, string $refundable): ?string
    {
        try {
            return $this->escrow->refundToBrand($escrow, $refundable);
        } catch (ApiErrorException $e) {
            Log::error('Stripe escrow refund failed', [
                'escrow_id' => $escrow->id,
                'campaign_id' => $escrow->campaign_id,
                'refundable' => $refundable,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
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
            ->withCount('entries')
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

        if (! empty($filters['type'])) {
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
                    ->orWhereLike('brief', $search);
            });
        }

        $sortBy = $filters['sort'] ?? 'latest';
        match ($sortBy) {
            'deadline' => $query->orderBy('deadline', 'asc'),
            'popular' => $query->orderBy('entries_count', 'desc'),
            default => $query->latest(),
        };

        return $query->paginate($perPage);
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
