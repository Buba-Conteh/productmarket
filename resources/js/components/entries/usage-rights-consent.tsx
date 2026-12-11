import { Checkbox } from '@/components/ui/checkbox';
import { AD_USAGE_RIGHTS_CONSENT } from '@/lib/ad-usage-rights';

type Props = {
    checked: boolean;
    onChange: (checked: boolean) => void;
    error?: string;
    /** Consent already recorded on the server — it can't be withdrawn here. */
    locked?: boolean;
};

/** Creator consent to hand video ownership to the brand once the entry is paid. */
export function UsageRightsConsent({
    checked,
    onChange,
    error,
    locked,
}: Props) {
    return (
        <div className="space-y-1">
            <label className="flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950/40">
                <Checkbox
                    className="mt-0.5"
                    checked={checked}
                    disabled={locked}
                    onCheckedChange={(value) => onChange(value === true)}
                />
                <span className="text-sm">
                    <span className="block font-medium">Ad usage rights</span>
                    <span className="text-muted-foreground">
                        {AD_USAGE_RIGHTS_CONSENT}
                    </span>
                </span>
            </label>
            {error && <p className="text-xs text-destructive">{error}</p>}
        </div>
    );
}
