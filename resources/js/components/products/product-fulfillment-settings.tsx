import { Lock, Package } from 'lucide-react';
import { CountryMultiSelect } from '@/components/products/country-multi-select';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type { ProductPolicyFormData } from '@/types';

type Props = {
    value: ProductPolicyFormData;
    onChange: <K extends keyof ProductPolicyFormData>(
        key: K,
        value: ProductPolicyFormData[K],
    ) => void;
    errors: Record<string, string>;
    /** Product terms lock once the campaign is published. */
    locked?: boolean;
};

function FieldError({ message }: { message?: string }) {
    return message ? (
        <p className="text-xs text-destructive">{message}</p>
    ) : null;
}

/** Brand-side campaign setting: ship a free product to hired creators. */
export function ProductFulfillmentSettings({
    value,
    onChange,
    errors,
    locked = false,
}: Props) {
    const error = (key: keyof ProductPolicyFormData) =>
        errors[`product_policy.${key}`];

    return (
        <div className="space-y-4 rounded-lg border p-4">
            <div className="flex items-start justify-between gap-4">
                <div className="space-y-1">
                    <Label
                        htmlFor="product_policy_enabled"
                        className="flex items-center gap-2"
                    >
                        <Package className="size-4" />
                        Send creators a free product
                    </Label>
                    <p className="text-xs text-muted-foreground">
                        Creators request the product, you approve and ship it,
                        and they make content once it arrives.
                    </p>
                </div>
                <Switch
                    id="product_policy_enabled"
                    checked={value.enabled}
                    disabled={locked}
                    onCheckedChange={(v) => onChange('enabled', v)}
                />
            </div>

            {locked && (
                <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <Lock className="size-3" />
                    Product terms are locked after publishing so creators who
                    already accepted them are protected.
                </p>
            )}

            {value.enabled && (
                <fieldset disabled={locked} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2 sm:col-span-2">
                            <Label htmlFor="pp_name">Product name</Label>
                            <Input
                                id="pp_name"
                                value={value.product_name}
                                onChange={(e) =>
                                    onChange('product_name', e.target.value)
                                }
                                placeholder="e.g. Glow Serum 30ml"
                            />
                            <FieldError message={error('product_name')} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="pp_value">
                                Retail value (USD, optional)
                            </Label>
                            <Input
                                id="pp_value"
                                type="number"
                                min="0"
                                step="0.01"
                                value={value.product_value}
                                onChange={(e) =>
                                    onChange('product_value', e.target.value)
                                }
                                placeholder="45.00"
                            />
                            <FieldError message={error('product_value')} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="pp_url">
                                Product link (optional)
                            </Label>
                            <Input
                                id="pp_url"
                                type="url"
                                value={value.product_url}
                                onChange={(e) =>
                                    onChange('product_url', e.target.value)
                                }
                                placeholder="https://"
                            />
                            <FieldError message={error('product_url')} />
                        </div>

                        <div className="space-y-2 sm:col-span-2">
                            <Label htmlFor="pp_description">
                                Description (optional)
                            </Label>
                            <Textarea
                                id="pp_description"
                                rows={3}
                                value={value.product_description}
                                onChange={(e) =>
                                    onChange(
                                        'product_description',
                                        e.target.value,
                                    )
                                }
                            />
                            <FieldError
                                message={error('product_description')}
                            />
                        </div>

                        <div className="space-y-2 sm:col-span-2">
                            <Label htmlFor="pp_variant">
                                Variant / quantity (optional)
                            </Label>
                            <Input
                                id="pp_variant"
                                value={value.variant_notes}
                                onChange={(e) =>
                                    onChange('variant_notes', e.target.value)
                                }
                                placeholder="e.g. 1 × full-size, shade Medium"
                            />
                            <FieldError message={error('variant_notes')} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="pp_units">
                                Units available (optional)
                            </Label>
                            <Input
                                id="pp_units"
                                type="number"
                                min="1"
                                value={value.max_units}
                                onChange={(e) =>
                                    onChange('max_units', e.target.value)
                                }
                                placeholder="Unlimited"
                            />
                            <FieldError message={error('max_units')} />
                        </div>
                    </div>

                    <p className="text-xs text-muted-foreground">
                        Shipping and posting deadlines are set by the platform
                        and apply to every campaign.
                    </p>

                    <div className="space-y-2">
                        <Label>Ships to</Label>
                        <CountryMultiSelect
                            value={value.eligible_countries}
                            disabled={locked}
                            onChange={(codes) =>
                                onChange('eligible_countries', codes)
                            }
                        />
                        <FieldError message={error('eligible_countries')} />
                    </div>
                </fieldset>
            )}
        </div>
    );
}
