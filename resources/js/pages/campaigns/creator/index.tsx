import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, RotateCcw, Search, ShieldCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { CampaignCard } from '@/components/campaigns/campaign-card';
import { DiscoveryToolbar } from '@/components/campaigns/discovery-toolbar';
import { EmptyState } from '@/components/shared/empty-state';
import { PaginationNav } from '@/components/shared/pagination-nav';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { Campaign, ContentType, PaginatedData, Platform } from '@/types';

type Props = {
    campaigns: PaginatedData<Campaign>;
    filters: Record<string, string | undefined>;
    typeCounts?: Record<string, number>;
    openTotal?: number;
    platforms: Platform[];
    contentTypes?: ContentType[];
    enteredCampaignIds: string[];
    applicationStatuses: Record<string, string>;
};

export default function CreatorCampaignDiscovery({
    campaigns,
    filters,
    typeCounts = {},
    openTotal,
    platforms,
    contentTypes = [],
    enteredCampaignIds,
    applicationStatuses,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [isFiltering, setIsFiltering] = useState(false);

    // Latest filters, including ones requested but not yet loaded, so a
    // debounced search can't undo a filter clicked while it was waiting.
    const latestFilters = useRef(filters);

    useEffect(() => {
        latestFilters.current = filters;
    }, [filters]);

    function applyFilter(key: string, value: string | undefined) {
        const newFilters = {
            ...latestFilters.current,
            [key]: value || undefined,
        };

        if (!value) {
            delete newFilters[key];
        }

        latestFilters.current = newFilters;

        router.get('/discover', newFilters, {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setIsFiltering(true),
            onFinish: () => setIsFiltering(false),
        });
    }

    function clearAllFilters() {
        setSearch('');
        latestFilters.current = {};
        router.get(
            '/discover',
            {},
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setIsFiltering(true),
                onFinish: () => setIsFiltering(false),
            },
        );
    }

    const hasActiveFilters = Boolean(
        filters.search ||
        filters.type ||
        filters.platform_id ||
        filters.content_type_id ||
        filters.free_product ||
        (filters.sort && filters.sort !== 'latest'),
    );

    const liveTotal = openTotal ?? campaigns.total;

    return (
        <>
            <Head title="Discover Campaigns" />

            <div className="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6">
                {/* Marketplace header */}
                <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div className="space-y-1.5">
                        <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                            Discover campaigns
                        </h1>
                        <p className="max-w-xl text-sm text-muted-foreground">
                            Escrow-funded brand briefs with transparent
                            take-home pay. Pick a brief, film your video, and
                            get paid.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <span className="inline-flex items-center gap-1.5 rounded-full border border-border/80 bg-card px-3 py-1.5 text-xs font-medium text-foreground tabular-nums shadow-2xs">
                            <ShieldCheck className="size-3.5 text-emerald-600 dark:text-emerald-400" />
                            {liveTotal} open{' '}
                            {liveTotal === 1 ? 'brief' : 'briefs'}
                        </span>

                        {enteredCampaignIds.length > 0 && (
                            <Button
                                asChild
                                size="sm"
                                variant="outline"
                                className="h-8 gap-1.5 rounded-full px-3 text-xs"
                            >
                                <Link href="/entries">
                                    My entries ({enteredCampaignIds.length})
                                    <ArrowRight className="size-3" />
                                </Link>
                            </Button>
                        )}
                    </div>
                </header>

                {/* Filter & search toolbar */}
                <DiscoveryToolbar
                    filters={filters}
                    search={search}
                    onSearchChange={setSearch}
                    typeCounts={typeCounts}
                    platforms={platforms}
                    contentTypes={contentTypes}
                    totalResults={campaigns.total}
                    onFilterChange={applyFilter}
                    onClearAll={clearAllFilters}
                />

                {/* Campaign grid */}
                {campaigns.data.length === 0 ? (
                    <EmptyState
                        icon={Search}
                        title="No matching campaigns"
                        description={
                            hasActiveFilters
                                ? 'No live campaigns match your current filters. Try clearing a filter to see all open briefs.'
                                : 'New brand briefs drop regularly — check back soon.'
                        }
                        action={
                            hasActiveFilters ? (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={clearAllFilters}
                                    className="gap-1.5"
                                >
                                    <RotateCcw className="size-3.5" />
                                    Reset filters
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <div
                        aria-busy={isFiltering}
                        className={cn(
                            'grid gap-5 transition-opacity duration-150 sm:grid-cols-2 lg:grid-cols-3',
                            isFiltering && 'pointer-events-none opacity-60',
                        )}
                    >
                        {campaigns.data.map((campaign) => (
                            <CampaignCard
                                key={campaign.id}
                                campaign={campaign}
                                href={`/discover/${campaign.id}`}
                                enteredCampaignIds={enteredCampaignIds}
                                applicationStatuses={applicationStatuses}
                            />
                        ))}
                    </div>
                )}

                <PaginationNav meta={campaigns} />
            </div>
        </>
    );
}

CreatorCampaignDiscovery.layout = {
    breadcrumbs: [{ title: 'Discover', href: '/discover' }],
};
