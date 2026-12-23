import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { Entry } from '@/types';

type Props = {
    entry: Entry;
};

type StepState = 'complete' | 'current' | 'upcoming';

function formatShortDate(date: string | null): string | null {
    if (!date) {
        return null;
    }

    return new Date(date).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
    });
}

function activeStageIndex(entry: Entry): number {
    if (entry.status === 'live') {
        return 3;
    }

    if (entry.status === 'approved' || entry.status === 'won') {
        return 2;
    }

    if (entry.status === 'pending_review') {
        return 1;
    }

    return 0;
}

/**
 * Horizontal progress strip for active entries (Submitted → In review →
 * Approved/Won → Live) so the creator can immediately see where their entry
 * stands and what happens next.
 */
export function EntryLifecycleStepper({ entry }: Props) {
    if (
        entry.status === 'draft' ||
        entry.status === 'rejected' ||
        entry.status === 'not_selected' ||
        entry.status === 'disqualified'
    ) {
        return null;
    }

    const stage = activeStageIndex(entry);
    const approvalLabel =
        entry.status === 'won' ? 'Selected winner' : 'Approved';

    const steps = [
        {
            key: 'submitted',
            label: 'Submitted',
            date: formatShortDate(entry.submitted_at ?? entry.created_at),
        },
        {
            key: 'review',
            label: 'Brand review',
            date: null,
        },
        {
            key: 'approved',
            label: approvalLabel,
            date: formatShortDate(entry.approved_at),
        },
        {
            key: 'live',
            label: 'Live',
            date: formatShortDate(entry.live_at),
        },
    ];

    return (
        <div className="mb-6 rounded-2xl border border-border/80 bg-card px-4 py-3.5 sm:px-5">
            <ol className="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-2">
                {steps.map((step, index) => {
                    const state: StepState =
                        stage === 3 || index < stage
                            ? 'complete'
                            : index === stage
                              ? 'current'
                              : 'upcoming';

                    return (
                        <li
                            key={step.key}
                            className="flex items-center gap-2.5"
                        >
                            <span
                                className={cn(
                                    'flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold transition-colors',
                                    state === 'complete' &&
                                        'bg-emerald-500/15 text-emerald-700 ring-1 ring-emerald-500/30 ring-inset dark:text-emerald-400',
                                    state === 'current' &&
                                        'bg-primary text-primary-foreground shadow-xs',
                                    state === 'upcoming' &&
                                        'bg-muted text-muted-foreground ring-1 ring-border ring-inset',
                                )}
                            >
                                {state === 'complete' ? (
                                    <Check className="size-3.5" />
                                ) : (
                                    index + 1
                                )}
                            </span>
                            <div className="min-w-0">
                                <p
                                    className={cn(
                                        'truncate text-xs font-medium',
                                        state === 'upcoming'
                                            ? 'text-muted-foreground'
                                            : 'text-foreground',
                                    )}
                                >
                                    {step.label}
                                </p>
                                {step.date && (
                                    <p className="text-[11px] text-muted-foreground tabular-nums">
                                        {step.date}
                                    </p>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}
