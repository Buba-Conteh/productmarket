import { CalendarClock } from 'lucide-react';
import { formatDateLong } from '@/lib/campaign-format';
import { formatUsd } from '@/lib/format';
import type { Campaign, RippleClosingStage } from '@/types';

type Props = {
    campaign: Campaign;
    stage: RippleClosingStage | null;
};

function closingCopy({
    campaign,
    stage,
}: Props): { title: string; description: string } | null {
    const details = campaign.ripple_details;

    if (stage === 'earning' && details?.earning_ends_at) {
        return {
            title: `Creators keep earning until ${formatDateLong(details.earning_ends_at)}`,
            description:
                'After that the campaign ends and your unused budget is refunded to your card. Review any waiting entries before then, or they are marked as not selected.',
        };
    }

    if (stage === 'products') {
        return {
            title: 'The earning period has ended',
            description:
                'A creator is still making content with your product. Once that job is settled, the campaign ends and your unused budget is refunded to your card. You can still review waiting entries until then.',
        };
    }

    if (stage === 'finishing') {
        return {
            title: 'The earning period has ended',
            description:
                "We're checking the final views, then your unused budget is refunded to your card. This can take a couple of days.",
        };
    }

    // A refund of 0 still has something to say, so only skip a missing one.
    if (
        campaign.status !== 'completed' ||
        details?.closing_refund_amount == null
    ) {
        return null;
    }

    const amount = formatUsd(details.closing_refund_amount);

    if (!details.closing_refunded_at) {
        return {
            title: 'Campaign ended',
            description: `Your refund of ${amount} is being processed.`,
        };
    }

    return {
        title: 'Campaign ended',
        description:
            Number(details.closing_refund_amount) > 0
                ? `We refunded your unused budget of ${amount} on ${formatDateLong(details.closing_refunded_at)}.`
                : 'The whole budget went to creators, so there was nothing to refund.',
    };
}

/**
 * Where a closing Ripple campaign stands: how long creators keep earning, and
 * what happened to the unused budget. Shown to the brand only.
 */
export function RippleClosingNotice({ campaign, stage }: Props) {
    const copy = closingCopy({ campaign, stage });

    if (!copy) {
        return null;
    }

    return (
        <div className="flex items-start gap-3 rounded-xl border bg-muted/30 px-4 py-3">
            <CalendarClock className="mt-0.5 size-4 shrink-0 text-primary" />
            <div className="space-y-0.5">
                <p className="text-sm font-medium">{copy.title}</p>
                <p className="text-sm text-muted-foreground">
                    {copy.description}
                </p>
            </div>
        </div>
    );
}
