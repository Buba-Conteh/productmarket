import { Lock, Package, Receipt, Repeat, Truck } from 'lucide-react';
import { CountryMultiSelect } from '@/components/products/country-multi-select';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import type { FulfillmentMethod, ProductPolicyFormData } from '@/types';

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

const METHOD_OPTIONS: {
    value: FulfillmentMethod;
    label: string;
    description: string;
    icon: typeof Truck;
}[] = [
    {
        value: 'brand_ships',
        label: 'Brand ships sample',
        description: 'You ship the product directly to approved creators.',
        icon: Truck,
    },
    {
        value: 'creator_purchases',
        label: 'Creator buys & gets reimbursed',
        description:
            'Creators buy online or in-store, upload a receipt, and get reimbursed (0% fee) after content & receipt approval.',
        icon: Receipt,
    },
    {
        value: 'either',
        label: 'Creator chooses either',
        description:
            'Let each creator pick direct shipping or reimbursed purchase.',
        icon: Repeat,
    },
];

function FieldError({ message }: { message?: string }) {
    return message ? (
        <p className="text-xs text-destructive">{message}</p>
    ) : null;
}

/** Brand-side campaign setting: ship a sample or reimburse creator purchases. */
export function ProductFulfillmentSettings({
    value,
    onChange,
    errors,
    locked = false,
}: Props) {
    const error = (key: keyof ProductPolicyFormData) =>
        errors[`product_policy.${key}`];

    const showsPurchase =
        value.fulfillment_method === 'creator_purchases' ||
        value.fulfillment_method === 'either';

    return (
        <div className="space-y-4 rounded-lg border p-4">
            <div className="flex items-start justify-between gap-4">
                <div className="space-y-1">
                    <Label
                        htmlFor="product_policy_enabled"
                        className="flex items-center gap-2"
                    >
                        <Package className="size-4" />
                        Include a physical product
                    </Label>
                    <p className="text-xs text-muted-foreground">
                        Ship free samples to creators or reimburse them when
                        they buy your product online or in-store.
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
                    {/* Fulfillment method selector */}
                    <div className="space-y-2">
                        <Label>How creators get the product</Label>
                        <div className="grid gap-2.5 sm:grid-cols-3">
                            {METHOD_OPTIONS.map((option) => {
                                const Icon = option.icon;
                                const selected =
                                    value.fulfillment_method === option.value;

                                return (
                                    <button
                                        key={option.value}
                                        type="button"
                                        disabled={locked}
                                        onClick={() =>
                                            onChange(
                                                'fulfillment_method',
                                                option.value,
                                            )
                                        }
                                        className={cn(
                                            'flex flex-col items-start gap-1.5 rounded-lg border p-3 text-left transition-all',
                                            selected
                                                ? 'border-primary bg-primary/5 ring-1 ring-primary/30'
                                                : 'border-border hover:border-primary/40',
                                        )}
                                    >
                                        <span className="flex items-center gap-1.5 text-xs font-semibold">
                                            <Icon className="size-3.5 text-primary" />
                                            {option.label}
                                        </span>
                                        <span className="text-[11px] leading-snug text-muted-foreground">
                                            {option.description}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                        <FieldError message={error('fulfillment_method')} />
                    </div>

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

                        {/* Purchase reimbursement terms */}
                        {showsPurchase && (
                            <div className="space-y-4 rounded-lg border border-emerald-500/25 bg-emerald-500/5 p-3.5 sm:col-span-2">
                                <div>
                                    <p className="flex items-center gap-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                                        <Receipt className="size-3.5" />
                                        Purchase reimbursement terms (USD · 0%
                                        platform fee)
                                    </p>
                                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                                        You will fund a separate reimbursement
                                        budget before authorizing creators to
                                        buy. Reimbursements pay out once you
                                        approve both receipt and content.
                                    </p>
                                </div>

                                <div className="grid gap-3.5 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="pp_max_reimburse">
                                            Max reimbursement per creator (USD)
                                        </Label>
                                        <Input
                                            id="pp_max_reimburse"
                                            type="number"
                                            min="1"
                                            step="0.01"
                                            value={
                                                value.max_reimbursement_amount
                                            }
                                            onChange={(e) =>
                                                onChange(
                                                    'max_reimbursement_amount',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="55.00"
                                        />
                                        <p className="text-[11px] text-muted-foreground">
                                            Include room for sales tax (and
                                            shipping if covered).
                                        </p>
                                        <FieldError
                                            message={error(
                                                'max_reimbursement_amount',
                                            )}
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="pp_tax_pct">
                                            Tax allowance % (optional)
                                        </Label>
                                        <Input
                                            id="pp_tax_pct"
                                            type="number"
                                            min="0"
                                            max="50"
                                            step="0.5"
                                            value={value.tax_allowance_pct}
                                            onChange={(e) =>
                                                onChange(
                                                    'tax_allowance_pct',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="10"
                                        />
                                        <FieldError
                                            message={error('tax_allowance_pct')}
                                        />
                                    </div>

                                    <div className="flex items-center justify-between gap-3 rounded-md border bg-background px-3 py-2 sm:col-span-2">
                                        <div className="space-y-0.5">
                                            <Label
                                                htmlFor="pp_covers_delivery"
                                                className="text-xs"
                                            >
                                                Cover delivery / shipping fees
                                            </Label>
                                            <p className="text-[11px] text-muted-foreground">
                                                Include online shipping fees on
                                                the creator&apos;s receipt (up
                                                to the cap).
                                            </p>
                                        </div>
                                        <Switch
                                            id="pp_covers_delivery"
                                            checked={value.covers_delivery_cost}
                                            disabled={locked}
                                            onCheckedChange={(v) =>
                                                onChange(
                                                    'covers_delivery_cost',
                                                    v,
                                                )
                                            }
                                        />
                                    </div>

                                    <div className="space-y-1.5 sm:col-span-2">
                                        <Label htmlFor="pp_channels">
                                            Where to buy / store instructions
                                            (optional)
                                        </Label>
                                        <Textarea
                                            id="pp_channels"
                                            rows={2}
                                            value={value.purchase_channels}
                                            onChange={(e) =>
                                                onChange(
                                                    'purchase_channels',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="e.g. Amazon US, Target in-store, or our official Shopify store (standard 30ml bottle only)"
                                        />
                                        <FieldError
                                            message={error('purchase_channels')}
                                        />
                                    </div>
                                </div>
                            </div>
                        )}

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
                                Max creators / units (optional)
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
                        <Label>
                            {value.fulfillment_method === 'creator_purchases'
                                ? 'Eligible countries'
                                : 'Eligible / shipping countries'}
                        </Label>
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
