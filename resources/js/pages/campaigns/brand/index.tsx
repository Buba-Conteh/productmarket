import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowUpRight,
    Calendar,
    CheckCircle2,
    FileEdit,
    Megaphone,
    Plus,
    Search,
    TrendingUp,
    Trophy,
    Users,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { CampaignThumbnail } from '@/components/campaigns/campaign-thumbnail';
import { FreeProductBadge } from '@/components/campaigns/free-product-badge';
import { EmptyState } from '@/components/shared/empty-state';
import { PaginationNav } from '@/components/shared/pagination-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    campaignBudgetSummary,
    formatDeadlineMeta,
    formatUsdCompact,
} from '@/lib/campaign-format';
import { campaignStatusStyle, campaignTypeLabel } from '@/lib/campaign-type';
import { cn } from '@/lib/utils';
import type { Campaign, PaginatedData } from '@/types';

type Props = {
    campaigns: PaginatedData<Campaign>;
    filters: { status: string; search?: string | null };
    counts: Record<string, number>;
};

const STATUS_TABS: { key: string; label: string }[] = [
    { key: 'all', label: 'All' },
    { key: 'active', label: 'Active' },
    { key: 'draft', label: 'Drafts' },
    { key: 'closed', label: 'Closed' },
    { key: 'completed', label: 'Completed' },
    { key: 'cancelled', label: 'Cancelled' },
];

const TYPE_ICONS: Record<string, React.ElementType> = {
    contest: Trophy,
    ripple: TrendingUp,
    pitch: Megaphone,
};

export default function BrandCampaignIndex({
    campaigns,
    filters,
    counts,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    function applyParams(next: { status?: string; search?: string }) {
        const params: Record<string, string> = {};
        const status = next.status ?? filters.status;
        const query =
            next.search !== undefined ? next.search : (filters.search ?? '');

        if (status && status !== 'all') {
            params.status = status;
        }

        if (query.trim()) {
            params.search = query.trim();
        }

        router.get('/campaigns', params, { preserveState: true });
    }

    function handleSearch(e: React.SyntheticEvent) {
        e.preventDefault();
        applyParams({ search });
    }

    const summaryStats = [
        {
            label: 'Total campaigns',
            value: counts.all ?? 0,
            hint: 'All time',
        },
        {
            label: 'Live now',
            value: counts.active ?? 0,
            hint: 'Accepting entries',
            accent: 'text-emerald-600 dark:text-emerald-400',
        },
        {
            label: 'Drafts',
            value: counts.draft ?? 0,
            hint: 'Ready to finish',
        },
        {
            label: 'Completed',
            value: (counts.completed ?? 0) + (counts.closed ?? 0),
            hint: 'Closed & settled',
        },
    ];

    return (
        <>
            <Head title="Campaigns" />

            <div className="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                            Campaigns
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Launch creator briefs, monitor escrow, and review
                            incoming videos.
                        </p>
                    </div>
                    <Button
                        asChild
                        size="default"
                        className="gap-2 self-start sm:self-auto"
                    >
                        <Link href="/campaigns/create">
                            <Plus className="size-4" />
                            New campaign
                        </Link>
                    </Button>
                </div>

                {/* KPI summary strip */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {summaryStats.map((stat) => (
                        <div
                            key={stat.label}
                            className="rounded-2xl border bg-card px-4 py-3.5 shadow-2xs"
                        >
                            <p className="text-xs font-medium text-muted-foreground">
                                {stat.label}
                            </p>
                            <p
                                className={cn(
                                    'mt-1 text-2xl font-semibold tracking-tight tabular-nums',
                                    stat.accent,
                                )}
                            >
                                {stat.value}
                            </p>
                            <p className="mt-0.5 text-[11px] text-muted-foreground">
                                {stat.hint}
                            </p>
                        </div>
                    ))}
                </div>

                {/* Filter & search toolbar */}
                <div className="flex flex-col gap-3 rounded-2xl border bg-card p-3 shadow-xs lg:flex-row lg:items-center lg:justify-between">
                    <div
                        role="tablist"
                        aria-label="Campaign status"
                        className="flex items-center gap-1 overflow-x-auto rounded-xl bg-muted/60 p-1"
                    >
                        {STATUS_TABS.map((tab) => {
                            const active = filters.status === tab.key;

                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() =>
                                        applyParams({ status: tab.key })
                                    }
                                    className={cn(
                                        'inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition-all',
                                        active
                                            ? 'bg-background text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {tab.label}
                                    {counts[tab.key] !== undefined && (
                                        <span
                                            className={cn(
                                                'rounded-full px-1.5 py-0.5 text-[11px] tabular-nums',
                                                active
                                                    ? 'bg-muted text-foreground'
                                                    : 'text-muted-foreground/80',
                                            )}
                                        >
                                            {counts[tab.key]}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>

                    <form
                        onSubmit={handleSearch}
                        className="flex items-center gap-2 lg:w-80"
                    >
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search your campaigns..."
                                className="h-9 pr-8 pl-9 text-sm"
                            />
                            {search && (
                                <button
                                    type="button"
                                    aria-label="Clear search"
                                    onClick={() => {
                                        setSearch('');
                                        applyParams({ search: '' });
                                    }}
                                    className="absolute top-1/2 right-2.5 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                >
                                    <X className="size-3.5" />
                                </button>
                            )}
                        </div>
                        <Button type="submit" size="sm" variant="secondary">
                            Search
                        </Button>
                    </form>
                </div>

                {/* Campaign grid */}
                {campaigns.data.length === 0 ? (
                    <EmptyState
                        icon={Megaphone}
                        title={
                            filters.search || filters.status !== 'all'
                                ? 'No matching campaigns'
                                : 'Create your first campaign'
                        }
                        description={
                            filters.search || filters.status !== 'all'
                                ? 'Try switching status tabs or clearing your search.'
                                : 'Choose Contest, Ripple, or Pitch to start receiving authentic creator videos.'
                        }
                        action={
                            <Button asChild className="gap-2">
                                <Link href="/campaigns/create">
                                    <Plus className="size-4" />
                                    New campaign
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {campaigns.data.map((campaign) => {
                            const TypeIcon =
                                TYPE_ICONS[campaign.type] ?? Trophy;
                            const budget = campaignBudgetSummary(campaign);
                            const deadline = formatDeadlineMeta(
                                campaign.deadline,
                            );
                            const escrow = campaign.escrow_transaction;
                            const held = Number(escrow?.total_held ?? 0);
                            const released = Number(
                                escrow?.total_released ?? 0,
                            );
                            const releasePct =
                                held > 0
                                    ? Math.min(
                                          100,
                                          Math.round((released / held) * 100),
                                      )
                                    : 0;
                            const isDraft = campaign.status === 'draft';
                            const primaryHref = isDraft
                                ? `/campaigns/${campaign.id}/edit`
                                : `/campaigns/${campaign.id}`;

                            return (
                                <Card
                                    key={campaign.id}
                                    className="group flex h-full flex-col overflow-hidden border-border/80 transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-lg"
                                >
                                    <Link
                                        href={primaryHref}
                                        className="block overflow-hidden"
                                    >
                                        <CampaignThumbnail
                                            thumbnailUrl={
                                                campaign.thumbnail_url
                                            }
                                            title={campaign.title}
                                            type={campaign.type}
                                            className="h-40 transition-transform duration-300 group-hover:scale-[1.03]"
                                            topOverlay={
                                                <>
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <Badge
                                                            variant="secondary"
                                                            className="gap-1 border-0 bg-black/60 text-xs font-medium text-white backdrop-blur-md hover:bg-black/60"
                                                        >
                                                            <TypeIcon className="size-3" />
                                                            {campaignTypeLabel(
                                                                campaign.type,
                                                            )}
                                                        </Badge>
                                                        {campaign.product_policy && (
                                                            <FreeProductBadge
                                                                method={
                                                                    campaign
                                                                        .product_policy
                                                                        .fulfillment_method
                                                                }
                                                            />
                                                        )}
                                                    </div>
                                                    <span
                                                        className={cn(
                                                            'rounded-full bg-background/95 px-2.5 py-0.5 text-xs font-semibold capitalize shadow-sm ring-1 backdrop-blur-sm ring-inset',
                                                            campaignStatusStyle(
                                                                campaign.status,
                                                            ),
                                                        )}
                                                    >
                                                        {campaign.status.replace(
                                                            '_',
                                                            ' ',
                                                        )}
                                                    </span>
                                                </>
                                            }
                                        />
                                    </Link>

                                    <div className="flex flex-1 flex-col p-4">
                                        <Link
                                            href={primaryHref}
                                            className="group/title flex items-start justify-between gap-2"
                                        >
                                            <h3 className="line-clamp-1 text-base font-semibold tracking-tight text-foreground transition-colors group-hover/title:text-primary">
                                                {campaign.title}
                                            </h3>
                                            <ArrowUpRight className="mt-0.5 size-4 shrink-0 text-muted-foreground/60 transition-transform group-hover/title:translate-x-0.5 group-hover/title:-translate-y-0.5 group-hover/title:text-primary" />
                                        </Link>

                                        {/* Budget & entries highlight */}
                                        <div className="mt-3 flex items-baseline justify-between gap-2 rounded-xl bg-muted/45 px-3 py-2">
                                            <div>
                                                <p className="text-base font-bold text-foreground tabular-nums">
                                                    {budget.amount}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    {budget.caption}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="inline-flex items-center gap-1 text-sm font-semibold tabular-nums">
                                                    <Users className="size-3.5 text-muted-foreground" />
                                                    {campaign.entries_count ??
                                                        0}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    entries
                                                </p>
                                            </div>
                                        </div>

                                        {/* Escrow utilization mini-bar */}
                                        {held > 0 && (
                                            <div className="mt-3 space-y-1">
                                                <div className="flex items-center justify-between text-[11px] text-muted-foreground">
                                                    <span>Escrow released</span>
                                                    <span className="font-medium text-foreground tabular-nums">
                                                        {formatUsdCompact(
                                                            released,
                                                        )}{' '}
                                                        /{' '}
                                                        {formatUsdCompact(held)}
                                                    </span>
                                                </div>
                                                <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className="h-full rounded-full bg-emerald-500 transition-all"
                                                        style={{
                                                            width: `${releasePct}%`,
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        )}

                                        {/* Platforms + deadline */}
                                        <div className="mt-auto space-y-3 pt-4">
                                            <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                                <div className="flex min-w-0 flex-wrap gap-1">
                                                    {campaign.platforms
                                                        ?.slice(0, 3)
                                                        .map((p) => (
                                                            <Badge
                                                                key={p.id}
                                                                variant="secondary"
                                                                className="px-2 py-0.5 text-[11px] font-normal"
                                                            >
                                                                {p.name}
                                                            </Badge>
                                                        ))}
                                                </div>
                                                <span
                                                    className={cn(
                                                        'inline-flex shrink-0 items-center gap-1 font-medium',
                                                        deadline.urgent &&
                                                            campaign.status ===
                                                                'active' &&
                                                            'text-amber-600 dark:text-amber-400',
                                                    )}
                                                >
                                                    <Calendar className="size-3.5" />
                                                    {deadline.shortLabel}
                                                </span>
                                            </div>

                                            {/* Direct action footer */}
                                            <div className="flex items-center gap-2 border-t pt-3">
                                                {isDraft ? (
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="default"
                                                        className="w-full gap-1.5"
                                                    >
                                                        <Link
                                                            href={`/campaigns/${campaign.id}/edit`}
                                                        >
                                                            <FileEdit className="size-3.5" />
                                                            Continue draft
                                                        </Link>
                                                    </Button>
                                                ) : (
                                                    <>
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                            className="flex-1 gap-1.5"
                                                        >
                                                            <Link
                                                                href={`/campaigns/${campaign.id}/entries`}
                                                            >
                                                                <CheckCircle2 className="size-3.5" />
                                                                Entries (
                                                                {campaign.entries_count ??
                                                                    0}
                                                                )
                                                            </Link>
                                                        </Button>
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="ghost"
                                                            className="px-3"
                                                        >
                                                            <Link
                                                                href={`/campaigns/${campaign.id}`}
                                                            >
                                                                Manage
                                                            </Link>
                                                        </Button>
                                                    </>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                </Card>
                            );
                        })}
                    </div>
                )}

                <PaginationNav meta={campaigns} />
            </div>
        </>
    );
}

BrandCampaignIndex.layout = {
    breadcrumbs: [{ title: 'Campaigns', href: '/campaigns' }],
};
