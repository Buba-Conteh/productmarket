import { Link, router } from '@inertiajs/react';
import { Package } from 'lucide-react';
import { useState } from 'react';
import { FulfillmentStageBadge } from '@/components/products/fulfillment-stage-badge';
import { ProductTermsList } from '@/components/products/product-terms-list';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { CampaignProductPolicy, ProductFulfillmentSummary } from '@/types';

type Props = {
    campaignId: string;
    policy: CampaignProductPolicy;
    fulfillment: ProductFulfillmentSummary | null;
    /** False for Pitch campaigns until the application is approved. */
    canRequest: boolean;
};

/**
 * Creator-side sidebar card: shows the free product and its terms, takes the
 * request (with explicit terms acceptance), then links to the status page.
 */
export function ProductOfferCard({
    campaignId,
    policy,
    fulfillment,
    canRequest,
}: Props) {
    const [accepted, setAccepted] = useState(false);
    const [note, setNote] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function requestProduct() {
        setSubmitting(true);
        router.post(
            `/discover/${campaignId}/product`,
            { accept_terms: accepted ? '1' : '0', note },
            {
                onError: (errors) =>
                    setError(errors.accept_terms ?? errors.note ?? null),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <Card className="border-violet-200 dark:border-violet-900">
            <CardHeader className="pb-3">
                <CardTitle className="flex items-center gap-2 text-base">
                    <Package className="size-4 text-violet-600" />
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
                    <div className="space-y-3 border-t pt-3">
                        <div className="flex items-center justify-between text-sm">
                            <span className="text-muted-foreground">
                                Your request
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
                        <Button variant="outline" className="w-full" asChild>
                            <Link href={`/products/${fulfillment.id}`}>
                                Open product status
                            </Link>
                        </Button>
                    </div>
                ) : canRequest ? (
                    <div className="space-y-3 border-t pt-3">
                        <p className="text-xs text-muted-foreground">
                            Request the product first. Once the brand approves
                            you and it arrives, you can submit your entry.
                        </p>
                        <Textarea
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                            rows={3}
                            placeholder="Anything the brand should know? (optional)"
                        />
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
                            className="w-full"
                            disabled={!accepted || submitting}
                            onClick={requestProduct}
                        >
                            {submitting ? 'Requesting…' : 'Request product'}
                        </Button>
                    </div>
                ) : (
                    <p className="border-t pt-3 text-xs text-muted-foreground">
                        Once your application is approved you can request the
                        product here.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}
