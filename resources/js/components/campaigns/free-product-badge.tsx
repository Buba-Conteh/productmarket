import { Package, Receipt } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { FulfillmentMethod } from '@/types';

type Props = {
    className?: string;
    method?: FulfillmentMethod;
};

/** Tells creators the campaign includes a brand-shipped or reimbursed product. */
export function FreeProductBadge({ className, method }: Props) {
    const isReimbursed = method === 'creator_purchases';
    const isEither = method === 'either';
    const label = isReimbursed
        ? 'Reimbursed product'
        : isEither
          ? 'Free or reimbursed'
          : 'Free product';
    const title = isReimbursed
        ? 'Approved creators buy this product and get reimbursed (0% platform fee).'
        : isEither
          ? 'Approved creators can receive a free shipment or buy & get reimbursed.'
          : 'The brand sends hired creators this product for free.';

    return (
        <span
            title={title}
            className={cn(
                'inline-flex items-center gap-1 rounded-full bg-violet-600 px-2 py-0.5 text-xs font-medium text-white shadow',
                className,
            )}
        >
            {isReimbursed ? (
                <Receipt className="size-3" />
            ) : (
                <Package className="size-3" />
            )}
            {label}
        </span>
    );
}
