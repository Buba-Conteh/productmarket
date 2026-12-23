import { Info } from 'lucide-react';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';

type Props = {
    enabled: boolean;
    yourBrand: boolean;
    brandedContent: boolean;
    onEnabledChange: (enabled: boolean) => void;
    onYourBrandChange: (checked: boolean) => void;
    onBrandedContentChange: (checked: boolean) => void;
};

function disclosureLabel(yourBrand: boolean, brandedContent: boolean) {
    if (brandedContent) {
        return "Your video will be labeled as 'Paid partnership'.";
    }

    if (yourBrand) {
        return "Your video will be labeled as 'Promotional content'.";
    }

    return null;
}

export function TikTokCommercialDisclosure({
    enabled,
    yourBrand,
    brandedContent,
    onEnabledChange,
    onYourBrandChange,
    onBrandedContentChange,
}: Props) {
    const label = disclosureLabel(yourBrand, brandedContent);
    const incomplete = enabled && !yourBrand && !brandedContent;

    return (
        <div className="space-y-3.5 rounded-xl border border-border/80 bg-muted/30 p-3.5">
            <div className="flex items-start justify-between gap-4">
                <div className="space-y-1">
                    <Label
                        htmlFor="tiktok-disclose"
                        className="text-sm font-medium"
                    >
                        Disclose video content
                    </Label>
                    <p className="text-xs leading-relaxed text-muted-foreground">
                        Turn on to disclose that this video promotes goods or
                        services in exchange for something of value. Your video
                        could promote yourself, a third party, or both.
                    </p>
                </div>
                <Switch
                    id="tiktok-disclose"
                    checked={enabled}
                    onCheckedChange={onEnabledChange}
                />
            </div>

            {enabled && (
                <div className="space-y-2.5 border-t border-border/70 pt-3">
                    {label && (
                        <div className="flex items-start gap-2 rounded-lg bg-blue-500/10 px-3 py-2 text-xs text-blue-700 ring-1 ring-blue-500/20 ring-inset dark:text-blue-400">
                            <Info className="mt-0.5 size-3.5 shrink-0" />
                            <span>
                                {label} This cannot be changed once your video
                                is posted.
                            </span>
                        </div>
                    )}

                    <label
                        htmlFor="tiktok-your-brand"
                        className={cn(
                            'flex cursor-pointer items-start gap-2.5 rounded-lg border p-2.5 transition-colors',
                            yourBrand
                                ? 'border-primary/40 bg-primary/5'
                                : 'border-border/70 bg-background/60 hover:bg-muted/50',
                        )}
                    >
                        <Checkbox
                            id="tiktok-your-brand"
                            checked={yourBrand}
                            onCheckedChange={(v) =>
                                onYourBrandChange(v === true)
                            }
                            className="mt-0.5"
                        />
                        <div className="space-y-0.5">
                            <span className="block text-sm leading-none font-medium">
                                Your brand
                            </span>
                            <p className="text-xs leading-relaxed text-muted-foreground">
                                You are promoting yourself or your own business.
                                This video will be classified as Brand Organic.
                            </p>
                        </div>
                    </label>

                    <label
                        htmlFor="tiktok-branded-content"
                        className={cn(
                            'flex cursor-pointer items-start gap-2.5 rounded-lg border p-2.5 transition-colors',
                            brandedContent
                                ? 'border-primary/40 bg-primary/5'
                                : 'border-border/70 bg-background/60 hover:bg-muted/50',
                        )}
                    >
                        <Checkbox
                            id="tiktok-branded-content"
                            checked={brandedContent}
                            onCheckedChange={(v) =>
                                onBrandedContentChange(v === true)
                            }
                            className="mt-0.5"
                        />
                        <div className="space-y-0.5">
                            <span className="block text-sm leading-none font-medium">
                                Branded content
                            </span>
                            <p className="text-xs leading-relaxed text-muted-foreground">
                                You are promoting another brand or a third
                                party. This video will be classified as Branded
                                Content.
                            </p>
                        </div>
                    </label>

                    {incomplete && (
                        <p className="text-xs font-medium text-rose-600 dark:text-rose-400">
                            You need to indicate if your content promotes
                            yourself, a third party, or both.
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
