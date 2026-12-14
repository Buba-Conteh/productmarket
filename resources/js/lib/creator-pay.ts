import type { Campaign } from '@/types';

/**
 * Creator take-home math. Mirrors PayoutService::calculateAmounts() — the fee
 * is the campaign's snapshotted platform_fee_pct, deducted from every payout.
 */

/** Escrow states that mean the brand's money is sitting in the platform. */
const FUNDED_ESCROW_STATUSES = ['held', 'partially_released'];

export function isEscrowFunded(campaign: Campaign): boolean {
    const status = campaign.escrow_transaction?.status;

    return status !== undefined && FUNDED_ESCROW_STATUSES.includes(status);
}

export function feePct(campaign: Campaign): number {
    return Number(campaign.platform_fee_pct ?? 0);
}

/** What the creator keeps from a gross amount, rounded to cents. */
export function netAmount(
    gross: string | number | null | undefined,
    pct: number,
): number {
    const value = Number(gross ?? 0);

    return Math.round(value * (1 - pct / 100) * 100) / 100;
}

/**
 * One-line take-home summary for a campaign card, e.g. "You keep $850".
 * Null when the campaign has no fixed amount to quote (open-bid pitches).
 */
export function takeHomeHeadline(campaign: Campaign): string | null {
    const pct = feePct(campaign);
    const usd = (n: number) => `$${n.toLocaleString('en-US')}`;

    switch (campaign.type) {
        case 'contest':
            return campaign.contest_details
                ? `You keep ${usd(netAmount(campaign.contest_details.prize_amount, pct))} if you win`
                : null;
        case 'ripple':
            return campaign.ripple_details
                ? `You keep ${usd(netAmount(campaign.ripple_details.initial_fee, pct))} upfront + views`
                : null;
        case 'pitch':
            return campaign.pitch_details?.max_bid
                ? `Keep up to ${usd(netAmount(campaign.pitch_details.max_bid, pct))}`
                : null;
        default:
            return null;
    }
}
