import { Megaphone } from 'lucide-react';
import { AD_USAGE_RIGHTS_SUMMARY } from '@/lib/ad-usage-rights';

/** Creator-side notice that this campaign transfers video ownership to the brand. */
export function AdUsageRightsNotice() {
    return (
        <div className="flex gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
            <Megaphone className="mt-0.5 size-4 shrink-0" />
            <div>
                <p className="font-medium">Brand owns the video</p>
                <p className="mt-0.5 text-xs">{AD_USAGE_RIGHTS_SUMMARY}</p>
            </div>
        </div>
    );
}
