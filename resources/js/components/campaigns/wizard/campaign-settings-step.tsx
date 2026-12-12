import { CheckCircle2 } from 'lucide-react';
import { AdUsageRightsToggle } from '@/components/campaigns/ad-usage-rights-toggle';
import { ProductFulfillmentSettings } from '@/components/products/product-fulfillment-settings';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import type {
    CampaignFormData,
    ContentType,
    Platform,
    ProductPolicyFormData,
} from '@/types';

type Props = {
    form: CampaignFormData;
    errors: Record<string, string>;
    platforms: Platform[];
    contentTypes: ContentType[];
    productFulfillmentEnabled: boolean;
    productPolicy: ProductPolicyFormData;
    onUpdateProductPolicy: <K extends keyof ProductPolicyFormData>(
        key: K,
        value: ProductPolicyFormData[K],
    ) => void;
    onToggleArrayItem: (
        key: 'platform_ids' | 'content_type_ids',
        id: string,
    ) => void;
    onChange: <K extends keyof CampaignFormData>(
        key: K,
        value: CampaignFormData[K],
    ) => void;
};

/** Step 3 of the campaign creation wizard: platforms, content types, rights & shipping. */
export function CampaignSettingsStep({
    form,
    errors,
    platforms,
    contentTypes,
    productFulfillmentEnabled,
    productPolicy,
    onUpdateProductPolicy,
    onToggleArrayItem,
    onChange,
}: Props) {
    return (
        <div className="space-y-6">
            {/* Platforms & Content types */}
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Distribution & content formats
                    </CardTitle>
                    <CardDescription>
                        Choose where creators will publish and what styles you
                        want.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-5">
                    <div className="space-y-2.5">
                        <Label>
                            Platforms{' '}
                            <span className="text-destructive">*</span>
                        </Label>
                        <div className="grid gap-2 sm:grid-cols-3">
                            {platforms.map((p) => {
                                const selected = form.platform_ids.includes(
                                    p.id,
                                );

                                return (
                                    <label
                                        key={p.id}
                                        className={cn(
                                            'flex cursor-pointer items-center justify-between gap-2 rounded-xl border px-3.5 py-2.5 text-sm font-medium transition-all',
                                            selected
                                                ? 'border-primary bg-primary/5 text-foreground'
                                                : 'bg-card text-muted-foreground hover:border-primary/40 hover:text-foreground',
                                        )}
                                    >
                                        <span className="flex items-center gap-2.5">
                                            <Checkbox
                                                checked={selected}
                                                onCheckedChange={() =>
                                                    onToggleArrayItem(
                                                        'platform_ids',
                                                        p.id,
                                                    )
                                                }
                                            />
                                            {p.name}
                                        </span>
                                        {selected && (
                                            <CheckCircle2 className="size-4 text-primary" />
                                        )}
                                    </label>
                                );
                            })}
                        </div>
                        {errors.platform_ids && (
                            <p className="text-xs text-destructive">
                                {errors.platform_ids}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2.5">
                        <Label>
                            Content styles{' '}
                            <span className="text-xs font-normal text-muted-foreground">
                                (optional)
                            </span>
                        </Label>
                        <div className="flex flex-wrap gap-2">
                            {contentTypes.map((ct) => {
                                const selected = form.content_type_ids.includes(
                                    ct.id,
                                );

                                return (
                                    <label
                                        key={ct.id}
                                        className={cn(
                                            'flex cursor-pointer items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-medium transition-colors',
                                            selected
                                                ? 'border-primary bg-primary/10 text-primary'
                                                : 'bg-card text-muted-foreground hover:border-primary/40 hover:text-foreground',
                                        )}
                                    >
                                        <Checkbox
                                            className="size-3.5"
                                            checked={selected}
                                            onCheckedChange={() =>
                                                onToggleArrayItem(
                                                    'content_type_ids',
                                                    ct.id,
                                                )
                                            }
                                        />
                                        {ct.name}
                                    </label>
                                );
                            })}
                        </div>
                    </div>
                </CardContent>
            </Card>

            {/* Rights & Product Fulfillment */}
            <AdUsageRightsToggle
                checked={form.ad_usage_rights}
                onChange={(v) => onChange('ad_usage_rights', v)}
            />

            {productFulfillmentEnabled && (
                <ProductFulfillmentSettings
                    value={productPolicy}
                    onChange={onUpdateProductPolicy}
                    errors={errors}
                />
            )}
        </div>
    );
}
