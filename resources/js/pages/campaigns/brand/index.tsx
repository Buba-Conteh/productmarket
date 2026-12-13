import { Head, Link, router } from '@inertiajs/react';
import { Megaphone, Plus, Search, X } from 'lucide-react';
import { useState } from 'react';
import { BrandCampaignCard } from '@/components/campaigns/brand-campaign-card';
import { EmptyState } from '@/components/shared/empty-state';
import { PaginationNav } from '@/components/shared/pagination-nav';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
                            Launch creator briefs, track campaign spend, and
                            review incoming videos.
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
                        {campaigns.data.map((campaign) => (
                            <BrandCampaignCard
                                key={campaign.id}
                                campaign={campaign}
                            />
                        ))}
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
