import { Receipt, Truck } from 'lucide-react';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import type { ChosenFulfillmentMethod } from '@/types';

type Props = {
    value: ChosenFulfillmentMethod;
    onChange: (method: ChosenFulfillmentMethod) => void;
};

const OPTIONS: {
    method: ChosenFulfillmentMethod;
    label: string;
    icon: typeof Truck;
}[] = [
    { method: 'brand_ships', label: 'Brand ships it', icon: Truck },
    { method: 'creator_purchases', label: 'Buy & reimburse', icon: Receipt },
];

/**
 * Lets the creator choose how to get the product on offers that allow both
 * brand shipping and buy & reimburse.
 */
export function FulfillmentMethodPicker({ value, onChange }: Props) {
    return (
        <div className="space-y-1.5">
            <Label className="text-xs">Choose how to get the product</Label>
            <div className="grid grid-cols-2 gap-2">
                {OPTIONS.map(({ method, label, icon: Icon }) => (
                    <button
                        key={method}
                        type="button"
                        onClick={() => onChange(method)}
                        className={cn(
                            'flex flex-col items-start gap-1 rounded-lg border p-2.5 text-left text-xs transition-all',
                            value === method
                                ? 'border-primary bg-primary/5 font-medium ring-1 ring-primary/30'
                                : 'border-border text-muted-foreground hover:border-primary/40',
                        )}
                    >
                        <Icon className="size-3.5 text-primary" />
                        {label}
                    </button>
                ))}
            </div>
        </div>
    );
}
