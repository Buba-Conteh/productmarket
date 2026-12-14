import { router } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { LATE_STAGE_LABELS, formatShortDate } from '@/lib/product-fulfillment';
import type { ProductFulfillment } from '@/types';

type Props = {
    fulfillment: ProductFulfillment;
    audience: 'brand' | 'creator';
    /** Brand side only: the campaign the job belongs to. */
    campaignId?: string;
};

/**
 * A platform deadline was missed. Either side may cancel; the brand may
 * instead give more time.
 */
export function LateJobPanel({ fulfillment: f, audience, campaignId }: Props) {
    const [days, setDays] = useState('3');
    const [processing, setProcessing] = useState(false);

    if (!f.late_reason) {
        return null;
    }

    const base =
        audience === 'brand'
            ? `/campaigns/${campaignId}/products/${f.id}`
            : `/products/${f.id}`;

    function cancel() {
        const reason = prompt(
            'Why are you cancelling? The other side will see this.',
        );

        if (!reason?.trim()) {
            return;
        }

        setProcessing(true);
        router.post(
            `${base}/cancel`,
            { reason: reason.trim() },
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    }

    function extend() {
        setProcessing(true);
        router.post(
            `${base}/extend`,
            { days: Number(days) },
            { preserveScroll: true, onFinish: () => setProcessing(false) },
        );
    }

    return (
        <div className="space-y-3 rounded-lg border border-rose-500/30 bg-rose-500/5 p-4">
            <p className="flex items-start gap-2 text-sm text-rose-700 dark:text-rose-400">
                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                <span>
                    <strong>{LATE_STAGE_LABELS[f.late_reason]}</strong> since{' '}
                    {formatShortDate(f.late_at)}. The job can be given more time
                    or cancelled.
                </span>
            </p>

            <div className="flex flex-wrap items-center gap-2">
                {audience === 'brand' && (
                    <>
                        <Input
                            type="number"
                            min="1"
                            max="30"
                            value={days}
                            onChange={(e) => setDays(e.target.value)}
                            className="w-20"
                            aria-label="Extra days"
                        />
                        <Button
                            size="sm"
                            onClick={extend}
                            disabled={processing || Number(days) < 1}
                        >
                            Give more days
                        </Button>
                    </>
                )}
                <Button
                    size="sm"
                    variant="outline"
                    onClick={cancel}
                    disabled={processing}
                >
                    Cancel job
                </Button>
            </div>
        </div>
    );
}
