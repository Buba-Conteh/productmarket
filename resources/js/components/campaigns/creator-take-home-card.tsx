import { Wallet } from 'lucide-react';
import { EscrowFundedBadge } from '@/components/campaigns/escrow-funded-badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { feePct, isEscrowFunded, netAmount } from '@/lib/creator-pay';
import { formatUsd } from '@/lib/format';
import type { Campaign } from '@/types';

type Line = { label: string; gross: number; net: number };

function takeHomeLines(campaign: Campaign, pct: number): Line[] {
    const line = (label: string, gross: string | number | null) => ({
        label,
        gross: Number(gross ?? 0),
        net: netAmount(gross, pct),
    });

    switch (campaign.type) {
        case 'contest': {
            const d = campaign.contest_details;

            if (!d) {
                return [];
            }

            return [
                line('Winner prize', d.prize_amount),
                ...(d.runner_up_prize
                    ? [line('Runner-up prize', d.runner_up_prize)]
                    : []),
            ];
        }

        case 'ripple': {
            const d = campaign.ripple_details;

            if (!d) {
                return [];
            }

            const perMilestone =
                (Number(d.rpm_rate) * Number(d.milestone_interval)) / 1000;

            return [
                line('Upfront fee on approval', d.initial_fee),
                line('Per 1K verified views', d.rpm_rate),
                line(
                    `Per ${Number(d.milestone_interval).toLocaleString()} views milestone`,
                    perMilestone,
                ),
            ];
        }

        case 'pitch': {
            const d = campaign.pitch_details;

            return [
                ...(d?.min_bid ? [line('Minimum bid', d.min_bid)] : []),
                ...(d?.max_bid ? [line('Maximum bid', d.max_bid)] : []),
            ];
        }

        default:
            return [];
    }
}

type Props = {
    campaign: Campaign;
};

/** Sidebar card on the creator campaign page: escrow status + exact take-home pay. */
export function CreatorTakeHomeCard({ campaign }: Props) {
    const pct = feePct(campaign);
    const lines = takeHomeLines(campaign, pct);
    const funded = isEscrowFunded(campaign);

    if (lines.length === 0 && !funded) {
        return null;
    }

    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <Wallet className="size-4" />
                    Your take-home pay
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-3">
                {funded && (
                    <div className="space-y-1">
                        <EscrowFundedBadge />
                        <p className="text-xs text-muted-foreground">
                            The brand has already paid this budget into escrow,
                            so approved work gets paid.
                        </p>
                    </div>
                )}

                {lines.map((l) => (
                    <div
                        key={l.label}
                        className="flex items-baseline justify-between gap-3 text-sm"
                    >
                        <span className="text-muted-foreground">{l.label}</span>
                        <span className="text-right">
                            <span className="font-semibold text-green-600">
                                {formatUsd(l.net)}
                            </span>
                            <span className="block text-xs text-muted-foreground">
                                of {formatUsd(l.gross)}
                            </span>
                        </span>
                    </div>
                ))}

                {lines.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        Amounts shown after the {pct}% platform fee.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}
