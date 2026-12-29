import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    DollarSign,
    Package,
    Tag,
    UserCheck,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { CampaignConfirmDialog } from '@/components/campaigns/campaign-confirm-dialog';
import { CreatorProofPanel } from '@/components/creators/creator-proof-panel';
import { EmptyState } from '@/components/shared/empty-state';
import { FlashAlert } from '@/components/shared/flash-alert';
import { PaginationNav } from '@/components/shared/pagination-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatDateShort, formatUsdCompact } from '@/lib/campaign-format';
import { REVIEW_STATUS_STYLES } from '@/lib/entry-status';
import { cn } from '@/lib/utils';
import type { Campaign, CampaignApplication, PaginatedData } from '@/types';

type Props = {
    campaign: Campaign;
    applications: PaginatedData<CampaignApplication>;
    filters?: { status: string };
    counts?: Record<string, number>;
};

const STATUS_TABS = [
    { key: 'all', label: 'All' },
    { key: 'pending', label: 'Pending review' },
    { key: 'approved', label: 'Approved' },
    { key: 'rejected', label: 'Rejected' },
] as const;

export default function CampaignApplications({
    campaign,
    applications,
    filters = { status: 'all' },
    counts = {},
}: Props) {
    const [rejectTarget, setRejectTarget] = useState<string | null>(null);
    const [workingId, setWorkingId] = useState<string | null>(null);

    const hasShipping = Boolean(campaign.product_policy);

    function filterByStatus(status: string) {
        router.get(
            `/campaigns/${campaign.id}/applications`,
            status === 'all' ? {} : { status },
            { preserveState: true },
        );
    }

    function approve(applicationId: string) {
        setWorkingId(applicationId);
        router.post(
            `/campaigns/${campaign.id}/applications/${applicationId}/approve`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setWorkingId(null),
            },
        );
    }

    function confirmReject() {
        if (!rejectTarget) {
            return;
        }

        setWorkingId(rejectTarget);
        router.post(
            `/campaigns/${campaign.id}/applications/${rejectTarget}/reject`,
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setWorkingId(null);
                    setRejectTarget(null);
                },
            },
        );
    }

    const kpis = [
        {
            label: 'Total applicants',
            value: counts.all ?? applications.total,
        },
        {
            label: 'Pending review',
            value: counts.pending ?? 0,
            accent: 'text-amber-600 dark:text-amber-400',
        },
        {
            label: 'Approved',
            value: counts.approved ?? 0,
            accent: 'text-emerald-600 dark:text-emerald-400',
        },
        {
            label: 'Rejected',
            value: counts.rejected ?? 0,
        },
    ];

    return (
        <>
            <Head title={`Applications — ${campaign.title}`} />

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
                            Creator applications
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Review portfolios, proposed rates, and creative
                            angles for{' '}
                            <span className="font-medium text-foreground">
                                {campaign.title}
                            </span>
                            .
                        </p>
                    </div>

                    {hasShipping && (
                        <Button
                            variant="outline"
                            size="sm"
                            asChild
                            className="gap-1.5 self-start sm:self-auto"
                        >
                            <Link href={`/campaigns/${campaign.id}/products`}>
                                <Package className="size-4" />
                                View product shipments
                            </Link>
                        </Button>
                    )}
                </div>

                {/* KPI strip */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {kpis.map((stat) => (
                        <div
                            key={stat.label}
                            className="rounded-2xl border bg-card px-4 py-3.5 shadow-2xs"
                        >
                            <p className="text-xs font-medium text-muted-foreground">
                                {stat.label}
                            </p>
                            <p
                                className={cn(
                                    'mt-1 text-2xl font-semibold tabular-nums',
                                    stat.accent,
                                )}
                            >
                                {stat.value}
                            </p>
                        </div>
                    ))}
                </div>

                {/* Unified approval callout for shipping campaigns */}
                {hasShipping && (
                    <div className="flex items-start gap-2.5 rounded-xl border border-violet-200 bg-violet-50/70 px-4 py-3 text-xs text-violet-900 dark:border-violet-900 dark:bg-violet-950/30 dark:text-violet-200">
                        <Package className="mt-0.5 size-4 shrink-0 text-violet-600 dark:text-violet-400" />
                        <p className="leading-relaxed">
                            <span className="font-semibold">
                                1-step shipping approval:
                            </span>{' '}
                            Approving a creator here automatically reserves 1
                            unit of{' '}
                            <span className="font-medium">
                                {campaign.product_policy?.product_name}
                            </span>{' '}
                            and prompts them to confirm their delivery address.
                        </p>
                    </div>
                )}

                {/* Status filter tabs */}
                <div
                    role="tablist"
                    aria-label="Application status"
                    className="inline-flex max-w-full items-center gap-1 overflow-x-auto rounded-xl border bg-muted/50 p-1"
                >
                    {STATUS_TABS.map((tab) => {
                        const active = filters.status === tab.key;

                        return (
                            <button
                                key={tab.key}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() => filterByStatus(tab.key)}
                                className={cn(
                                    'inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition-all',
                                    active
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {tab.label}
                                {counts[tab.key] !== undefined && (
                                    <span className="rounded-full bg-muted px-1.5 py-0.5 text-[11px] tabular-nums">
                                        {counts[tab.key]}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {/* Applicant cards */}
                {applications.data.length === 0 ? (
                    <EmptyState
                        icon={UserCheck}
                        title="No applications in this view"
                        description={
                            filters.status !== 'all'
                                ? 'Switch tabs to see applications in other statuses.'
                                : 'Once creators apply to your Pitch campaign, their profiles, reels, and rates will show up here.'
                        }
                    />
                ) : (
                    <div className="space-y-4">
                        {applications.data.map((app) => (
                            <Card
                                key={app.id}
                                className="overflow-hidden border-border/80 shadow-xs"
                            >
                                <CardContent className="space-y-4 p-5">
                                    {/* Top bar: status + submitted date + structured chips */}
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-b pb-3">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span
                                                className={cn(
                                                    'rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ring-1 ring-inset',
                                                    REVIEW_STATUS_STYLES[
                                                        app.status
                                                    ] ?? '',
                                                )}
                                            >
                                                {app.status}
                                            </span>
                                            {app.proposed_rate && (
                                                <Badge
                                                    variant="secondary"
                                                    className="gap-1 rounded-full bg-emerald-500/10 text-xs font-semibold text-emerald-700 dark:text-emerald-400"
                                                >
                                                    <DollarSign className="size-3" />
                                                    Proposed:{' '}
                                                    {formatUsdCompact(
                                                        app.proposed_rate,
                                                    )}
                                                </Badge>
                                            )}
                                            {app.variant_preference && (
                                                <Badge
                                                    variant="outline"
                                                    className="gap-1 rounded-full text-xs"
                                                >
                                                    <Tag className="size-3 text-violet-600" />
                                                    Variant:{' '}
                                                    {app.variant_preference}
                                                </Badge>
                                            )}
                                            {app.product_method && (
                                                <Badge
                                                    variant="outline"
                                                    className="gap-1 rounded-full text-xs"
                                                >
                                                    {app.product_method ===
                                                    'creator_purchases'
                                                        ? 'Will buy & get reimbursed'
                                                        : 'Brand ships product'}
                                                </Badge>
                                            )}
                                        </div>
                                        <span className="text-xs text-muted-foreground">
                                            Applied{' '}
                                            {formatDateShort(app.created_at)}
                                        </span>
                                    </div>

                                    {/* Rich creator proof + playable video reel */}
                                    {app.creator && (
                                        <CreatorProofPanel
                                            creator={app.creator}
                                        />
                                    )}

                                    {/* Creator pitch quote */}
                                    {app.pitch && (
                                        <div className="rounded-xl border bg-muted/35 px-4 py-3">
                                            <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                                                Creator pitch
                                            </p>
                                            <p className="mt-1 text-sm leading-relaxed text-foreground">
                                                {app.pitch}
                                            </p>
                                        </div>
                                    )}

                                    {/* Action footer */}
                                    {app.status === 'pending' && (
                                        <div className="flex flex-wrap items-center justify-end gap-2 border-t pt-3.5">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={workingId === app.id}
                                                onClick={() =>
                                                    setRejectTarget(app.id)
                                                }
                                                className="gap-1.5 text-muted-foreground hover:text-destructive"
                                            >
                                                <X className="size-4" />
                                                Decline
                                            </Button>
                                            <Button
                                                size="sm"
                                                disabled={workingId === app.id}
                                                onClick={() => approve(app.id)}
                                                className="gap-1.5"
                                            >
                                                <Check className="size-4" />
                                                {workingId === app.id
                                                    ? 'Approving...'
                                                    : hasShipping
                                                      ? 'Approve & reserve product'
                                                      : 'Approve creator'}
                                            </Button>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                <PaginationNav meta={applications} />
            </div>

            <CampaignConfirmDialog
                open={rejectTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRejectTarget(null);
                    }
                }}
                title="Decline this application?"
                description="The creator will be notified that they weren't selected for this campaign."
                confirmLabel="Decline application"
                variant="destructive"
                loading={workingId !== null}
                onConfirm={confirmReject}
            />
        </>
    );
}

CampaignApplications.layout = {
    breadcrumbs: [
        { title: 'Campaigns', href: '/campaigns' },
        { title: 'Applications', href: '#' },
    ],
};
