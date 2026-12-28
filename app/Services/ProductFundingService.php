<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ProductAllocationException;
use App\Models\Campaign;
use App\Models\ProductFunding;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Manages the separate brand funding pool used exclusively for creator product
 * purchase reimbursements. Never shares balances with ordinary campaign escrow.
 */
final readonly class ProductFundingService
{
    /** Campaign states in which a brand may add money to the reimbursement fund. */
    private const array FUNDABLE_CAMPAIGN_STATUSES = ['draft', 'pending_escrow', 'active'];

    /** Campaign states in which unreserved product funds go back to the brand. */
    private const array REFUNDABLE_CAMPAIGN_STATUSES = ['cancelled'];

    public function __construct(
        private BillingService $billing,
    ) {}

    /**
     * Aggregated funding summary for a campaign's product reimbursement pool.
     *
     * @return array<string, mixed>
     */
    public function summaryForCampaign(Campaign $campaign): array
    {
        $fundings = $campaign->productFundings()
            ->orderByDesc('funded_at')
            ->get();

        $totalFunded = '0.00';
        $totalReserved = '0.00';
        $totalReleased = '0.00';
        $totalRefunded = '0.00';
        $available = '0.00';

        foreach ($fundings as $funding) {
            $totalFunded = bcadd($totalFunded, (string) $funding->total_funded, 2);
            $totalReserved = bcadd($totalReserved, (string) $funding->total_reserved, 2);
            $totalReleased = bcadd($totalReleased, (string) $funding->total_released, 2);
            $totalRefunded = bcadd($totalRefunded, (string) $funding->total_refunded, 2);
            $available = bcadd($available, $funding->availableAmount(), 2);
        }

        $maxPerCreator = $campaign->productPolicy?->max_reimbursement_amount;
        $slotsRemaining = ($maxPerCreator !== null && bccomp((string) $maxPerCreator, '0.00', 2) > 0)
            ? (int) floor((float) bcdiv($available, (string) $maxPerCreator, 4))
            : 0;

        return [
            'currency' => $campaign->productPolicy?->currency ?? 'USD',
            'total_funded' => $totalFunded,
            'total_reserved' => $totalReserved,
            'total_released' => $totalReleased,
            'total_refunded' => $totalRefunded,
            'available' => $available,
            'max_per_creator' => $maxPerCreator !== null ? number_format((float) $maxPerCreator, 2, '.', '') : null,
            'funded_slots_remaining' => $slotsRemaining,
            'fundings' => $fundings->map(fn (ProductFunding $f): array => [
                'id' => $f->id,
                'total_funded' => (string) $f->total_funded,
                'total_reserved' => (string) $f->total_reserved,
                'total_released' => (string) $f->total_released,
                'total_refunded' => (string) $f->total_refunded,
                'available' => $f->availableAmount(),
                'is_stub' => $f->is_stub,
                'status' => $f->status,
                'funded_at' => $f->funded_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * Charge the brand's payment method (or record an explicit stub funding in
     * local/test mode) to fund or top up product reimbursements for a campaign.
     */
    public function fund(Campaign $campaign, User $brandUser, string $amount): ProductFunding
    {
        $policy = $campaign->productPolicy;
        abort_unless(
            $policy !== null && $policy->supportsPurchase(),
            422,
            'This campaign does not have creator purchase reimbursement enabled.',
        );
        abort_unless(
            in_array($campaign->status, self::FUNDABLE_CAMPAIGN_STATUSES, true),
            422,
            'Product reimbursements can only be funded while the campaign is a draft or live.',
        );

        $normalized = number_format((float) $amount, 2, '.', '');
        abort_unless(bccomp($normalized, '0.00', 2) > 0, 422, 'Funding amount must be greater than zero.');

        // Charge Stripe outside the DB transaction (never hold DB locks across network calls).
        [$paymentIntentId, $isStub] = $this->chargeBrand($campaign, $brandUser, $normalized);

        return DB::transaction(fn (): ProductFunding => ProductFunding::create([
            'campaign_id' => $campaign->id,
            'brand_profile_id' => $campaign->brand_profile_id,
            'currency' => 'USD',
            'total_funded' => $normalized,
            'total_reserved' => '0.00',
            'total_released' => '0.00',
            'total_refunded' => '0.00',
            'stripe_payment_intent_id' => $paymentIntentId,
            'is_stub' => $isStub,
            'status' => ProductFunding::STATUS_FUNDED,
            'funded_at' => now(),
        ]));
    }

    /**
     * Atomically reserve $capAmount from a confirmed ProductFunding row for
     * this campaign. Must be called inside an open database transaction.
     *
     * @throws ProductAllocationException when no funding row can cover the cap
     */
    public function reserveForFulfillment(Campaign $campaign, string $capAmount): ProductFunding
    {
        $cap = number_format((float) $capAmount, 2, '.', '');
        abort_unless(bccomp($cap, '0.00', 2) > 0, 422, 'Campaign product reimbursement cap is not configured.');

        $fundings = ProductFunding::where('campaign_id', $campaign->id)
            ->whereIn('status', [
                ProductFunding::STATUS_FUNDED,
                ProductFunding::STATUS_PARTIALLY_RELEASED,
            ])
            ->orderBy('created_at')
            ->lockForUpdate()
            ->get();

        foreach ($fundings as $funding) {
            if (bccomp($funding->availableAmount(), $cap, 2) >= 0) {
                $funding->total_reserved = bcadd((string) $funding->total_reserved, $cap, 2);
                $funding->save();

                return $funding;
            }
        }

        throw ProductAllocationException::insufficientFunds($cap);
    }

    /**
     * Reduce a funding record's reservation when a claim is approved for less
     * than the cap or an unpurchased authorization is cancelled.
     * Must be called inside an open database transaction.
     */
    public function releaseUnusedReservation(ProductFunding $funding, string $amountToRelease): void
    {
        $release = number_format((float) $amountToRelease, 2, '.', '');
        if (bccomp($release, '0.00', 2) <= 0) {
            return;
        }

        $locked = ProductFunding::whereKey($funding->id)->lockForUpdate()->first();
        if ($locked === null) {
            return;
        }

        $nextReserved = bcsub((string) $locked->total_reserved, $release, 2);
        $locked->total_reserved = bccomp($nextReserved, '0.00', 2) < 0 ? '0.00' : $nextReserved;
        $locked->status = $this->deriveStatus($locked);
        $locked->save();

        // Money freed after the campaign was cancelled, or after a Ripple
        // campaign ended, has nowhere left to go, so return it to the brand
        // once this transaction commits.
        $campaign = $locked->campaign;
        if ($campaign !== null && (
            in_array($campaign->status, self::REFUNDABLE_CAMPAIGN_STATUSES, true)
            || ($campaign->type === 'ripple' && $campaign->status === 'completed')
        )) {
            DB::afterCommit(fn () => $this->refundAvailable($campaign));
        }
    }

    /**
     * Refund every unreserved dollar in the campaign's product fund back to the
     * brand. Reserved money stays put: it backs purchases creators were already
     * authorized to make, and is refunded later if those are released.
     *
     * Each funding row is locked while it is refunded, and the Stripe call uses
     * an idempotency key tied to the row's refund state, so a repeated call can
     * never refund the same dollars twice. A failed Stripe refund leaves that
     * row untouched (and logged) so it can be retried.
     *
     * @return string Total amount refunded by this call (USD, 2dp).
     */
    public function refundAvailable(Campaign $campaign): string
    {
        $refundedNow = '0.00';

        $fundingIds = ProductFunding::where('campaign_id', $campaign->id)
            ->where('status', '!=', ProductFunding::STATUS_REFUNDED)
            ->pluck('id');

        foreach ($fundingIds as $fundingId) {
            $amount = DB::transaction(function () use ($fundingId, $campaign): string {
                $funding = ProductFunding::whereKey($fundingId)->lockForUpdate()->first();
                if ($funding === null || $funding->status === ProductFunding::STATUS_REFUNDED) {
                    return '0.00';
                }

                $available = $funding->availableAmount();
                if (bccomp($available, '0.00', 2) <= 0) {
                    return '0.00';
                }

                if (! $funding->is_stub && ! $this->issueStripeRefund($funding, $available, $campaign)) {
                    return '0.00';
                }

                $funding->total_refunded = bcadd((string) $funding->total_refunded, $available, 2);
                $funding->refunded_at = now();
                // Fully refunded once nothing is still reserved for creators.
                $funding->status = bccomp((string) $funding->total_reserved, '0.00', 2) === 0
                    ? ProductFunding::STATUS_REFUNDED
                    : $this->deriveStatus($funding);
                $funding->save();

                return $available;
            });

            $refundedNow = bcadd($refundedNow, $amount, 2);
        }

        return $refundedNow;
    }

    /**
     * Move a completed reimbursement transfer from reserved → released on the
     * bound funding record. Must be called inside an open database transaction.
     */
    public function markReleased(ProductFunding $funding, string $releasedAmount, string $reservedAmount): void
    {
        $locked = ProductFunding::whereKey($funding->id)->lockForUpdate()->first();
        if ($locked === null) {
            return;
        }

        $released = number_format((float) $releasedAmount, 2, '.', '');
        $reserved = number_format((float) $reservedAmount, 2, '.', '');

        $nextReserved = bcsub((string) $locked->total_reserved, $reserved, 2);
        $locked->total_reserved = bccomp($nextReserved, '0.00', 2) < 0 ? '0.00' : $nextReserved;
        $locked->total_released = bcadd((string) $locked->total_released, $released, 2);
        $locked->status = $this->deriveStatus($locked);
        $locked->save();
    }

    private function deriveStatus(ProductFunding $funding): string
    {
        if ($funding->status === ProductFunding::STATUS_REFUNDED) {
            return ProductFunding::STATUS_REFUNDED;
        }

        if (bccomp($funding->availableAmount(), '0.00', 2) === 0
            && bccomp((string) $funding->total_reserved, '0.00', 2) === 0) {
            return ProductFunding::STATUS_EXHAUSTED;
        }

        if (bccomp((string) $funding->total_released, '0.00', 2) > 0) {
            return ProductFunding::STATUS_PARTIALLY_RELEASED;
        }

        return ProductFunding::STATUS_FUNDED;
    }

    /**
     * Refund part of a funding row's PaymentIntent. Returns false (and logs)
     * when Stripe refuses, so the caller leaves the ledger unchanged.
     */
    private function issueStripeRefund(ProductFunding $funding, string $amount, Campaign $campaign): bool
    {
        if ($funding->stripe_payment_intent_id === null) {
            Log::error('Product funding has no PaymentIntent to refund', ['product_funding_id' => $funding->id]);

            return false;
        }

        try {
            (new StripeClient((string) config('cashier.secret')))->refunds->create(
                [
                    'payment_intent' => $funding->stripe_payment_intent_id,
                    'amount' => (int) round((float) $amount * 100),
                    'metadata' => [
                        'campaign_id' => $campaign->id,
                        'product_funding_id' => $funding->id,
                        'type' => 'product_reimbursement_refund',
                    ],
                ],
                ['idempotency_key' => 'product_funding_refund_'.$funding->id.'_'.$funding->total_refunded],
            );

            return true;
        } catch (ApiErrorException $e) {
            Log::error('Product funding refund failed', [
                'product_funding_id' => $funding->id,
                'campaign_id' => $campaign->id,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @return array{0: string, 1: bool} [paymentIntentId, isStub]
     */
    private function chargeBrand(Campaign $campaign, User $brandUser, string $amount): array
    {
        if (config('escrow.stub_mode', true)) {
            return ['stub_pf_'.$campaign->id.'_'.Str::lower(Str::random(10)), true];
        }

        abort_unless($brandUser->hasStripeId(), 422, 'Add a billing payment method before funding reimbursements.');

        $paymentMethodId = $this->billing->getPaymentMethodId($brandUser, 'brand');
        abort_unless(
            $paymentMethodId !== null,
            422,
            'Add a billing payment method before funding product reimbursements.',
        );

        try {
            $payment = $brandUser->charge(
                (int) round((float) $amount * 100),
                $paymentMethodId,
                [
                    'currency' => 'usd',
                    'off_session' => true,
                    'description' => "Product reimbursement funding for campaign {$campaign->id}",
                    'metadata' => [
                        'campaign_id' => $campaign->id,
                        'brand_profile_id' => $campaign->brand_profile_id,
                        'type' => 'product_reimbursement_funding',
                    ],
                ],
            );

            return [$payment->id, false];
        } catch (IncompletePayment $e) {
            Log::warning('Product funding charge requires authentication', [
                'campaign_id' => $campaign->id,
                'payment_intent' => $e->payment->id ?? null,
            ]);

            abort(422, 'Your bank requires additional authentication for this payment. Please update your card in billing and try again.');
        } catch (ApiErrorException $e) {
            Log::error('Product reimbursement funding failed', [
                'campaign_id' => $campaign->id,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);

            abort(422, 'Payment failed while funding product reimbursements. Please check your payment method and try again.');
        }
    }
}
