import { Package } from 'lucide-react';
import { cn } from '@/lib/utils';

type Props = {
    className?: string;
};

/** Tells creators the brand ships a free product to hired creators. */
export function FreeProductBadge({ className }: Props) {
    return (
        <span
            title="The brand sends hired creators this product for free."
            className={cn(
                'inline-flex items-center gap-1 rounded-full bg-violet-600 px-2 py-0.5 text-xs font-medium text-white shadow',
                className,
            )}
        >
            <Package className="size-3" />
            Free product
        </span>
    );
}
