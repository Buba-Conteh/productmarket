<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Campaign;
use App\Models\EscrowTransaction;
use App\Models\Payout;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Escrow bookkeeping shared by campaigns, entries and payouts.
 *
 * A campaign has one escrow row per deposit: a cancelled campaign that is
 * republished takes a fresh deposit. Money owed to creators (payouts not yet
 * transferred, and accepted Pitch bids not yet paid) stays reserved: it is
 * never refunded to the brand, and payouts are released from the oldest
 * deposit that still holds money.
 */
final readonly class EscrowService
{
    /** Payout statuses whose money is owed to the creator but not yet transferred. */
    private const array OWED_PAYOUT_STATUSES = ['pending', 'processing', 'failed'];

    /** Payouts paid from a contest's prize pool. */
    private const array CONTEST_PAYOUT_TYPES = ['contest_prize', 'contest_runner_up'];

    /**
     * Money owed to creators that has not left escrow yet: payouts awaiting a
     * transfer (or an admin retry) plus accepted Pitch bids not yet paid.
     */
    public function owedAmount(Campaign $campaign): string
    {
        $payouts = Payout::query()
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', self::OWED_PAYOUT_STATUSES)
            // Reimbursements are funded by product_fundings, never by escrow.
            ->where('payout_type', '!=', Payout::TYPE_PRODUCT_REIMBURSEMENT)
            ->pluck('gross_amount');

        return bcadd($this->sum($payouts), $this->unpaidPitchBids($campaign), 2);
    }

    /**
     * Accepted Pitch bids with no payment yet. A bid is locked in escrow from
     * the moment the brand accepts it.
     */
    public function unpaidPitchBids(Campaign $campaign): string
    {
        if ($campaign->type !== 'pitch') {
            return '0.00';
        }

        return $this->sum(
            DB::table('entry_pitch_details')
                ->join('entries', 'entries.id', '=', 'entry_pitch_details.entry_id')
                ->where('entries.campaign_id', $campaign->id)
                ->whereIn('entries.status', ['approved', 'live'])
                ->whereNotNull('entry_pitch_details.accepted_bid')
                ->whereNotExists(fn (Builder $payouts) => $payouts
                    ->from('payouts')
                    ->whereColumn('payouts.entry_id', 'entries.id')
                    ->where('payouts.payout_type', 'pitch_payment'))
                ->pluck('entry_pitch_details.accepted_bid')
        );
    }

    /**
     * Money still sitting in the campaign's deposits: held, minus what has
     * been released and refunded.
     */
    public function unspentAmount(Campaign $campaign): string
    {
        return $this->sum(
            EscrowTransaction::where('campaign_id', $campaign->id)
                ->get()
                ->map(fn (EscrowTransaction $deposit) => $this->nonNegative($this->remaining($deposit)))
        );
    }

    /**
     * What the brand has put into the campaign's deposits, net of refunds:
     * the money the campaign has spent, still owes creators or can still
     * spend.
     */
    public function netDeposited(Campaign $campaign): string
    {
        return $this->sum(
            EscrowTransaction::where('campaign_id', $campaign->id)
                ->get()
                ->map(fn (EscrowTransaction $deposit) => bcsub((string) $deposit->total_held, (string) $deposit->total_refunded, 2))
        );
    }

    /**
     * What cancelling refunds from the campaign's latest deposit: everything
     * not yet released or refunded, minus the money owed to creators that
     * older deposits do not already cover.
     */
    public function refundableOnCancel(Campaign $campaign, EscrowTransaction $deposit): string
    {
        $olderRemaining = $this->sum(
            EscrowTransaction::where('campaign_id', $campaign->id)
                ->whereKeyNot($deposit->getKey())
                ->get()
                ->map(fn (EscrowTransaction $older) => $this->nonNegative($this->remaining($older)))
        );

        $owedFromDeposit = $this->nonNegative(bcsub($this->owedAmount($campaign), $olderRemaining, 2));

        return $this->nonNegative(bcsub($this->remaining($deposit), $owedFromDeposit, 2));
    }

    /**
     * Record a payout leaving escrow against the deposit that funds it: the
     * oldest one still holding money, otherwise the latest. Call inside the
     * transaction that marks the payout paid.
     */
    public function release(Payout $payout): void
    {
        if ($payout->campaign_id === null) {
            return;
        }

        $deposits = EscrowTransaction::where('campaign_id', $payout->campaign_id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $deposit = $deposits->first(fn (EscrowTransaction $d) => bccomp($this->remaining($d), '0', 2) > 0)
            ?? $deposits->last();

        if ($deposit === null) {
            return;
        }

        $deposit->total_released = bcadd((string) $deposit->total_released, (string) $payout->gross_amount, 2);
        $this->settle($deposit);
        $deposit->save();
    }

    /**
     * When a contest completes, refund the part of the prize pool nobody was
     * awarded (e.g. a runner-up prize with no second entry).
     */
    public function refundUnawardedPrize(Campaign $campaign): void
    {
        $deposit = $campaign->escrowTransaction()->first();

        if ($deposit === null || $deposit->status === 'refunded') {
            return;
        }

        $awarded = $this->sum(
            Payout::where('campaign_id', $campaign->id)
                ->whereIn('payout_type', self::CONTEST_PAYOUT_TYPES)
                ->pluck('gross_amount')
        );

        $unawarded = bcsub(bcsub((string) $deposit->total_held, (string) $deposit->total_refunded, 2), $awarded, 2);

        if (bccomp($unawarded, '0', 2) <= 0) {
            return;
        }

        try {
            $refundId = $this->refundToBrand($deposit, $unawarded);
        } catch (ApiErrorException|RuntimeException $e) {
            // The winner is already chosen, so this must not fail the request:
            // the money stays in escrow and nothing is recorded as refunded.
            Log::error('Refund of unawarded contest prize failed', [
                'escrow_id' => $deposit->id,
                'campaign_id' => $campaign->id,
                'amount' => $unawarded,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        $deposit->total_refunded = bcadd((string) $deposit->total_refunded, $unawarded, 2);
        $deposit->stripe_refund_id = $refundId ?? $deposit->stripe_refund_id;
        $deposit->refunded_at = now();
        $this->settle($deposit);
        $deposit->save();
    }

    /**
     * Record the refund a cancellation makes from its latest deposit. Called
     * under the campaign's lock, before Stripe is asked for the refund, so
     * nothing else can count that money as available in the meantime.
     */
    public function recordCancelRefund(EscrowTransaction $deposit, string $amount): void
    {
        $deposit->update([
            'total_refunded' => bcadd((string) $deposit->total_refunded, $amount, 2),
            'status' => 'refunded',
            'refunded_at' => now(),
        ]);
    }

    /**
     * Take back a cancel refund that Stripe refused: the money is still in
     * the deposit, and its status follows what has been paid out since.
     */
    public function undoCancelRefund(EscrowTransaction $deposit, string $amount, ?CarbonInterface $refundedAt): void
    {
        $deposit = EscrowTransaction::whereKey($deposit->getKey())->lockForUpdate()->firstOrFail();

        $deposit->total_refunded = $this->nonNegative(bcsub((string) $deposit->total_refunded, $amount, 2));
        $deposit->refunded_at = $refundedAt;
        $deposit->status = 'held';
        $this->settle($deposit);
        $deposit->save();
    }

    /**
     * Record money already refunded from a deposit whose campaign has ended.
     * Payouts still owed keep their money in it. Call inside a transaction.
     */
    public function recordRefund(EscrowTransaction $deposit, string $amount, ?string $refundId): void
    {
        $deposit = EscrowTransaction::whereKey($deposit->getKey())->lockForUpdate()->firstOrFail();

        $deposit->total_refunded = bcadd((string) $deposit->total_refunded, $amount, 2);
        $deposit->stripe_refund_id = $refundId ?? $deposit->stripe_refund_id;
        $deposit->refunded_at = now();
        $this->settle($deposit);
        $deposit->save();
    }

    /**
     * Refund part of a deposit to the brand's card. Returns the Stripe refund
     * ID, or null for placeholder deposits (escrow stub mode), which hold no
     * real money. Pass an idempotency key when the refund may be sent again
     * after a failure, so Stripe never makes it twice.
     *
     * @throws ApiErrorException when Stripe refuses the refund
     */
    public function refundToBrand(EscrowTransaction $deposit, string $amount, ?string $idempotencyKey = null): ?string
    {
        // Placeholder IDs are set by publish() in escrow stub mode.
        if (str_starts_with((string) $deposit->stripe_payment_intent_id, 'pending_')) {
            return null;
        }

        $secret = config('cashier.secret');
        if (! $secret || ! str_starts_with($secret, 'sk_')) {
            throw new RuntimeException('Invalid or missing Stripe secret key.');
        }

        $refund = (new StripeClient($secret))->refunds->create([
            'payment_intent' => $deposit->stripe_payment_intent_id,
            'amount' => (int) bcmul($amount, '100', 0),
            'metadata' => [
                'campaign_id' => $deposit->campaign_id,
                'escrow_id' => $deposit->id,
            ],
        ], $idempotencyKey === null ? [] : ['idempotency_key' => $idempotencyKey]);

        return $refund->id;
    }

    /**
     * Move a deposit's status on from what has been paid out and refunded.
     * A cancelled campaign's deposit stays "refunded".
     */
    private function settle(EscrowTransaction $deposit): void
    {
        if ($deposit->status === 'refunded') {
            return;
        }

        $settled = bcadd((string) $deposit->total_released, (string) $deposit->total_refunded, 2);

        if (bccomp($settled, (string) $deposit->total_held, 2) >= 0) {
            $deposit->status = 'fully_released';
            $deposit->fully_released_at ??= now();

            return;
        }

        $deposit->status = bccomp((string) $deposit->total_released, '0', 2) > 0
            ? 'partially_released'
            : 'held';
    }

    private function remaining(EscrowTransaction $deposit): string
    {
        return bcsub(
            bcsub((string) $deposit->total_held, (string) $deposit->total_released, 2),
            (string) $deposit->total_refunded,
            2,
        );
    }

    private function nonNegative(string $amount): string
    {
        return bccomp($amount, '0', 2) > 0 ? $amount : '0.00';
    }

    /**
     * @param  iterable<mixed>  $amounts
     */
    private function sum(iterable $amounts): string
    {
        $total = '0.00';

        foreach ($amounts as $amount) {
            $total = bcadd($total, (string) ($amount ?? '0'), 2);
        }

        return $total;
    }
}
