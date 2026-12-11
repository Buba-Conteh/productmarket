import { useForm } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { COUNTRIES } from '@/lib/countries';
import type { ShippingAddress } from '@/types';

type Props = {
    fulfillmentId: string;
    current?: ShippingAddress | null;
    /** Limits the country list; empty means anywhere. */
    eligibleCountries: string[];
    onDone?: () => void;
};

type AddressField =
    | 'recipient_name'
    | 'phone'
    | 'line1'
    | 'line2'
    | 'city'
    | 'region'
    | 'postal_code';

const FIELDS: {
    key: AddressField;
    label: string;
    required?: boolean;
    span?: boolean;
}[] = [
    { key: 'recipient_name', label: 'Full name', required: true, span: true },
    { key: 'line1', label: 'Address line 1', required: true, span: true },
    { key: 'line2', label: 'Address line 2', span: true },
    { key: 'city', label: 'City', required: true },
    { key: 'region', label: 'State / region' },
    { key: 'postal_code', label: 'Postal code', required: true },
    { key: 'phone', label: 'Phone (for the courier)' },
];

/** Creator enters or edits where the brand should ship the product. */
export function ShippingAddressForm({
    fulfillmentId,
    current,
    eligibleCountries,
    onDone,
}: Props) {
    const { data, setData, put, processing, errors } = useForm({
        recipient_name: current?.recipient_name ?? '',
        phone: current?.phone ?? '',
        line1: current?.line1 ?? '',
        line2: current?.line2 ?? '',
        city: current?.city ?? '',
        region: current?.region ?? '',
        postal_code: current?.postal_code ?? '',
        country:
            current?.country ??
            (eligibleCountries.length === 1 ? eligibleCountries[0] : ''),
    });

    const countries =
        eligibleCountries.length > 0
            ? COUNTRIES.filter((c) => eligibleCountries.includes(c.code))
            : COUNTRIES;

    function submit(e: FormEvent) {
        e.preventDefault();
        put(`/products/${fulfillmentId}/address`, {
            preserveScroll: true,
            onSuccess: () => onDone?.(),
        });
    }

    return (
        <form onSubmit={submit} className="space-y-4">
            <div className="grid gap-3 sm:grid-cols-2">
                {FIELDS.map((field) => (
                    <div
                        key={field.key}
                        className={
                            field.span
                                ? 'space-y-1.5 sm:col-span-2'
                                : 'space-y-1.5'
                        }
                    >
                        <Label htmlFor={`addr_${field.key}`}>
                            {field.label}
                            {!field.required && (
                                <span className="text-muted-foreground">
                                    {' '}
                                    (optional)
                                </span>
                            )}
                        </Label>
                        <Input
                            id={`addr_${field.key}`}
                            value={data[field.key]}
                            required={field.required}
                            onChange={(e) => setData(field.key, e.target.value)}
                        />
                        {errors[field.key] && (
                            <p className="text-xs text-destructive">
                                {errors[field.key]}
                            </p>
                        )}
                    </div>
                ))}

                <div className="space-y-1.5">
                    <Label>Country</Label>
                    <Select
                        value={data.country}
                        onValueChange={(v) => setData('country', v)}
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue placeholder="Select country" />
                        </SelectTrigger>
                        <SelectContent>
                            {countries.map((c) => (
                                <SelectItem key={c.code} value={c.code}>
                                    {c.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {errors.country && (
                        <p className="text-xs text-destructive">
                            {errors.country}
                        </p>
                    )}
                </div>
            </div>

            <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                <Lock className="size-3" />
                Only this brand can see your address. It is stored encrypted.
            </p>

            <Button type="submit" disabled={processing || !data.country}>
                {processing ? 'Saving…' : 'Save address'}
            </Button>
        </form>
    );
}
