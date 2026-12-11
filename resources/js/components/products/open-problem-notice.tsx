import { AlertTriangle } from 'lucide-react';
import { PROBLEM_TYPE_LABELS } from '@/lib/product-fulfillment';
import type { ProductFulfillment } from '@/types';

type Props = {
    fulfillment: Pick<ProductFulfillment, 'problem_type' | 'problem_details'>;
    audience: 'creator' | 'brand';
};

/** Banner for a reported shipping problem awaiting the brand's resolution. */
export function OpenProblemNotice({ fulfillment, audience }: Props) {
    if (!fulfillment.problem_type) {
        return null;
    }

    return (
        <div className="flex gap-3 rounded-lg bg-rose-500/10 p-3 text-sm text-rose-700 ring-1 ring-rose-500/20 ring-inset dark:text-rose-400">
            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
            <div>
                <p className="font-medium">
                    {PROBLEM_TYPE_LABELS[fulfillment.problem_type]}
                    {audience === 'creator'
                        ? ' — waiting for the brand to respond'
                        : ' — reported by the creator'}
                </p>
                {fulfillment.problem_details && (
                    <p className="mt-0.5">{fulfillment.problem_details}</p>
                )}
            </div>
        </div>
    );
}
