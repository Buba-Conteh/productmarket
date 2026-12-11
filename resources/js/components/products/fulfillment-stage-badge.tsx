import {
    FULFILLMENT_TONE_STYLES,
    fulfillmentStage,
} from '@/lib/product-fulfillment';
import { cn } from '@/lib/utils';

type Props = {
    fulfillment: Parameters<typeof fulfillmentStage>[0];
    className?: string;
};

/** Coloured chip naming where a product arrangement stands. */
export function FulfillmentStageBadge({ fulfillment, className }: Props) {
    const { label, tone } = fulfillmentStage(fulfillment);

    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset',
                FULFILLMENT_TONE_STYLES[tone],
                className,
            )}
        >
            {label}
        </span>
    );
}
