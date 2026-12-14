import { MapPin } from 'lucide-react';
import { COUNTRIES } from '@/lib/countries';
import type { ShippingAddress } from '@/types';

type Props = {
    address: ShippingAddress;
};

/** Read-only delivery address (shown only to the creator and their brand). */
export function ShippingAddressCard({ address }: Props) {
    const country =
        COUNTRIES.find((c) => c.code === address.country)?.name ??
        address.country;

    return (
        <div className="flex gap-3 rounded-lg border p-3 text-sm">
            <MapPin className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <address className="not-italic">
                <p className="font-medium">{address.recipient_name}</p>
                <p>{address.line1}</p>
                {address.line2 && <p>{address.line2}</p>}
                <p>
                    {[address.city, address.region, address.postal_code]
                        .filter(Boolean)
                        .join(', ')}
                </p>
                <p>{country}</p>
                {address.phone && (
                    <p className="text-muted-foreground">{address.phone}</p>
                )}
            </address>
        </div>
    );
}
