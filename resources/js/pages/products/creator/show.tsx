import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileText } from 'lucide-react';
import Heading from '@/components/heading';
import { CreatorFulfillmentActions } from '@/components/products/creator-fulfillment-actions';
import { FulfillmentProgress } from '@/components/products/fulfillment-progress';
import { FulfillmentStageBadge } from '@/components/products/fulfillment-stage-badge';
import { FulfillmentTimeline } from '@/components/products/fulfillment-timeline';
import { ProductTermsList } from '@/components/products/product-terms-list';
import { FlashAlert } from '@/components/shared/flash-alert';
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

            <div className="mx-auto max-w-4xl px-4 py-6">
                <FlashAlert />

                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="mb-4 gap-1"
                >
                    <Link href={backHref}>
                        <ArrowLeft className="size-4" />
                        {campaign.status === 'active'
                            ? 'Back to campaign'
                            : 'Back to my entries'}
                    </Link>
                </Button>

                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        title={fulfillment.terms.product_name}
                        description={`${campaign.title}${campaign.brand_name ? ` · ${campaign.brand_name}` : ''}`}
                    />
                    <FulfillmentStageBadge fulfillment={fulfillment} />
                </div>

                <Card className="mb-6">
                    <CardContent className="pt-6">
                        <FulfillmentProgress fulfillment={fulfillment} />
                    </CardContent>
                </Card>

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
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

                    <Card className="h-fit">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <FileText className="size-4" />
                                Terms you accepted
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ProductTermsList
                                productName={fulfillment.terms.product_name}
                                productValue={fulfillment.terms.product_value}
                                productUrl={fulfillment.terms.product_url}
                                variantNotes={fulfillment.terms.variant_notes}
                                contentDays={
                                    fulfillment.terms.content_days_after_receipt
                                }
                            />
                        </CardContent>
                    </Card>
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
