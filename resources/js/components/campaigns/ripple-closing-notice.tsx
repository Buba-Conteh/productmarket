import { CalendarClock } from 'lucide-react';
import { formatDateLong } from '@/lib/campaign-format';
import { formatUsd } from '@/lib/format';
import type { Campaign } from '@/types';

type Props = {
    campaign: Campaign;
};

function closingCopy(
    campaign: Campaign,
): { title: string; description: string } | null {
    const details = campaign.ripple_details;

    if (campaign.status === 'closed' && details?.earning_ends_at) {
        return {
            title: `Creators keep earning until ${formatDateLong(details.earning_ends_at)}`,
            description:
                'After that the campaign ends and your unused budget is refunded to your card. Review any waiting entries before then, or they are marked as not selected.',
        };
    }

    if (campaign.status !== 'completed' || !details?.closing_refund_amount) {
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
export function RippleClosingNotice({ campaign }: Props) {
    const copy = closingCopy(campaign);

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
