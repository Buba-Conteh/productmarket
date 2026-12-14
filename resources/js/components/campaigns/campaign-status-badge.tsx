import { campaignStatusStyle } from '@/lib/campaign-type';
import { cn } from '@/lib/utils';

type Props = {
    status: string;
    /**
     * `overlay` renders on a solid high-contrast pill so status stays legible
     * over arbitrary light, dark, or busy campaign thumbnails.
     * `inline` uses the soft tinted style for card bodies and tables.
     */
    variant?: 'overlay' | 'inline';
    className?: string;
};

const OVERLAY_STYLES: Record<string, { dot: string; text: string }> = {
    draft: {
        dot: 'bg-zinc-400',
        text: 'text-zinc-700 dark:text-zinc-200',
    },
    pending_escrow: {
        dot: 'bg-amber-500',
        text: 'text-amber-800 dark:text-amber-300',
    },
    active: {
        dot: 'bg-emerald-500',
        text: 'text-emerald-800 dark:text-emerald-300',
    },
    closed: {
        dot: 'bg-orange-500',
        text: 'text-orange-800 dark:text-orange-300',
    },
    completed: {
        dot: 'bg-blue-500',
        text: 'text-blue-800 dark:text-blue-300',
    },
    cancelled: {
        dot: 'bg-rose-500',
        text: 'text-rose-800 dark:text-rose-300',
    },
};

export function CampaignStatusBadge({
    status,
    variant = 'overlay',
    className,
}: Props) {
    const label = status.replace(/_/g, ' ');

    if (variant === 'inline') {
        return (
            <span
                className={cn(
                    'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ring-1 ring-inset',
                    campaignStatusStyle(status),
                    className,
                )}
            >
                {label}
            </span>
        );
    }

    const tone = OVERLAY_STYLES[status] ?? OVERLAY_STYLES.draft;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full bg-white/95 px-2.5 py-0.5 text-xs font-semibold capitalize shadow-sm ring-1 ring-black/10 backdrop-blur-sm dark:bg-zinc-900/95 dark:ring-white/15',
                tone.text,
                className,
            )}
        >
            <span
                aria-hidden
                className={cn('size-1.5 shrink-0 rounded-full', tone.dot)}
            />
            {label}
        </span>
    );
}
