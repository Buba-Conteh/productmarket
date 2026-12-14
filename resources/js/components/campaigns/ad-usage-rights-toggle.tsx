import { Megaphone } from 'lucide-react';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { AD_USAGE_RIGHTS_SUMMARY } from '@/lib/ad-usage-rights';

type Props = {
    checked: boolean;
    onChange: (checked: boolean) => void;
};

/** Brand-side campaign setting: ask creators for full ownership of their video. */
export function AdUsageRightsToggle({ checked, onChange }: Props) {
    return (
        <div className="flex items-start justify-between gap-4 rounded-lg border p-4">
            <div className="space-y-1">
                <Label
                    htmlFor="ad_usage_rights"
                    className="flex items-center gap-2"
                >
                    <Megaphone className="size-4" />
                    Own the videos (ad usage rights)
                </Label>
                <p className="text-xs text-muted-foreground">
                    {AD_USAGE_RIGHTS_SUMMARY} Creators must accept this before
                    entering.
                </p>
            </div>
            <Switch
                id="ad_usage_rights"
                checked={checked}
                onCheckedChange={onChange}
            />
        </div>
    );
}
