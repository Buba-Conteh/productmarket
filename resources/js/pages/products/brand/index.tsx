import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Package } from 'lucide-react';
import Heading from '@/components/heading';
import { FulfillmentStageBadge } from '@/components/products/fulfillment-stage-badge';
import { FlashAlert } from '@/components/shared/flash-alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatShortDate } from '@/lib/product-fulfillment';
import type { CampaignProductPolicy, ProductFulfillment } from '@/types';

type Props = {
    campaign: { id: string; title: string; status: string };
    policy: CampaignProductPolicy | null;
    fulfillments: ProductFulfillment[];
};

function count(
    list: ProductFulfillment[],
    test: (f: ProductFulfillment) => boolean,
): number {
    return list.filter(test).length;
}

export default function BrandProductIndex({
    campaign,
    policy,
    fulfillments,
}: Props) {
    const approved = fulfillments.filter((f) => f.status === 'approved');
    const stats = [
        {
            label: 'To review',
            value: count(fulfillments, (f) => f.status === 'requested'),
        },
        {
            label: 'To ship',
            value: count(
                approved,
                (f) => f.shipment_status === 'ready_to_ship',
            ),
        },
        {
            label: 'In transit',
            value: count(approved, (f) => f.shipment_status === 'shipped'),
        },
        {
            label: 'Problems',
            value: count(approved, (f) => f.problem_reported_at !== null),
        },
        {
            label: 'Accepted',
            value: count(approved, (f) => f.content_approved_at !== null),
        },
    ];

    function approve(id: string) {
        router.post(
            `/campaigns/${campaign.id}/products/${id}/approve`,
            {},
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={`Product shipments — ${campaign.title}`} />

            <div className="mx-auto max-w-5xl px-4 py-6">
                <FlashAlert />

                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="mb-4 gap-1"
                >
                    <Link href={`/campaigns/${campaign.id}`}>
                        <ArrowLeft className="size-4" />
                        Back to campaign
                    </Link>
                </Button>

                <Heading
                    title="Product shipments"
                    description={
                        policy
                            ? `${policy.product_name} · ${approved.length}${policy.max_units ? ` of ${policy.max_units}` : ''} units allocated`
                            : campaign.title
                    }
                />

                <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-5">
                    {stats.map((stat) => (
                        <Card key={stat.label}>
                            <CardContent className="py-4">
                                <p className="text-2xl font-semibold">
                                    {stat.value}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {stat.label}
                                </p>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {fulfillments.length === 0 ? (
                    <Card className="border-dashed">
                        <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                            <Package className="size-10 text-muted-foreground" />
                            <p className="text-sm text-muted-foreground">
                                No product requests yet. Creators request the
                                product from your campaign page.
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    <Card>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Creator</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Requested</TableHead>
                                    <TableHead>Content due</TableHead>
                                    <TableHead className="text-right">
                                        Action
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {fulfillments.map((f) => (
                                    <TableRow key={f.id}>
                                        <TableCell className="font-medium">
                                            {f.creator?.display_name ??
                                                'Creator'}
                                        </TableCell>
                                        <TableCell>
                                            <FulfillmentStageBadge
                                                fulfillment={f}
                                            />
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatShortDate(f.created_at)}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatShortDate(f.content_due_at)}
                                        </TableCell>
                                        <TableCell className="space-x-2 text-right">
                                            {f.status === 'requested' && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        approve(f.id)
                                                    }
                                                    className="gap-1"
                                                >
                                                    <Check className="size-3.5" />
                                                    Approve
                                                </Button>
                                            )}
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link
                                                    href={`/campaigns/${campaign.id}/products/${f.id}`}
                                                >
                                                    Manage
                                                </Link>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Card>
                )}
            </div>
        </>
    );
}

BrandProductIndex.layout = {
    breadcrumbs: [
        { title: 'Campaigns', href: '/campaigns' },
        { title: 'Product shipments', href: '#' },
    ],
};
