<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\PayoutAmounts;
use App\Jobs\ProcessPayoutJob;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Payout;
use App\Models\PlatformSetting;
use App\Models\ProductPurchaseClaim;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\PayoutFailureAlert;
use App\Notifications\PayoutProcessed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

final readonly class PayoutService
{
    private StripeClient $stripe;

    public function __construct(private EscrowService $escrow)
    {
        $secret = config('cashier.secret');

        if (! $secret) {
            Log::error('Stripe secret key is not configured. Check STRIPE_SECRET environment variable.');
            throw new \RuntimeException('Stripe secret key is not configured.');
        }

        if (! str_starts_with($secret, 'sk_')) {
            Log::error('Invalid Stripe secret key format. Expected to start with "sk_". Check STRIPE_SECRET environment variable.');
            throw new \RuntimeException('Invalid Stripe secret key format.');
        }

        $this->stripe = new StripeClient($secret);
    }

    /**
     * Calculate gross → fee → net amounts using a given fee percentage.
     * Uses string arithmetic via bcmath to avoid floating-point drift.
     *
     * The fee is rounded to the cent (half up) and the creator gets the rest,
     * so fee + net always add up to the gross exactly.
     */
    public function calculateAmounts(string $gross, string $feePct): PayoutAmounts
    {
        $gross = bcadd($gross, '0', 2);
        $exactFee = bcdiv(bcmul($gross, $feePct, 6), '100', 6);
        // bcmath truncates to the scale, so adding half a cent rounds half up.
        $fee = bcadd($exactFee, '0.005', 2);

        return new PayoutAmounts(
            gross: $gross,
            fee: $fee,
            net: bcsub($gross, $fee, 2),
            feePct: $feePct,
        );
    }

    /**
     * Create a Payout record for an entry using the campaign's snapshotted fee rate.
     * Sets status to "pending" and increments the creator's pending_earnings.
     *
     * @param  string  $payoutType  One of the payout_type enum values
     */
    public function createPayout(Entry $entry, string $payoutType, string $gross): Payout
    {
        $campaign = $entry->campaign;
        $amounts = $this->calculateAmounts($gross, (string) $campaign->platform_fee_pct);

        return DB::transaction(function () use ($entry, $campaign, $amounts, $payoutType): Payout {
            $payout = Payout::create([
                'entry_id' => $entry->id,
                'creator_profile_id' => $entry->creator_profile_id,
                'campaign_id' => $campaign->id,
                'gross_amount' => $amounts->gross,
                'platform_fee' => $amounts->fee,
                'net_amount' => $amounts->net,
                'payout_type' => $payoutType,
                'status' => 'pending',
                'retry_count' => 0,
            ]);

            // Track the pending amount on the creator's profile for dashboard reads.
            $entry->creator()->increment('pending_earnings', (float) $amounts->net);

            // The brand has now paid for this entry — if the creator agreed to
            // ad usage rights, ownership of the video passes to the brand.
            if ($entry->usage_rights_accepted_at !== null && $entry->rights_transferred_at === null) {
                $entry->update(['rights_transferred_at' => now()]);
            }

            return $payout;
        });
    }

    /**
     * Create a referral bonus payout. It is funded from the platform's own Stripe
     * balance (not campaign escrow), so no platform fee is taken.
     * Returns the existing payout if this referral was already paid.
     */
    public function createReferralPayout(CreatorProfile $creator, Referral $referral, string $amount): Payout
    {
        $amount = number_format((float) $amount, 2, '.', '');

        return DB::transaction(function () use ($creator, $referral, $amount): Payout {
            $existing = Payout::where('referral_id', $referral->id)->first();

            if ($existing) {
                return $existing;
            }

            $payout = Payout::create([
                'creator_profile_id' => $creator->id,
                'referral_id' => $referral->id,
                'gross_amount' => $amount,
                'platform_fee' => '0.00',
                'net_amount' => $amount,
                'payout_type' => 'referral_bonus',
                'status' => 'pending',
                'retry_count' => 0,
            ]);

            $creator->increment('pending_earnings', (float) $amount);

            return $payout;
        });
    }

    /**
     * Create a zero-commission product purchase reimbursement payout linked to
     * a verified ProductPurchaseClaim and its dedicated ProductFunding source.
     *
     * Never transfers entry video rights (reimbursement is not content payment),
     * is strictly idempotent via the unique `product_claim_id` constraint, and
     * dispatches the Stripe Connect transfer only after the transaction commits.
     */
    public function createProductReimbursementPayout(ProductPurchaseClaim $claim): Payout
    {
        $claim->loadMissing('fulfillment.creator');
        $fulfillment = $claim->fulfillment;
        $amount = number_format((float) $claim->approved_amount, 2, '.', '');

        abort_unless(
            $claim->isApproved() && bccomp($amount, '0.00', 2) > 0,
            422,
            'Purchase claim must be approved before releasing reimbursement.',
        );

        return DB::transaction(function () use ($claim, $fulfillment, $amount): Payout {
            $existing = Payout::where('product_claim_id', $claim->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            $payout = Payout::create([
                'creator_profile_id' => $fulfillment->creator_profile_id,
                'campaign_id' => $fulfillment->campaign_id,
                'entry_id' => $fulfillment->entry_id,
                'product_claim_id' => $claim->id,
                'product_funding_id' => $fulfillment->product_funding_id,
                'gross_amount' => $amount,
                'platform_fee' => '0.00',
                'net_amount' => $amount,
                'payout_type' => Payout::TYPE_PRODUCT_REIMBURSEMENT,
                'status' => 'pending',
                'retry_count' => 0,
            ]);

            $fulfillment->creator()->increment('pending_earnings', (float) $amount);

            if ($fulfillment->reimbursement_released_at === null) {
                $fulfillment->update(['reimbursement_released_at' => now()]);
            }

            DB::afterCommit(static function () use ($payout): void {
                ProcessPayoutJob::dispatch($payout->id);
            });

            return $payout;
        });
    }

    /**
     * Execute a Stripe Connect transfer for a pending payout.
     *
     * On success: marks payout as paid, moves amount from pending_earnings → total_earned
     * on the creator profile, and debits either product_fundings (for product
     * reimbursements) or ordinary campaign escrow (for content payouts).
     *
     * On failure: marks payout as failed and records the reason. Does not throw —
     * callers should check payout->status after calling this method.
     *
     * $ignoreMinimum sends a payout held below the minimum payout threshold
     * once another payout has taken the creator's balance over it.
     */
    public function executeTransfer(Payout $payout, bool $ignoreMinimum = false): void
    {
        $creator = $payout->creator;

        if (! $creator->canReceivePayouts()) {
            // No payout account yet — hold the payout (it stays pending and in the
            // creator's balance). It is released when the account becomes active.
            if ($payout->failure_reason !== Payout::AWAITING_ACCOUNT_REASON) {
                $payout->update(['failure_reason' => Payout::AWAITING_ACCOUNT_REASON]);
            }

            return;
        }

        $isReimbursement = $payout->payout_type === Payout::TYPE_PRODUCT_REIMBURSEMENT;
        $minPayout = (float) (PlatformSetting::current()->min_creator_payout ?? 0);

        // Reimbursements repay money the creator already spent for the brand,
        // so they are never held back by the minimum payout threshold.
        $minimumApplies = ! $isReimbursement && $minPayout > 0;
        $belowMinimum = $minimumApplies && (float) $creator->pending_earnings < $minPayout;

        // Balance below minimum — hold payout until threshold is reached. An
        // automatic retry is not held again: its first attempt already got
        // past this check (or was released by another payout), and the payout
        // that took the balance over the minimum may have been paid since.
        if ($belowMinimum && ! $ignoreMinimum && $payout->retry_count === 0) {
            return;
        }

        // Claim the payout atomically so two queued jobs can never transfer it
        // twice. Each claim counts as a new transfer attempt (never reset).
        $claimed = Payout::whereKey($payout->id)
            ->where('status', 'pending')
            ->update([
                'status' => 'processing',
                'transfer_attempts' => DB::raw('transfer_attempts + 1'),
            ]);

        if ($claimed === 0) {
            return;
        }

        $payout->refresh();

        // Nothing to send (a $0 payout): settle it without a Stripe transfer,
        // which Stripe would reject for having no amount.
        if (bccomp((string) $payout->net_amount, '0', 2) <= 0) {
            $this->recordPaid($payout, null, $creator, $isReimbursement);

            return;
        }

        try {
            $transfer = $this->stripe->transfers->create(
                $this->transferParams($payout, $creator),
                // Scoped to the attempt: a network-level resend of this attempt is
                // deduplicated, but a later retry is a genuinely new transfer
                // instead of Stripe replaying the earlier failure.
                ['idempotency_key' => 'payout_transfer_'.$payout->id.'_'.$payout->transfer_attempts],
            );
        } catch (ApiErrorException $e) {
            Log::error('Stripe transfer failed', [
                'payout_id' => $payout->id,
                'error' => $e->getMessage(),
            ]);

            $this->markFailed($payout, $e->getMessage());

            return;
        }

        $this->recordPaid($payout, $transfer->id, $creator, $isReimbursement);

        // Notify creator of successful payout
        $creatorUser = $creator->user ?? null;
        if ($creatorUser) {
            $creatorUser->notify(new PayoutProcessed($payout->fresh()));
        }

        // This payout took the balance over the minimum, so send everything
        // that was held below it too — otherwise the rest stays stranded.
        if ($minimumApplies && ! $belowMinimum && ! $ignoreMinimum) {
            $this->releaseHeldBelowMinimum($creator, $payout);
        }
    }

    /**
     * The Stripe transfer request. Referral bonuses have no campaign or entry,
     * so those keys are left out; the amount is always sent.
     *
     * @return array<string, mixed>
     */
    private function transferParams(Payout $payout, CreatorProfile $creator): array
    {
        $params = [
            'amount' => $this->toStripeAmounts($payout->net_amount),
            'currency' => 'usd',
            'destination' => $creator->stripe_connect_id,
        ];

        if ($payout->campaign_id !== null) {
            $params['transfer_group'] = $payout->campaign_id;
        }

        $params['metadata'] = array_filter([
            'payout_id' => $payout->id,
            'entry_id' => $payout->entry_id,
            'referral_id' => $payout->referral_id,
            'product_claim_id' => $payout->product_claim_id,
            'payout_type' => $payout->payout_type,
        ]);

        return $params;
    }

    /**
     * Send every other payout held for this creator below the minimum payout.
     * Payouts waiting for an automatic retry keep their schedule.
     */
    private function releaseHeldBelowMinimum(CreatorProfile $creator, Payout $sent): void
    {
        $creator->payouts()
            ->where('status', 'pending')
            ->whereKeyNot($sent->id)
            ->where('retry_count', 0)
            ->get()
            ->each(fn (Payout $held) => $this->executeTransfer($held, ignoreMinimum: true));
    }

    /**
     * Mark a payout paid and move its money: out of the creator's pending
     * balance, into earnings (content payouts only), and out of either the
     * product funding pool or the campaign's escrow.
     */
    private function recordPaid(Payout $payout, ?string $transferId, CreatorProfile $creator, bool $isReimbursement): void
    {
        DB::transaction(function () use ($payout, $transferId, $creator, $isReimbursement): void {
            $payout->update([
                'status' => 'paid',
                'stripe_transfer_id' => $transferId,
                'failure_reason' => null,
                'paid_at' => now(),
            ]);

            // Move net amount out of pending. Only content compensation counts
            // as earnings — a reimbursement repays a purchase, so it must not
            // inflate total_earned (public profile, media kit, search, analytics).
            $net = (float) $payout->net_amount;
            $creator->decrement('pending_earnings', $net);

            if (! $isReimbursement) {
                $creator->increment('total_earned', $net);
            }

            // Product reimbursements are funded by product_fundings, NEVER ordinary campaign escrow.
            if ($isReimbursement) {
                $claim = $payout->productClaim()->with('fulfillment')->first();
                $fulfillment = $claim?->fulfillment;
                $reservedToClear = $fulfillment ? (string) $fulfillment->reserved_amount : (string) $payout->gross_amount;

                if ($payout->productFunding !== null) {
                    app(ProductFundingService::class)->markReleased(
                        $payout->productFunding,
                        (string) $payout->gross_amount,
                        $reservedToClear,
                    );
                }

                if ($fulfillment !== null && bccomp((string) $fulfillment->reserved_amount, '0.00', 2) > 0) {
                    $fulfillment->update(['reserved_amount' => '0.00']);
                }

                return;
            }

            // Track how much escrow has been released for this campaign (and
            // move its status on). Referral bonuses are platform-funded and
            // never touch escrow.
            $this->escrow->release($payout);
        });
    }

    /**
     * Release every payout held for a creator once their payout account is active.
     *
     * Payouts failed by the old flow purely because the account was missing are
     * restored to pending first (and their amount put back into pending_earnings),
     * then every pending payout is queued for transfer.
     */
    public function releaseHeldPayouts(CreatorProfile $creator): int
    {
        if (! $creator->canReceivePayouts()) {
            return 0;
        }

        $creator->payouts()
            ->where('status', 'failed')
            ->where('failure_reason', Payout::LEGACY_INACTIVE_ACCOUNT_REASON)
            ->get()
            ->each(fn (Payout $payout) => $this->restoreToPending($payout));

        $pendingIds = $creator->payouts()->where('status', 'pending')->pluck('id');

        foreach ($pendingIds as $payoutId) {
            ProcessPayoutJob::dispatch($payoutId);
        }

        return $pendingIds->count();
    }

    /**
     * Admin-triggered retry of a failed payout: restore it to pending and queue it.
     */
    public function retry(Payout $payout): void
    {
        if ($payout->status !== 'failed') {
            return;
        }

        $this->restoreToPending($payout);

        ProcessPayoutJob::dispatch($payout->id);
    }

    /**
     * Move a failed payout back to pending, re-adding its net amount to the
     * creator's pending balance (markFailed removed it).
     */
    private function restoreToPending(Payout $payout): void
    {
        DB::transaction(function () use ($payout): void {
            $restored = Payout::whereKey($payout->id)
                ->where('status', 'failed')
                ->update([
                    'status' => 'pending',
                    'retry_count' => 0,
                    'failure_reason' => $payout->creator->canReceivePayouts()
                        ? null
                        : Payout::AWAITING_ACCOUNT_REASON,
                ]);

            if ($restored === 1) {
                $payout->creator()->increment('pending_earnings', (float) $payout->net_amount);
            }
        });

        $payout->refresh();
    }

    /**
     * Convert a decimal amount string to Stripe's integer cents format.
     */
    private function toStripeAmounts(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function markFailed(Payout $payout, string $reason): void
    {
        $newRetryCount = $payout->retry_count + 1;

        if ($newRetryCount < 2) {
            // First failure — keep pending and schedule a retry in 15 minutes (SQS max).
            $payout->update([
                'status' => 'pending',
                'failure_reason' => $reason,
                'retry_count' => $newRetryCount,
            ]);

            ProcessPayoutJob::dispatch($payout->id)->delay(now()->addMinutes(15));

            return;
        }

        // Second failure — mark definitively failed and alert admins.
        $payout->update([
            'status' => 'failed',
            'failure_reason' => $reason,
            'retry_count' => $newRetryCount,
        ]);

        $payout->creator->decrement('pending_earnings', (float) $payout->net_amount);

        Log::error('Payout failed after max retries — admin alerted', [
            'payout_id' => $payout->id,
            'retry_count' => $newRetryCount,
            'reason' => $reason,
        ]);

        User::role('admin')->each(
            fn (User $admin) => $admin->notify(new PayoutFailureAlert($payout)),
        );
    }
}
