import { Clock } from 'lucide-react';
import type { ProductFulfillment } from '@/types';

type Props = {
    fulfillment: ProductFulfillment;
    audience: 'brand' | 'creator';
};

/** Why a product job is over: declined, expired or cancelled. */
export function EndedJobNotice({ fulfillment: f, audience }: Props) {
    let message: string;

    switch (f.status) {
        case 'expired':
            message =
                audience === 'brand'
                    ? 'This request expired because it was not reviewed in time.'
                    : 'This request expired because the brand did not review it in time.';
            break;
        case 'cancelled':
            message = `This product job was cancelled${
                f.cancellation_reason ? `: ${f.cancellation_reason}` : '.'
            }`;
            break;
        default:
            message = `Request declined${
                f.rejection_reason ? `: ${f.rejection_reason}` : '.'
            }`;
    }

    return (
        <p className="flex items-center gap-2 rounded-lg bg-muted p-3 text-sm text-muted-foreground">
            <Clock className="size-4 shrink-0" />
            {message}
        </p>
    );
}
