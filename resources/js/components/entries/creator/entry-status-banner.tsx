import { Link } from '@inertiajs/react';
import { FileEdit, Trophy, XCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { Entry } from '@/types';

type Props = {
    entry: Entry;
};

/**
 * Renders status-specific action/outcome callouts (brand edit request,
 * rejection feedback, or contest win notice) with consistent dark-mode-safe
 * tints.
 */
export function EntryStatusBanner({ entry }: Props) {
    const pendingEdits = entry.edit_requests?.filter(
        (er) => er.status === 'pending',
    );

    return (
        <div className="space-y-4">
            {pendingEdits && pendingEdits.length > 0 && (
                <div className="mb-6 rounded-2xl bg-amber-500/10 p-4 ring-1 ring-amber-500/25 ring-inset">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div className="flex items-start gap-3">
                            <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-700 dark:text-amber-400">
                                <FileEdit className="size-4" />
                            </span>
                            <div className="space-y-1">
                                <h2 className="text-sm font-semibold text-amber-800 dark:text-amber-300">
                                    Edit requested by brand
                                </h2>
                                <div className="space-y-1">
                                    {pendingEdits.map((er) => (
                                        <p
                                            key={er.id}
                                            className="text-sm leading-relaxed text-amber-900/90 dark:text-amber-200/90"
                                        >
                                            {er.notes}
                                        </p>
                                    ))}
                                </div>
                            </div>
                        </div>
                        <Button size="sm" asChild className="shrink-0">
                            <Link href={`/discover/${entry.campaign_id}/entry`}>
                                Edit and resubmit
                            </Link>
                        </Button>
                    </div>
                </div>
            )}

            {entry.status === 'rejected' && entry.rejection_reason && (
                <div className="mb-6 rounded-2xl bg-rose-500/10 p-4 ring-1 ring-rose-500/25 ring-inset">
                    <div className="flex items-start gap-3">
                        <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-xl bg-rose-500/15 text-rose-700 dark:text-rose-400">
                            <XCircle className="size-4" />
                        </span>
                        <div className="space-y-1">
                            <h2 className="text-sm font-semibold text-rose-800 dark:text-rose-300">
                                Entry not approved
                            </h2>
                            <p className="text-sm leading-relaxed text-rose-900/90 dark:text-rose-200/90">
                                {entry.rejection_reason}
                            </p>
                        </div>
                    </div>
                </div>
            )}

            {entry.status === 'won' && (
                <div className="mb-6 rounded-2xl bg-emerald-500/10 p-4 ring-1 ring-emerald-500/25 ring-inset">
                    <div className="flex items-start gap-3">
                        <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-700 dark:text-emerald-400">
                            <Trophy className="size-4" />
                        </span>
                        <div className="space-y-1">
                            <h2 className="text-sm font-semibold text-emerald-800 dark:text-emerald-300">
                                You won this contest!
                            </h2>
                            <p className="text-sm leading-relaxed text-emerald-900/90 dark:text-emerald-200/90">
                                Post your video using the publishing card below
                                and mark your entry as live to complete your
                                submission.
                            </p>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
