import { History } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    PROBLEM_TYPE_LABELS,
    fulfillmentEventLabel,
} from '@/lib/product-fulfillment';
import type { ProductFulfillmentEvent, ProductProblemType } from '@/types';

type Props = {
    events: ProductFulfillmentEvent[];
};

function eventDetail(event: ProductFulfillmentEvent): string | null {
    const meta = event.meta ?? {};

    if (event.event === 'problem_reported' && typeof meta.type === 'string') {
        const label =
            PROBLEM_TYPE_LABELS[meta.type as ProductProblemType] ?? meta.type;

        return meta.details ? `${label}: ${meta.details}` : label;
    }

    if (event.event === 'problem_resolved') {
        const parts = [meta.resolution as string | undefined];

        if (meta.reship) {
            parts.push('Re-shipping the product.');
        }

        if (meta.extended_days) {
            parts.push(`Deadline extended by ${meta.extended_days} days.`);
        }

        return parts.filter(Boolean).join(' ') || null;
    }

    if (
        (event.event === 'shipped' || event.event === 'tracking_updated') &&
        meta.carrier
    ) {
        return [meta.carrier, meta.tracking_number].filter(Boolean).join(' · ');
    }

    if (event.event === 'rejected' && meta.reason) {
        return String(meta.reason);
    }

    return null;
}

/** Audit history of a product arrangement, oldest first. */
export function FulfillmentTimeline({ events }: Props) {
    return (
        <Card>
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <History className="size-4" />
                    History
                </CardTitle>
            </CardHeader>
            <CardContent>
                <ol className="space-y-3 border-l pl-4">
                    {events.map((event) => {
                        const detail = eventDetail(event);

                        return (
                            <li key={event.id} className="relative text-sm">
                                <span className="absolute top-1.5 -left-[21px] size-2.5 rounded-full border-2 border-background bg-primary" />
                                <p className="font-medium">
                                    {fulfillmentEventLabel(event.event)}
                                </p>
                                {detail && (
                                    <p className="text-muted-foreground">
                                        {detail}
                                    </p>
                                )}
                                <p className="text-xs text-muted-foreground">
                                    {new Date(event.created_at).toLocaleString(
                                        'en-US',
                                        {
                                            month: 'short',
                                            day: 'numeric',
                                            hour: 'numeric',
                                            minute: '2-digit',
                                        },
                                    )}
                                    {event.actor_name
                                        ? ` · ${event.actor_name}`
                                        : ''}
                                </p>
                            </li>
                        );
                    })}
                </ol>
            </CardContent>
        </Card>
    );
}
