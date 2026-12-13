import {
    ArrowDownWideNarrow,
    Compass,
    Megaphone,
    Package,
    RotateCcw,
    Search,
    TrendingUp,
    Trophy,
    X,
} from 'lucide-react';
import { useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { campaignTypeLabel } from '@/lib/campaign-type';
import { cn } from '@/lib/utils';
import type { ContentType, Platform } from '@/types';

const TYPE_TABS = [
    { value: 'all', label: 'All', icon: Compass },
    { value: 'contest', label: 'Contest', icon: Trophy },
    { value: 'ripple', label: 'Ripple', icon: TrendingUp },
    { value: 'pitch', label: 'Pitch', icon: Megaphone },
] as const;

const SORT_OPTIONS = [
    { value: 'latest', label: 'Newest first' },
    { value: 'deadline', label: 'Ending soonest' },
    { value: 'popular', label: 'Most entries' },
] as const;

type Props = {
    filters: Record<string, string | undefined>;
    search: string;
    onSearchChange: (value: string) => void;
    typeCounts: Record<string, number>;
    platforms: Platform[];
    contentTypes: ContentType[];
    totalResults: number;
    onFilterChange: (key: string, value: string | undefined) => void;
    onClearAll: () => void;
};

/**
 * Creator discovery filter toolbar: campaign type tabs with live counts,
 * debounced search, one-click platform pills, content type & free product
 * filters, sort control, and removable active filter chips.
 */
export function DiscoveryToolbar({
    filters,
    search,
    onSearchChange,
    typeCounts,
    platforms,
    contentTypes,
    totalResults,
    onFilterChange,
    onClearAll,
}: Props) {
    const debounceRef = useRef<number | undefined>(undefined);

    useEffect(() => {
        return () => {
            window.clearTimeout(debounceRef.current);
        };
    }, []);

    function handleSearchInput(next: string) {
        onSearchChange(next);
        window.clearTimeout(debounceRef.current);

        debounceRef.current = window.setTimeout(() => {
            const trimmed = next.trim();

            if (trimmed !== (filters.search ?? '').trim()) {
                onFilterChange('search', trimmed || undefined);
            }
        }, 300);
    }

    function handleSearchSubmit(e: React.SyntheticEvent) {
        e.preventDefault();
        window.clearTimeout(debounceRef.current);

        const trimmed = search.trim();

        if (trimmed !== (filters.search ?? '').trim()) {
            onFilterChange('search', trimmed || undefined);
        }
    }

    function clearSearch() {
        window.clearTimeout(debounceRef.current);
        onSearchChange('');

        if (filters.search) {
            onFilterChange('search', undefined);
        }
    }

    const activeType = filters.type ?? 'all';
    const activePlatform = platforms.find((p) => p.id === filters.platform_id);
    const activeContentType = contentTypes.find(
        (c) => c.id === filters.content_type_id,
    );
    const activeChips: { key: string; label: string }[] = [];

    if (filters.type) {
        activeChips.push({
            key: 'type',
            label: campaignTypeLabel(filters.type),
        });
    }

    if (activePlatform) {
        activeChips.push({ key: 'platform_id', label: activePlatform.name });
    }

    if (activeContentType) {
        activeChips.push({
            key: 'content_type_id',
            label: activeContentType.name,
        });
    }

    if (filters.free_product) {
        activeChips.push({ key: 'free_product', label: 'Free product' });
    }

    if (filters.search) {
        activeChips.push({ key: 'search', label: `"${filters.search}"` });
    }

    const hasActiveFilters =
        activeChips.length > 0 ||
        Boolean(filters.sort && filters.sort !== 'latest');
    const usePlatformPills = platforms.length > 0 && platforms.length <= 5;

    return (
        <div className="space-y-3">
            <div className="space-y-3 rounded-2xl border border-border/80 bg-card p-3 shadow-2xs sm:p-4">
                {/* Row 1: campaign type tabs + live search */}
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div
                        role="tablist"
                        aria-label="Campaign type"
                        className="flex items-center gap-1 overflow-x-auto rounded-xl bg-muted/65 p-1"
                    >
                        {TYPE_TABS.map((tab) => {
                            const Icon = tab.icon;
                            const active = activeType === tab.value;
                            const count = typeCounts[tab.value];

                            return (
                                <button
                                    key={tab.value}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() =>
                                        onFilterChange(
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
                                    <span>{tab.label}</span>
                                    {count !== undefined && (
                                        <span
                                            className={cn(
                                                'rounded-full px-1.5 py-0.5 text-[11px] leading-none tabular-nums',
                                                active
                                                    ? 'bg-muted text-foreground'
                                                    : 'text-muted-foreground/80',
                                            )}
                                        >
                                            {count}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>

                    <form
                        onSubmit={handleSearchSubmit}
                        className="relative flex-1 lg:max-w-sm"
                    >
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            id="discover-search"
                            value={search}
                            onChange={(e) => handleSearchInput(e.target.value)}
                            placeholder="Search brands, products, or briefs..."
                            className="h-9 bg-background/70 pr-8 pl-9 text-sm"
                        />
                        {search && (
                            <button
                                type="button"
                                aria-label="Clear search"
                                onClick={clearSearch}
                                className="absolute top-1/2 right-2.5 -translate-y-1/2 rounded-sm p-0.5 text-muted-foreground transition-colors hover:text-foreground"
                            >
                                <X className="size-3.5" />
                            </button>
                        )}
                    </form>
                </div>

                {/* Row 2: one-click platform pills, content type, free product & sort */}
                <div className="flex flex-wrap items-center justify-between gap-2.5 border-t border-border/60 pt-3">
                    <div className="flex flex-wrap items-center gap-1.5">
                        {usePlatformPills ? (
                            <div
                                role="group"
                                aria-label="Filter by platform"
                                className="flex flex-wrap items-center gap-1.5"
                            >
                                <button
                                    type="button"
                                    aria-pressed={!filters.platform_id}
                                    onClick={() =>
                                        onFilterChange('platform_id', undefined)
                                    }
                                    className={cn(
                                        'h-8 rounded-full border px-3 text-xs font-medium transition-colors',
                                        !filters.platform_id
                                            ? 'border-foreground/20 bg-foreground text-background'
                                            : 'border-border bg-background text-muted-foreground hover:border-foreground/20 hover:text-foreground',
                                    )}
                                >
                                    All platforms
                                </button>
                                {platforms.map((platform) => {
                                    const selected =
                                        filters.platform_id === platform.id;

                                    return (
                                        <button
                                            key={platform.id}
                                            type="button"
                                            aria-pressed={selected}
                                            onClick={() =>
                                                onFilterChange(
                                                    'platform_id',
                                                    selected
                                                        ? undefined
                                                        : platform.id,
                                                )
                                            }
                                            className={cn(
                                                'h-8 rounded-full border px-3 text-xs font-medium transition-colors',
                                                selected
                                                    ? 'border-foreground/20 bg-foreground text-background'
                                                    : 'border-border bg-background text-muted-foreground hover:border-foreground/20 hover:text-foreground',
                                            )}
                                        >
                                            {platform.name}
                                        </button>
                                    );
                                })}
                            </div>
                        ) : (
                            <Select
                                value={filters.platform_id ?? 'all'}
                                onValueChange={(v) =>
                                    onFilterChange(
                                        'platform_id',
                                        v === 'all' ? undefined : v,
                                    )
                                }
                            >
                                <SelectTrigger className="h-8 w-[145px] rounded-full text-xs">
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
                        )}

                        {contentTypes.length > 0 && (
                            <Select
                                value={filters.content_type_id ?? 'all'}
                                onValueChange={(v) =>
                                    onFilterChange(
                                        'content_type_id',
                                        v === 'all' ? undefined : v,
                                    )
                                }
                            >
                                <SelectTrigger className="h-8 w-auto min-w-[130px] rounded-full px-3 text-xs">
                                    <SelectValue placeholder="Content style" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All styles
                                    </SelectItem>
                                    {contentTypes.map((ct) => (
                                        <SelectItem key={ct.id} value={ct.id}>
                                            {ct.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}

                        <button
                            type="button"
                            aria-pressed={Boolean(filters.free_product)}
                            onClick={() =>
                                onFilterChange(
                                    'free_product',
                                    filters.free_product ? undefined : '1',
                                )
                            }
                            className={cn(
                                'inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-xs font-medium transition-colors',
                                filters.free_product
                                    ? 'border-violet-600 bg-violet-600 text-white shadow-2xs'
                                    : 'border-border bg-background text-muted-foreground hover:border-violet-500/40 hover:text-foreground',
                            )}
                        >
                            <Package className="size-3.5" />
                            Free product
                        </button>
                    </div>

                    <div className="flex items-center gap-1.5">
                        <ArrowDownWideNarrow className="hidden size-3.5 text-muted-foreground sm:block" />
                        <Select
                            value={filters.sort ?? 'latest'}
                            onValueChange={(v) => onFilterChange('sort', v)}
                        >
                            <SelectTrigger className="h-8 w-[150px] rounded-full text-xs">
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

            {/* Active filter chips + live result summary */}
            {hasActiveFilters && (
                <div className="flex flex-wrap items-center justify-between gap-2 px-0.5 text-xs">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="text-muted-foreground tabular-nums">
                            {totalResults}{' '}
                            {totalResults === 1 ? 'campaign' : 'campaigns'}
                        </span>
                        {activeChips.map((chip) => (
                            <button
                                key={chip.key}
                                type="button"
                                onClick={() => {
                                    if (chip.key === 'search') {
                                        clearSearch();

                                        return;
                                    }

                                    onFilterChange(chip.key, undefined);
                                }}
                                className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-medium text-foreground transition-colors hover:border-foreground/30 hover:bg-muted"
                            >
                                {chip.label}
                                <X className="size-3 text-muted-foreground" />
                            </button>
                        ))}
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => {
                            window.clearTimeout(debounceRef.current);
                            onClearAll();
                        }}
                        className="h-7 gap-1 px-2 text-xs text-muted-foreground hover:text-foreground"
                    >
                        <RotateCcw className="size-3" />
                        Clear all
                    </Button>
                </div>
            )}
        </div>
    );
}
