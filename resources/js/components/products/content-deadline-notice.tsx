import { CalendarClock } from 'lucide-react';
import { daysUntil, formatShortDate } from '@/lib/product-fulfillment';
import { cn } from '@/lib/utils';

type Props = {
    dueAt: string;
};

/** Content deadline that started when the product arrived. */
export function ContentDeadlineNotice({ dueAt }: Props) {
    const days = daysUntil(dueAt);
    const overdue = days < 0;

    return (
        <div
            className={cn(
                'flex items-center gap-2 rounded-lg p-3 text-sm ring-1 ring-inset',
                overdue
                    ? 'bg-rose-500/10 text-rose-700 ring-rose-500/20 dark:text-rose-400'
                    : 'bg-blue-500/10 text-blue-700 ring-blue-500/20 dark:text-blue-400',
            )}
        >
            <CalendarClock className="size-4 shrink-0" />
            <span>
                Content due {formatShortDate(dueAt)} —{' '}
                {overdue
                    ? `${Math.abs(days)} day${Math.abs(days) === 1 ? '' : 's'} overdue`
                    : `${days} day${days === 1 ? '' : 's'} left`}
            </span>
        </div>
    );
}
