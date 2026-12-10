import { ShieldCheck } from 'lucide-react';
import { cn } from '@/lib/utils';

type Props = {
    className?: string;
};

/** Tells creators the brand has already paid the campaign budget into escrow. */
export function EscrowFundedBadge({ className }: Props) {
    return (
        <span
            title="The brand has already deposited this campaign's budget. Payouts come from escrow."
            className={cn(
                'inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-medium text-white shadow',
                className,
            )}
        >
            <ShieldCheck className="size-3" />
            Escrow funded
        </span>
    );
}
