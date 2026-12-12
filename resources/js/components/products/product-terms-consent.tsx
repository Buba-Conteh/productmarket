import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type Props = {
    id: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    contentDays: number;
};

/**
 * Checkbox a creator ticks to accept the free-product terms. Used when
 * requesting a product and when applying to a Pitch campaign that ships one.
 */
export function ProductTermsConsent({
    id,
    checked,
    onChange,
    contentDays,
}: Props) {
    return (
        <div className="flex items-start gap-2">
            <Checkbox
                id={id}
                checked={checked}
                onCheckedChange={(v) => onChange(v === true)}
            />
            <Label htmlFor={id} className="text-xs leading-snug font-normal">
                I accept the product terms and will submit content within{' '}
                {contentDays} days of receiving the product.
            </Label>
        </div>
    );
}
