import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { ProductFulfillment } from '@/types';

type Props = {
    fulfillment: ProductFulfillment;
};

/** Horizontal step tracker: request → approval → address → shipped → received → accepted. */
export function FulfillmentProgress({ fulfillment: f }: Props) {
    const steps = [
        { label: 'Requested', done: true },
        { label: 'Approved', done: f.status === 'approved' },
        {
            label: 'Address',
            done:
                f.status === 'approved' &&
                f.shipment_status !== 'awaiting_address',
        },
        { label: 'Shipped', done: f.shipped_at !== null },
        { label: 'Received', done: f.received_at !== null },
        { label: 'Content accepted', done: f.content_approved_at !== null },
    ];

    return (
        <ol className="grid grid-cols-3 gap-y-3 sm:grid-cols-6">
            {steps.map((step, i) => (
                <li
                    key={step.label}
                    className="flex flex-col items-center gap-1.5 text-center"
                >
                    <span
                        className={cn(
                            'flex size-7 items-center justify-center rounded-full border text-xs font-medium',
                            step.done
                                ? 'border-emerald-600 bg-emerald-600 text-white'
                                : 'border-border text-muted-foreground',
                        )}
                    >
                        {step.done ? <Check className="size-3.5" /> : i + 1}
                    </span>
                    <span
                        className={cn(
                            'text-xs',
                            step.done ? 'font-medium' : 'text-muted-foreground',
                        )}
                    >
                        {step.label}
                    </span>
                </li>
            ))}
        </ol>
    );
}
