import { Head, router } from '@inertiajs/react';
import { Library } from 'lucide-react';
import { OwnedVideoCard } from '@/components/content-library/owned-video-card';
import type { OwnedVideo } from '@/components/content-library/owned-video-card';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/shared/empty-state';
import { PaginationNav } from '@/components/shared/pagination-nav';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { PaginatedData } from '@/types';

const ALL = 'all';

type Props = {
    videos: PaginatedData<OwnedVideo>;
    campaigns: { id: string; title: string }[];
    filters: { campaign: string | null };
};

export default function ContentLibrary({ videos, campaigns, filters }: Props) {
    function filterByCampaign(value: string) {
        router.get(
            '/content-library',
            value === ALL ? {} : { campaign: value },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Content library" />

            <div className="mx-auto max-w-6xl space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title="Content library"
                        description="Videos you own from completed deals. Download them and post on your own channels or run them as ads."
                    />

                    {campaigns.length > 1 && (
                        <Select
                            value={filters.campaign ?? ALL}
                            onValueChange={filterByCampaign}
                        >
                            <SelectTrigger className="w-full sm:w-60">
                                <SelectValue placeholder="All campaigns" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    All campaigns
                                </SelectItem>
                                {campaigns.map((c) => (
                                    <SelectItem key={c.id} value={c.id}>
                                        {c.title}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>

                {videos.data.length === 0 ? (
                    <EmptyState
                        icon={Library}
                        title="No videos yet"
                        description="Turn on “Own the videos” when you create a campaign. Once a creator who accepted it is paid, their video shows up here."
                    />
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {videos.data.map((video) => (
                            <OwnedVideoCard key={video.id} video={video} />
                        ))}
                    </div>
                )}

                <PaginationNav meta={videos} />
            </div>
        </>
    );
}

ContentLibrary.layout = {
    breadcrumbs: [{ title: 'Content library', href: '/content-library' }],
};
