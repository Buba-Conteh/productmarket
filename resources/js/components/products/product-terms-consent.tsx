import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type Props = {
    id: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    contentDays: number;
    isPurchase?: boolean;
};

/**
 * Checkbox a creator ticks to accept the product terms. Used when requesting a
 * product and when applying to a Pitch campaign that includes one.
 */
export function ProductTermsConsent({
    id,
    checked,
    onChange,
    contentDays,
    isPurchase = false,
}: Props) {
    return (
        <div className="flex items-start gap-2">
            <Checkbox
                id={id}
                checked={checked}
                onCheckedChange={(v) => onChange(v === true)}
            />
            <Label htmlFor={id} className="text-xs leading-snug font-normal">
                {isPurchase
                    ? `I will wait for brand purchase authorization before buying and submit content within ${contentDays} days of receiving the product.`
                    : `I accept the product terms and will submit content within ${contentDays} days of receiving the product.`}
            </Label>
        </div>
    );
}
