import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ProductFulfillment } from '@/types';

type Props = {
    campaignId: string;
    fulfillment: Pick<
        ProductFulfillment,
        'id' | 'carrier' | 'tracking_number' | 'tracking_url' | 'shipped_at'
    >;
    onDone?: () => void;
};

/** Brand records (or corrects) the carrier and tracking for a shipment. */
export function ShipmentForm({ campaignId, fulfillment, onDone }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        carrier: fulfillment.carrier ?? '',
        tracking_number: fulfillment.tracking_number ?? '',
        tracking_url: fulfillment.tracking_url ?? '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(`/campaigns/${campaignId}/products/${fulfillment.id}/ship`, {
            preserveScroll: true,
            onSuccess: () => onDone?.(),
        });
    }

    return (
        <form onSubmit={submit} className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1.5">
                    <Label htmlFor="ship_carrier">Carrier</Label>
                    <Input
                        id="ship_carrier"
                        required
                        value={data.carrier}
                        onChange={(e) => setData('carrier', e.target.value)}
                        placeholder="e.g. UPS, USPS, DHL"
                    />
                    {errors.carrier && (
                        <p className="text-xs text-destructive">
                            {errors.carrier}
                        </p>
                    )}
                </div>
                <div className="space-y-1.5">
                    <Label htmlFor="ship_tracking">
                        Tracking number (optional)
                    </Label>
                    <Input
                        id="ship_tracking"
                        value={data.tracking_number}
                        onChange={(e) =>
                            setData('tracking_number', e.target.value)
                        }
                    />
                    {errors.tracking_number && (
                        <p className="text-xs text-destructive">
                            {errors.tracking_number}
                        </p>
                    )}
                </div>
                <div className="space-y-1.5 sm:col-span-2">
                    <Label htmlFor="ship_url">Tracking link (optional)</Label>
                    <Input
                        id="ship_url"
                        type="url"
                        value={data.tracking_url}
                        onChange={(e) =>
                            setData('tracking_url', e.target.value)
                        }
                        placeholder="https://"
                    />
                    {errors.tracking_url && (
                        <p className="text-xs text-destructive">
                            {errors.tracking_url}
                        </p>
                    )}
                </div>
            </div>
            <Button type="submit" disabled={processing}>
                {fulfillment.shipped_at ? 'Update tracking' : 'Mark as shipped'}
            </Button>
        </form>
    );
}
