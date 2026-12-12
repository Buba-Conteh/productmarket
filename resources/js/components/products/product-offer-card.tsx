import { Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, Package, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { FulfillmentStageBadge } from '@/components/products/fulfillment-stage-badge';
import { ProductTermsList } from '@/components/products/product-terms-list';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { CampaignProductPolicy, ProductFulfillmentSummary } from '@/types';

type Props = {
    campaignId: string;
    policy: CampaignProductPolicy;
    fulfillment: ProductFulfillmentSummary | null;
    /** False for Pitch campaigns until the application is approved. */
    canRequest: boolean;
    /** Creator's ISO-2 profile country for upfront shipping eligibility check. */
    creatorCountry?: string | null;
    /** True on Pitch campaigns so the copy reflects the unified 1-step apply flow. */
    isPitchCampaign?: boolean;
};

/**
 * Creator-side sidebar card: shows the free product, checks country eligibility
 * up front, captures variant preference + terms consent, and tracks fulfillment.
 */
export function ProductOfferCard({
    campaignId,
    policy,
    fulfillment,
    canRequest,
    creatorCountry = null,
    isPitchCampaign = false,
}: Props) {
    const [accepted, setAccepted] = useState(false);
    const [variantPreference, setVariantPreference] = useState('');
    const [note, setNote] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const eligible = policy.eligible_countries ?? [];
    const countryIneligible =
        eligible.length > 0 &&
        Boolean(creatorCountry) &&
        !eligible.includes(String(creatorCountry).toUpperCase());

    function requestProduct() {
        setSubmitting(true);
        setError(null);
        router.post(
            `/discover/${campaignId}/product`,
            {
                accept_terms: accepted ? '1' : '0',
                variant_preference: variantPreference.trim() || null,
                note: note.trim() || null,
            },
            {
                onError: (errors) =>
                    setError(
                        errors.accept_terms ??
                            errors.variant_preference ??
                            errors.note ??
                            null,
                    ),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <Card className="border-violet-200/80 bg-card shadow-xs dark:border-violet-900/80">
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <span className="flex size-7 items-center justify-center rounded-lg bg-violet-500/10 text-violet-600 dark:text-violet-400">
                        <Package className="size-4" />
                    </span>
                    Free product included
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
                <ProductTermsList
                    productName={policy.product_name}
                    productValue={policy.product_value}
                    productUrl={policy.product_url}
                    variantNotes={policy.variant_notes}
                    contentDays={policy.content_delivery_days}
                    eligibleCountries={policy.eligible_countries}
                />

                {fulfillment ? (
                    <div className="space-y-3 border-t pt-3.5">
                        <div className="flex items-center justify-between text-sm">
                            <span className="text-muted-foreground">
                                Fulfillment status
                            </span>
                            <FulfillmentStageBadge
                                fulfillment={{
                                    status: fulfillment.status,
                                    shipment_status:
                                        fulfillment.shipment_status,
                                    problem_reported_at: null,
                                    content_approved_at: null,
                                    entry: null,
                                    late_reason: null,
                                }}
                            />
                        </div>
                        <Button
                            variant="default"
                            className="w-full gap-1.5"
                            asChild
                        >
                            <Link href={`/products/${fulfillment.id}`}>
                                {fulfillment.status === 'approved' &&
                                fulfillment.shipment_status ===
                                    'awaiting_address'
                                    ? 'Add delivery address'
                                    : 'Open product status'}
                                <ArrowRight className="size-4" />
                            </Link>
                        </Button>
                    </div>
                ) : countryIneligible ? (
                    <div className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        <p className="leading-relaxed">
                            This sample only ships to{' '}
                            <span className="font-semibold">
                                {eligible.join(', ')}
                            </span>
                            . Your profile country is{' '}
                            <span className="font-semibold">
                                {creatorCountry}
                            </span>
                            .
                        </p>
                    </div>
                ) : canRequest ? (
                    <div className="space-y-3.5 border-t pt-3.5">
                        <div className="rounded-xl bg-muted/45 px-3 py-2 text-[11px] leading-relaxed text-muted-foreground">
                            <span className="font-medium text-foreground">
                                How it works:
                            </span>{' '}
                            Request sample → Brand approves &amp; ships → Film
                            within {policy.content_delivery_days} days of
                            arrival. Your profile &amp; sample videos are shared
                            automatically.
                        </div>

                        {policy.variant_notes && (
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="product_variant_preference"
                                    className="text-xs"
                                >
                                    Variant preference
                                </Label>
                                <Input
                                    id="product_variant_preference"
                                    value={variantPreference}
                                    onChange={(e) =>
                                        setVariantPreference(e.target.value)
                                    }
                                    placeholder="e.g., Size M, Shade Warm Sand, Vanilla..."
                                    className="h-9 text-xs"
                                />
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label htmlFor="product_note" className="text-xs">
                                Quick pitch to the brand{' '}
                                <span className="font-normal text-muted-foreground">
                                    (optional)
                                </span>
                            </Label>
                            <Textarea
                                id="product_note"
                                value={note}
                                onChange={(e) => setNote(e.target.value)}
                                rows={2}
                                placeholder="Share your video angle or hook idea..."
                                className="text-xs"
                            />
                        </div>

                        <div className="flex items-start gap-2">
                            <Checkbox
                                id="accept_product_terms"
                                checked={accepted}
                                onCheckedChange={(v) => setAccepted(v === true)}
                            />
                            <Label
                                htmlFor="accept_product_terms"
                                className="text-xs leading-snug font-normal"
                            >
                                I accept these terms and will submit content
                                within {policy.content_delivery_days} days of
                                receiving the product.
                            </Label>
                        </div>

                        {error && (
                            <p className="text-xs text-destructive">{error}</p>
                        )}

                        <Button
                            className="w-full gap-1.5"
                            disabled={!accepted || submitting}
                            onClick={requestProduct}
                        >
                            <Sparkles className="size-3.5" />
                            {submitting
                                ? 'Sending request...'
                                : 'Request free product'}
                        </Button>
                    </div>
                ) : (
                    <div className="rounded-xl border bg-muted/35 p-3 text-xs leading-relaxed text-muted-foreground">
                        {isPitchCampaign
                            ? 'Apply above in one step — when the brand approves your Pitch application, a product unit is reserved for you automatically.'
                            : 'Once your application is approved you can request the product here.'}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
