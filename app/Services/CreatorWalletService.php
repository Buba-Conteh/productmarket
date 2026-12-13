<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\WalletSummary;
use App\Models\CreatorProfile;
use App\Models\Payout;

/**
 * Builds a creator's wallet figures straight from the payouts table so the
 * stat cards always add up to the payout history the creator sees, while
 * separating content compensation from zero-fee product reimbursements.
 */
final readonly class CreatorWalletService
{
    public function summary(CreatorProfile $creator): WalletSummary
    {
        $rows = $creator->payouts()
            ->selectRaw('status, payout_type, COUNT(*) as payout_count, COALESCE(SUM(net_amount), 0) as net_total')
            ->groupBy('status', 'payout_type')
            ->get();

        $totalPaid = 0.0;
        $totalPending = 0.0;
        $totalFailed = 0.0;
        $paidCount = 0;
        $pendingCount = 0;
        $contentEarned = 0.0;
        $contentPending = 0.0;
        $reimbursementsPaid = 0.0;
        $reimbursementsPending = 0.0;

        foreach ($rows as $row) {
            $amount = (float) $row->net_total;
            $count = (int) $row->payout_count;
            $isReimbursement = $row->payout_type === Payout::TYPE_PRODUCT_REIMBURSEMENT;

            if ($row->status === 'paid') {
                $totalPaid += $amount;
                $paidCount += $count;

                if ($isReimbursement) {
                    $reimbursementsPaid += $amount;
                } else {
                    $contentEarned += $amount;
                }
            } elseif (in_array($row->status, ['pending', 'processing'], true)) {
                $totalPending += $amount;
                $pendingCount += $count;

                if ($isReimbursement) {
                    $reimbursementsPending += $amount;
                } else {
                    $contentPending += $amount;
                }
            } elseif ($row->status === 'failed') {
                $totalFailed += $amount;
            }
        }

        return new WalletSummary(
            totalEarned: $this->format($totalPaid),
            pending: $this->format($totalPending),
            awaitingAccount: $this->format($creator->canReceivePayouts() ? 0.0 : $totalPending),
            failed: $this->format($totalFailed),
            paidCount: $paidCount,
            pendingCount: $pendingCount,
            contentEarned: $this->format($contentEarned),
            contentPending: $this->format($contentPending),
            reimbursementsPaid: $this->format($reimbursementsPaid),
            reimbursementsPending: $this->format($reimbursementsPending),
        );
    }

    private function format(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}
