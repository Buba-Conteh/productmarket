import { Link, usePage } from '@inertiajs/react';
import { AlertTriangle, Trophy } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatShortDate } from '@/lib/product-fulfillment';
import { cn } from '@/lib/utils';

/**
 * Shown to brands on every page while an ended contest still needs a winner.
 * Turns red once the account is restricted.
 */
export function WinnerSelectionBanner() {
    const { pendingWinnerSelection: pending } = usePage().props;

    if (!pending) {
        return null;
    }

    const Icon = pending.locked ? AlertTriangle : Trophy;

    return (
        <div
            role="alert"
            className={cn(
                'mx-4 mt-4 flex flex-col gap-3 rounded-lg border p-4 text-sm sm:flex-row sm:items-center sm:justify-between',
                pending.locked
                    ? 'border-destructive/40 bg-destructive/10 text-destructive'
                    : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200',
            )}
        >
            <div className="flex items-start gap-3">
                <Icon className="mt-0.5 size-4 shrink-0" />
                <p>
                    {pending.locked ? (
                        <>
                            Your account is restricted until you pick a winner
                            for <strong>{pending.title}</strong>. If no winner
                            is chosen by {formatShortDate(pending.splits_at)},
                            the prize will be split between all eligible
                            entries.
                        </>
                    ) : (
                        <>
                            <strong>{pending.title}</strong> has ended. Pick a
                            winner by {formatShortDate(pending.locks_at)} to
                            keep full access to your account.
                        </>
                    )}
                </p>
            </div>
            <Button asChild size="sm" variant="outline" className="shrink-0">
                <Link href={`/campaigns/${pending.campaign_id}/entries`}>
                    Choose a winner
                </Link>
            </Button>
        </div>
    );
}
