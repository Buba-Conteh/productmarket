import { Head, router } from '@inertiajs/react';
import { Filter, Package, Search } from 'lucide-react';
import { useState } from 'react';
import { CampaignCard } from '@/components/campaigns/campaign-card';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Campaign, PaginatedData, Platform } from '@/types';

type Props = {
    campaigns: PaginatedData<Campaign>;
    filters: Record<string, string | undefined>;
    platforms: Platform[];
    enteredCampaignIds: string[];
    applicationStatuses: Record<string, string>;
};

const SORT_OPTIONS = [
    { value: 'latest', label: 'Newest first' },
    { value: 'deadline', label: 'Deadline soonest' },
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

    function handleSearch(e: React.SyntheticEvent) {
        e.preventDefault();
        applyFilter('search', search);
    }

    return (
        <>
            <Head title="Discover Campaigns" />

            <div className="px-4 py-6">
                <Heading
                    title="Discover Campaigns"
                    description="Find campaigns that match your skills and earn money creating content"
                />

                {/* Filters */}
                <div className="mb-6 space-y-4">
                    <form onSubmit={handleSearch} className="flex gap-2">
                        <div className="relative flex-1">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search campaigns..."
                                className="pl-9"
                            />
                        </div>
                        <Button type="submit" variant="outline">
                            Search
                        </Button>
                    </form>

                    <div className="flex flex-wrap gap-3">
                        <Select
                            value={filters.type ?? 'all'}
                            onValueChange={(v) =>
                                applyFilter('type', v === 'all' ? undefined : v)
                            }
                        >
                            <SelectTrigger className="w-[140px]">
                                <SelectValue placeholder="All types" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All types</SelectItem>
                                <SelectItem value="contest">Contest</SelectItem>
                                <SelectItem value="ripple">Ripple</SelectItem>
                                <SelectItem value="pitch">Pitch</SelectItem>
                            </SelectContent>
                        </Select>

                        <Select
                            value={filters.platform_id ?? 'all'}
                            onValueChange={(v) =>
                                applyFilter(
                                    'platform_id',
                                    v === 'all' ? undefined : v,
                                )
                            }
                        >
                            <SelectTrigger className="w-[160px]">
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
                            className="gap-1.5"
                        >
                            <Package className="size-4" />
                            Free product
                        </Button>

                        <Select
                            value={filters.sort ?? 'latest'}
                            onValueChange={(v) => applyFilter('sort', v)}
                        >
                            <SelectTrigger className="w-[160px]">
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

                        {Object.keys(filters).length > 0 && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    router.get(
                                        '/discover',
                                        {},
                                        { preserveState: true },
                                    )
                                }
                                className="gap-1"
                            >
                                <Filter className="size-3.5" />
                                Clear filters
                            </Button>
                        )}
                    </div>
                </div>

                {/* Campaigns */}
                {campaigns.data.length === 0 ? (
                    <Card className="border-dashed">
                        <CardContent className="flex flex-col items-center gap-4 py-12 text-center">
                            <Search className="size-10 text-muted-foreground" />
                            <div>
                                <p className="font-medium">
                                    No campaigns found
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Try adjusting your filters or check back
                                    later.
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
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

                {/* Pagination */}
                {campaigns.last_page > 1 && (
                    <div className="mt-6 flex items-center justify-center gap-2">
                        {campaigns.links.map((link, i) => (
                            <Button
                                key={i}
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                disabled={!link.url}
                                onClick={() =>
                                    link.url &&
                                    router.get(
                                        link.url,
                                        {},
                                        { preserveState: true },
                                    )
                                }
                                dangerouslySetInnerHTML={{
                                    __html: link.label,
                                }}
                            />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

CreatorCampaignDiscovery.layout = {
    breadcrumbs: [{ title: 'Discover', href: '/discover' }],
};
