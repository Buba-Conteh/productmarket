import { ExternalLink, Truck } from 'lucide-react';
import { formatShortDate } from '@/lib/product-fulfillment';
import type { ProductFulfillment } from '@/types';

type Props = {
    fulfillment: Pick<
        ProductFulfillment,
        'carrier' | 'tracking_number' | 'tracking_url' | 'shipped_at'
    >;
};

/** Carrier, tracking number and link for a shipped product. */
export function TrackingDetails({ fulfillment: f }: Props) {
    return (
        <div className="flex gap-3 rounded-lg border p-3 text-sm">
            <Truck className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div className="min-w-0 space-y-0.5">
                <p className="font-medium">
                    {f.carrier ?? 'Carrier not given'}
                </p>
                {f.tracking_number && (
                    <p className="font-mono text-xs break-all">
                        {f.tracking_number}
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    Shipped {formatShortDate(f.shipped_at)}
                </p>
                {f.tracking_url && (
                    <a
                        href={f.tracking_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex items-center gap-1 text-xs text-primary hover:underline"
                    >
                        Track package
                        <ExternalLink className="size-3" />
                    </a>
                )}
            </div>
        </div>
    );
}
