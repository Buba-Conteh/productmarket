import { Head, router } from '@inertiajs/react';
import {
    Compass,
    Megaphone,
    Package,
    RotateCcw,
    Search,
    TrendingUp,
    Trophy,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { CampaignCard } from '@/components/campaigns/campaign-card';
import { EmptyState } from '@/components/shared/empty-state';
import { PaginationNav } from '@/components/shared/pagination-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { Campaign, PaginatedData, Platform } from '@/types';

type Props = {
    campaigns: PaginatedData<Campaign>;
    filters: Record<string, string | undefined>;
    platforms: Platform[];
    enteredCampaignIds: string[];
    applicationStatuses: Record<string, string>;
};

const TYPE_TABS = [
    { value: 'all', label: 'All campaigns', icon: Compass },
    { value: 'contest', label: 'Contest', icon: Trophy },
    { value: 'ripple', label: 'Ripple', icon: TrendingUp },
    { value: 'pitch', label: 'Pitch', icon: Megaphone },
] as const;

const SORT_OPTIONS = [
    { value: 'latest', label: 'Newest first' },
    { value: 'deadline', label: 'Ending soonest' },
    { value: 'popular', label: 'Most entries' },
];

export default function CreatorCampaignDiscovery({
    campaigns,
    filters,
    platforms,
    enteredCampaignIds,
    applicationStatuses,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    function applyFilter(key: string, value: string | undefined) {
        const newFilters = { ...filters, [key]: value || undefined };

        if (!value) {
            delete newFilters[key];
        }

        router.get('/discover', newFilters, {
            preserveState: true,
        });
    }

    function clearAllFilters() {
        setSearch('');
        router.get('/discover', {}, { preserveState: true });
    }

    function handleSearch(e: React.SyntheticEvent) {
        e.preventDefault();
        applyFilter('search', search.trim() || undefined);
    }

    const activeType = filters.type ?? 'all';
    const hasActiveFilters = Boolean(
        filters.search ||
        filters.type ||
        filters.platform_id ||
        filters.free_product ||
        (filters.sort && filters.sort !== 'latest'),
    );

    return (
        <>
            <Head title="Discover Campaigns" />

            <div className="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6">
                {/* Marketplace header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2.5">
                            <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                                Discover campaigns
                            </h1>
                            <Badge
                                variant="secondary"
                                className="rounded-full px-2.5 py-0.5 text-xs font-medium tabular-nums"
                            >
                                {campaigns.total} live
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Escrow-funded brand briefs with clear take-home pay.
                            Pick a brief, create your video, and get paid.
                        </p>
                    </div>
                </div>

                {/* Unified marketplace toolbar */}
                <div className="space-y-3 rounded-2xl border bg-card p-3 shadow-xs sm:p-4">
                    {/* Top row: campaign type pills + search */}
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div
                            role="tablist"
                            aria-label="Campaign type"
                            className="flex items-center gap-1 overflow-x-auto rounded-xl bg-muted/60 p-1"
                        >
                            {TYPE_TABS.map((tab) => {
                                const Icon = tab.icon;
                                const active = activeType === tab.value;

                                return (
                                    <button
                                        key={tab.value}
                                        type="button"
                                        role="tab"
                                        aria-selected={active}
                                        onClick={() =>
                                            applyFilter(
                                                'type',
                                                tab.value === 'all'
                                                    ? undefined
                                                    : tab.value,
                                            )
                                        }
                                        className={cn(
                                            'inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition-all',
                                            active
                                                ? 'bg-background text-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        <Icon
                                            className={cn(
                                                'size-3.5',
                                                active && 'text-primary',
                                            )}
                                        />
                                        {tab.label}
                                    </button>
                                );
                            })}
                        </div>

                        <form
                            onSubmit={handleSearch}
                            className="flex flex-1 items-center gap-2 lg:max-w-md"
                        >
                            <div className="relative flex-1">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Search brands, products, or briefs..."
                                    className="pr-8 pl-9"
                                />
                                {search && (
                                    <button
                                        type="button"
                                        aria-label="Clear search"
                                        onClick={() => {
                                            setSearch('');
                                            applyFilter('search', undefined);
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

                    {/* Secondary filter row */}
                    <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <Select
                                value={filters.platform_id ?? 'all'}
                                onValueChange={(v) =>
                                    applyFilter(
                                        'platform_id',
                                        v === 'all' ? undefined : v,
                                    )
                                }
                            >
                                <SelectTrigger className="h-9 w-[155px] text-xs">
                                    <SelectValue placeholder="All platforms" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All platforms
                                    </SelectItem>
                                    {platforms.map((p) => (
                                        <SelectItem key={p.id} value={p.id}>
                                            {p.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    filters.free_product ? 'default' : 'outline'
                                }
                                aria-pressed={Boolean(filters.free_product)}
                                onClick={() =>
                                    applyFilter(
                                        'free_product',
                                        filters.free_product ? undefined : '1',
                                    )
                                }
                                className="h-9 gap-1.5 text-xs"
                            >
                                <Package className="size-3.5" />
                                Free product
                            </Button>

                            {hasActiveFilters && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={clearAllFilters}
                                    className="h-9 gap-1.5 text-xs text-muted-foreground"
                                >
                                    <RotateCcw className="size-3.5" />
                                    Reset
                                </Button>
                            )}
                        </div>

                        <div className="flex items-center gap-2">
                            <span className="hidden text-xs text-muted-foreground sm:inline">
                                Sort
                            </span>
                            <Select
                                value={filters.sort ?? 'latest'}
                                onValueChange={(v) => applyFilter('sort', v)}
                            >
                                <SelectTrigger className="h-9 w-[155px] text-xs">
                                    <SelectValue placeholder="Sort by" />
                                </SelectTrigger>
                                <SelectContent>
                                    {SORT_OPTIONS.map((opt) => (
                                        <SelectItem
                                            key={opt.value}
                                            value={opt.value}
                                        >
                                            {opt.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>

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
                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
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
