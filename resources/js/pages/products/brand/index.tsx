import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Check,
    ExternalLink,
    Package,
    Receipt,
    Tag,
    Truck,
} from 'lucide-react';
import { useState } from 'react';
import { CreatorProofPanel } from '@/components/creators/creator-proof-panel';
import { FulfillmentStageBadge } from '@/components/products/fulfillment-stage-badge';
import { ReimbursementFundCard } from '@/components/products/reimbursement-fund-card';
import { EmptyState } from '@/components/shared/empty-state';
import { FlashAlert } from '@/components/shared/flash-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatUsd } from '@/lib/format';
import { formatShortDate } from '@/lib/product-fulfillment';
import { cn } from '@/lib/utils';
import type {
    CampaignProductPolicy,
    ProductFulfillment,
    ProductFundingSummary,
} from '@/types';

type Props = {
    campaign: { id: string; title: string; status: string };
    policy: CampaignProductPolicy | null;
    fundingSummary?: ProductFundingSummary | null;
    fulfillments: ProductFulfillment[];
};

type FilterKey =
    | 'all'
    | 'to_review'
    | 'receipts'
    | 'to_ship'
    | 'in_transit'
    | 'problems'
    | 'accepted';

function matchesFilter(f: ProductFulfillment, filter: FilterKey): boolean {
    switch (filter) {
        case 'to_review':
            return f.status === 'requested';
        case 'receipts':
            return (
                f.status === 'approved' &&
                f.method === 'creator_purchases' &&
                Boolean(f.claim) &&
                f.claim?.status !== 'approved'
            );
        case 'to_ship':
            return (
                f.status === 'approved' && f.shipment_status === 'ready_to_ship'
            );
        case 'in_transit':
            return f.status === 'approved' && f.shipment_status === 'shipped';
        case 'problems':
            return f.status === 'approved' && f.problem_reported_at !== null;
        case 'accepted':
            return f.status === 'approved' && f.content_approved_at !== null;
        default:
            return true;
    }
}

export default function BrandProductIndex({
    campaign,
    policy,
    fundingSummary = null,
    fulfillments,
}: Props) {
    const [activeFilter, setActiveFilter] = useState<FilterKey>('all');
    const [approvingId, setApprovingId] = useState<string | null>(null);

    const supportsPurchase =
        policy?.fulfillment_method === 'creator_purchases' ||
        policy?.fulfillment_method === 'either';
    const supportsShipping =
        !policy ||
        policy.fulfillment_method === 'brand_ships' ||
        policy.fulfillment_method === 'either';

    const approved = fulfillments.filter((f) => f.status === 'approved');
    const unitCap = policy?.max_units ?? null;
    const allocationPct =
        unitCap && unitCap > 0
            ? Math.min(100, Math.round((approved.length / unitCap) * 100))
            : 0;

    const tabs: { key: FilterKey; label: string; count: number }[] = [
        { key: 'all', label: 'All', count: fulfillments.length },
        {
            key: 'to_review',
            label: 'To approve',
            count: fulfillments.filter((f) => matchesFilter(f, 'to_review'))
                .length,
        },
        ...(supportsPurchase
            ? [
                  {
                      key: 'receipts' as FilterKey,
                      label: 'Receipts to review',
                      count: fulfillments.filter((f) =>
                          matchesFilter(f, 'receipts'),
                      ).length,
                  },
              ]
            : []),
        ...(supportsShipping
            ? [
                  {
                      key: 'to_ship' as FilterKey,
                      label: 'To ship',
                      count: fulfillments.filter((f) =>
                          matchesFilter(f, 'to_ship'),
                      ).length,
                  },
                  {
                      key: 'in_transit' as FilterKey,
                      label: 'In transit',
                      count: fulfillments.filter((f) =>
                          matchesFilter(f, 'in_transit'),
                      ).length,
                  },
              ]
            : []),
        {
            key: 'problems',
            label: 'Problems',
            count: fulfillments.filter((f) => matchesFilter(f, 'problems'))
                .length,
        },
        {
            key: 'accepted',
            label: 'Accepted',
            count: fulfillments.filter((f) => matchesFilter(f, 'accepted'))
                .length,
        },
    ];

    const visible = fulfillments.filter((f) => matchesFilter(f, activeFilter));

    function approve(id: string) {
        setApprovingId(id);
        router.post(
            `/campaigns/${campaign.id}/products/${id}/approve`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setApprovingId(null),
            },
        );
    }

    const pageHeading = supportsPurchase
        ? supportsShipping
            ? 'Products & reimbursements'
            : 'Purchase reimbursements'
        : 'Product requests & shipments';

    return (
        <>
            <Head title={`${pageHeading} — ${campaign.title}`} />

            <div className="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6">
                <FlashAlert />

                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div className="space-y-1">
                        <Button
                            variant="ghost"
                            size="sm"
                            asChild
                            className="mb-1 -ml-2 gap-1.5"
                        >
                            <Link href={`/campaigns/${campaign.id}`}>
                                <ArrowLeft className="size-4" />
                                Back to campaign
                            </Link>
                        </Button>
                        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                            {pageHeading}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {policy
                                ? `${policy.product_name} · ${campaign.title}`
                                : campaign.title}
                        </p>
                    </div>

                    {unitCap !== null && (
                        <div className="w-full rounded-xl border bg-card px-4 py-2.5 sm:w-60">
                            <div className="flex items-center justify-between text-xs">
                                <span className="font-medium text-muted-foreground">
                                    Units allocated
                                </span>
                                <span className="font-semibold tabular-nums">
                                    {approved.length} / {unitCap}
                                </span>
                            </div>
                            <div className="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                <div
                                    className="h-full rounded-full bg-violet-600 transition-all"
                                    style={{ width: `${allocationPct}%` }}
                                />
                            </div>
                        </div>
                    )}
                </div>

                {/* Reimbursement funding pool card */}
                {fundingSummary && (
                    <ReimbursementFundCard
                        campaignId={campaign.id}
                        summary={fundingSummary}
                    />
                )}

                {/* Filter tabs */}
                <div
                    role="tablist"
                    aria-label="Fulfillment stage"
                    className="flex items-center gap-1 overflow-x-auto rounded-xl border bg-muted/50 p-1"
                >
                    {tabs.map((tab) => {
                        const active = activeFilter === tab.key;

                        return (
                            <button
                                key={tab.key}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() => setActiveFilter(tab.key)}
                                className={cn(
                                    'inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition-all',
                                    active
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {tab.label}
                                <span
                                    className={cn(
                                        'rounded-full px-1.5 py-0.5 text-[11px] tabular-nums',
                                        (tab.key === 'problems' ||
                                            tab.key === 'receipts') &&
                                            tab.count > 0
                                            ? 'bg-rose-500/15 text-rose-700 dark:text-rose-400'
                                            : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {tab.count}
                                </span>
                            </button>
                        );
                    })}
                </div>

                {/* Fulfillment cards with creator proof */}
                {visible.length === 0 ? (
                    <EmptyState
                        icon={Package}
                        title={
                            fulfillments.length === 0
                                ? 'No product requests yet'
                                : 'Nothing in this stage'
                        }
                        description={
                            fulfillments.length === 0
                                ? 'Creators who request the product from your campaign page will appear here with their profile and sample videos.'
                                : 'Switch tabs above to view requests in other fulfillment stages.'
                        }
                    />
                ) : (
                    <div className="space-y-4">
                        {visible.map((f) => {
                            const isPendingReview = f.status === 'requested';
                            const isPurchase = f.method === 'creator_purchases';
                            const receiptNeedsReview =
                                isPurchase &&
                                f.status === 'approved' &&
                                f.claim &&
                                f.claim.status !== 'approved';

                            return (
                                <Card
                                    key={f.id}
                                    className="overflow-hidden border-border/80 shadow-xs"
                                >
                                    <CardContent className="space-y-4 p-5">
                                        {/* Top metadata bar */}
                                        <div className="flex flex-wrap items-center justify-between gap-2 border-b pb-3">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <FulfillmentStageBadge
                                                    fulfillment={f}
                                                />
                                                <Badge
                                                    variant="secondary"
                                                    className="gap-1 rounded-full text-xs"
                                                >
                                                    {isPurchase ? (
                                                        <>
                                                            <Receipt className="size-3 text-emerald-600" />
                                                            Reimbursement
                                                        </>
                                                    ) : (
                                                        <>
                                                            <Truck className="size-3 text-violet-600" />
                                                            Brand ships
                                                        </>
                                                    )}
                                                </Badge>
                                                {f.claim && (
                                                    <Badge
                                                        variant="outline"
                                                        className="rounded-full text-xs tabular-nums"
                                                    >
                                                        {f.claim.approved_amount
                                                            ? `Approved ${formatUsd(f.claim.approved_amount)}`
                                                            : `Claimed ${formatUsd(f.claim.claimed_total)}`}
                                                    </Badge>
                                                )}
                                                {f.variant_preference && (
                                                    <Badge
                                                        variant="outline"
                                                        className="gap-1 rounded-full text-xs"
                                                    >
                                                        <Tag className="size-3 text-violet-600" />
                                                        Variant:{' '}
                                                        {f.variant_preference}
                                                    </Badge>
                                                )}
                                                {f.problem_reported_at && (
                                                    <Badge
                                                        variant="destructive"
                                                        className="gap-1 rounded-full text-xs"
                                                    >
                                                        <AlertTriangle className="size-3" />
                                                        Problem reported
                                                    </Badge>
                                                )}
                                            </div>

                                            <div className="flex items-center gap-3 text-xs text-muted-foreground">
                                                {f.content_due_at && (
                                                    <span>
                                                        Content due{' '}
                                                        <span className="font-medium text-foreground">
                                                            {formatShortDate(
                                                                f.content_due_at,
                                                            )}
                                                        </span>
                                                    </span>
                                                )}
                                                <span>
                                                    Requested{' '}
                                                    {formatShortDate(
                                                        f.created_at,
                                                    )}
                                                </span>
                                            </div>
                                        </div>

                                        {/* Rich creator proof (full reel on pending requests, compact on active items) */}
                                        {f.creator && (
                                            <CreatorProofPanel
                                                creator={f.creator}
                                                compact={!isPendingReview}
                                            />
                                        )}

                                        {/* Creator request note */}
                                        {f.request_note && (
                                            <div className="rounded-xl border bg-muted/35 px-4 py-2.5">
                                                <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                                                    Creator note
                                                </p>
                                                <p className="mt-1 text-sm leading-relaxed text-foreground">
                                                    {f.request_note}
                                                </p>
                                            </div>
                                        )}

                                        {/* Tracking summary when shipped */}
                                        {f.tracking_number && (
                                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border bg-muted/25 px-3.5 py-2 text-xs">
                                                <span className="inline-flex items-center gap-1.5 text-muted-foreground">
                                                    <Truck className="size-3.5 text-primary" />
                                                    <span className="font-medium text-foreground">
                                                        {f.carrier}
                                                    </span>{' '}
                                                    · {f.tracking_number}
                                                </span>
                                                {f.tracking_url && (
                                                    <a
                                                        href={f.tracking_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                                    >
                                                        Track package
                                                        <ExternalLink className="size-3" />
                                                    </a>
                                                )}
                                            </div>
                                        )}

                                        {/* Action footer */}
                                        <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3.5">
                                            <span className="text-xs text-muted-foreground">
                                                {f.entry
                                                    ? `Entry submitted (${f.entry.status.replace('_', ' ')})`
                                                    : isPendingReview
                                                      ? isPurchase
                                                          ? `Approve to reserve up to ${formatUsd(f.terms.max_reimbursement_amount ?? 0)} and authorize purchase`
                                                          : 'Approve to unlock creator delivery address'
                                                      : isPurchase
                                                        ? 'Review purchase receipt or accept content'
                                                        : 'Manage shipping, tracking, or content acceptance'}
                                            </span>
                                            <div className="flex items-center gap-2">
                                                {isPendingReview && (
                                                    <Button
                                                        size="sm"
                                                        disabled={
                                                            approvingId === f.id
                                                        }
                                                        onClick={() =>
                                                            approve(f.id)
                                                        }
                                                        className="gap-1.5"
                                                    >
                                                        <Check className="size-3.5" />
                                                        {approvingId === f.id
                                                            ? 'Approving...'
                                                            : isPurchase
                                                              ? 'Authorize purchase'
                                                              : 'Approve & allocate unit'}
                                                    </Button>
                                                )}
                                                <Button
                                                    variant={
                                                        isPendingReview
                                                            ? 'outline'
                                                            : 'default'
                                                    }
                                                    size="sm"
                                                    asChild
                                                    className="gap-1.5"
                                                >
                                                    <Link
                                                        href={`/campaigns/${campaign.id}/products/${f.id}`}
                                                    >
                                                        {receiptNeedsReview
                                                            ? 'Review receipt'
                                                            : f.shipment_status ===
                                                                    'ready_to_ship' &&
                                                                f.status ===
                                                                    'approved'
                                                              ? 'Enter tracking'
                                                              : 'Open details'}
                                                        <ArrowRight className="size-3.5" />
                                                    </Link>
                                                </Button>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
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
