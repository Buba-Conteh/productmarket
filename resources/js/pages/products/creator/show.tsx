import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileText, Package, Tag } from 'lucide-react';
import { CreatorFulfillmentActions } from '@/components/products/creator-fulfillment-actions';
import { FulfillmentProgress } from '@/components/products/fulfillment-progress';
import { FulfillmentStageBadge } from '@/components/products/fulfillment-stage-badge';
import { FulfillmentTimeline } from '@/components/products/fulfillment-timeline';
import { ProductTermsList } from '@/components/products/product-terms-list';
import { FlashAlert } from '@/components/shared/flash-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { ProductFulfillment, ProductProblemType } from '@/types';

type Props = {
    fulfillment: ProductFulfillment;
    campaign: {
        id: string;
        title: string;
        type: string;
        status: string;
        brand_name: string | null;
    };
    eligibleCountries: string[];
    problemTypes: ProductProblemType[];
};

export default function CreatorProductShow({
    fulfillment,
    campaign,
    eligibleCountries,
    problemTypes,
}: Props) {
    const backHref =
        campaign.status === 'active' ? `/discover/${campaign.id}` : '/entries';

    return (
        <>
            <Head title={`Product — ${fulfillment.terms.product_name}`} />

            <div className="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6">
                <FlashAlert />

                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="-ml-2 gap-1.5"
                >
                    <Link href={backHref}>
                        <ArrowLeft className="size-4" />
                        {campaign.status === 'active'
                            ? 'Back to campaign'
                            : 'Back to my entries'}
                    </Link>
                </Button>

                {/* Header card with stage & progress */}
                <Card className="overflow-hidden border-border/80 shadow-xs">
                    <CardContent className="space-y-5 p-5 sm:p-6">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="flex items-start gap-3">
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-violet-500/10 text-violet-600 dark:text-violet-400">
                                    <Package className="size-5" />
                                </span>
                                <div className="space-y-0.5">
                                    <h1 className="text-xl font-semibold tracking-tight sm:text-2xl">
                                        {fulfillment.terms.product_name}
                                    </h1>
                                    <p className="text-sm text-muted-foreground">
                                        {campaign.title}
                                        {campaign.brand_name
                                            ? ` · ${campaign.brand_name}`
                                            : ''}
                                    </p>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                {fulfillment.variant_preference && (
                                    <Badge
                                        variant="outline"
                                        className="gap-1 rounded-full"
                                    >
                                        <Tag className="size-3 text-violet-600" />
                                        Variant:{' '}
                                        {fulfillment.variant_preference}
                                    </Badge>
                                )}
                                <FulfillmentStageBadge
                                    fulfillment={fulfillment}
                                />
                            </div>
                        </div>

                        <div className="border-t pt-4">
                            <FulfillmentProgress fulfillment={fulfillment} />
                        </div>
                    </CardContent>
                </Card>

                <div className="grid gap-6 lg:grid-cols-12">
                    <div className="space-y-6 lg:col-span-8">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">
                                    Next step
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <CreatorFulfillmentActions
                                    fulfillment={fulfillment}
                                    campaignId={campaign.id}
                                    eligibleCountries={eligibleCountries}
                                    problemTypes={problemTypes}
                                />
                            </CardContent>
                        </Card>

                        {fulfillment.events &&
                            fulfillment.events.length > 0 && (
                                <FulfillmentTimeline
                                    events={fulfillment.events}
                                />
                            )}
                    </div>

                    <aside className="lg:col-span-4">
                        <Card className="h-fit lg:sticky lg:top-6">
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <FileText className="size-4 text-primary" />
                                    Terms you accepted
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ProductTermsList
                                    productName={fulfillment.terms.product_name}
                                    productValue={
                                        fulfillment.terms.product_value
                                    }
                                    productUrl={fulfillment.terms.product_url}
                                    variantNotes={
                                        fulfillment.terms.variant_notes
                                    }
                                    contentDays={
                                        fulfillment.terms
                                            .content_days_after_receipt
                                    }
                                    method={fulfillment.method}
                                    maxReimbursementAmount={
                                        fulfillment.terms
                                            .max_reimbursement_amount
                                    }
                                    taxAllowancePct={
                                        fulfillment.terms.tax_allowance_pct
                                    }
                                    coversDeliveryCost={
                                        fulfillment.terms.covers_delivery_cost
                                    }
                                    purchaseChannels={
                                        fulfillment.terms.purchase_channels
                                    }
                                />
                            </CardContent>
                        </Card>
                    </aside>
                </div>
            </div>
        </>
    );
}

CreatorProductShow.layout = {
    breadcrumbs: [
        { title: 'My entries', href: '/entries' },
        { title: 'Product', href: '#' },
    ],
};
