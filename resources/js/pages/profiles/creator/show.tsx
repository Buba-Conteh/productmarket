import { Head, Link } from '@inertiajs/react';
import {
    Award,
    Clapperboard,
    Eye,
    MapPin,
    Share2,
    Sparkles,
    TrendingUp,
    User,
} from 'lucide-react';
import { useState } from 'react';
import { FeaturedVideoPlayer } from '@/components/creators/featured-video-player';
import { FeaturedVideoThumb } from '@/components/creators/featured-video-thumb';
import { StatCard } from '@/components/dashboard/stat-card';
import { ConnectedAccountRow } from '@/components/social/connected-account-row';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { EntryVideoCard } from '@/components/videos/entry-video-card';
import { PlatformVideoCard } from '@/components/videos/platform-video-card';
import { VideoRail } from '@/components/videos/video-rail';
import { formatCompactNumber as formatCount } from '@/lib/format';
import type { CreatorPublicProfile, EntryPortfolioItem } from '@/types';
import type {
    CreatorVideoRail,
    EntryVideoItem,
    FeaturedVideo,
} from '@/types/profile';

type Props = {
    creator: CreatorPublicProfile;
    entries: EntryPortfolioItem[];
    videoRails: CreatorVideoRail[];
    platformVideos: EntryVideoItem[];
    highlights?: FeaturedVideo[];
    isOwner?: boolean;
};

const CAMPAIGN_TYPE_LABELS: Record<string, string> = {
    contest: 'Contest',
    ripple: 'Ripple',
    pitch: 'Pitch',
};

export default function CreatorProfileShow({
    creator,
    entries,
    videoRails,
    platformVideos,
    highlights = [],
    isOwner = false,
}: Props) {
    const [activeHighlight, setActiveHighlight] =
        useState<FeaturedVideo | null>(null);
    const initials = creator.display_name
        .split(' ')
        .map((w) => w[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();

    return (
        <>
            <Head title={`${creator.display_name} — Creator Profile`} />

            <div className="mx-auto max-w-4xl space-y-6 px-4 py-8">
                {/* Header */}
                <Card>
                    <CardContent className="pt-6">
                        <div className="flex flex-col gap-6 sm:flex-row sm:items-start">
                            <Avatar className="size-24 shrink-0">
                                <AvatarImage
                                    src={creator.user.avatar ?? undefined}
                                    alt={creator.display_name}
                                />
                                <AvatarFallback className="text-2xl">
                                    {initials}
                                </AvatarFallback>
                            </Avatar>

                            <div className="flex-1 space-y-3">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h1 className="text-2xl font-bold">
                                            {creator.display_name}
                                        </h1>
                                        {creator.user.country && (
                                            <p className="mt-1 flex items-center gap-1 text-sm text-muted-foreground">
                                                <MapPin className="size-3.5" />
                                                {creator.user.country}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={`/creators/${creator.id}/media-kit`}
                                            >
                                                <Share2 className="mr-1.5 size-4" />
                                                Media Kit
                                            </Link>
                                        </Button>
                                    </div>
                                </div>

                                {creator.bio && (
                                    <p className="text-sm text-muted-foreground">
                                        {creator.bio}
                                    </p>
                                )}

                                {creator.niches.length > 0 && (
                                    <div className="flex flex-wrap gap-1.5">
                                        {creator.niches.map((niche) => (
                                            <Badge
                                                key={niche.id}
                                                variant="secondary"
                                            >
                                                {niche.name}
                                            </Badge>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Stats */}
                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Total Verified Views"
                        value={formatCount(creator.total_views)}
                        icon={Eye}
                    />
                    <StatCard
                        label="Live Campaigns"
                        value={String(creator.entries_count)}
                        icon={Award}
                    />
                    <StatCard
                        label="Total Earned"
                        value={`$${Number(creator.total_earned).toLocaleString()}`}
                        icon={TrendingUp}
                        accent="primary"
                    />
                </div>

                {/* Social Accounts */}
                {creator.social_accounts.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Connected Social Accounts
                            </CardTitle>
                            <CardDescription>
                                Metrics pulled directly from each platform —
                                never self-reported.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="divide-y">
                                {creator.social_accounts.map((account) => (
                                    <ConnectedAccountRow
                                        key={account.platform.slug}
                                        account={account}
                                    />
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Featured Highlights — creator-chosen (or auto-picked) reel */}
                {(highlights.length > 0 || isOwner) && (
                    <Card>
                        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                            <div>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Sparkles className="size-4 text-primary" />
                                    Featured highlights
                                </CardTitle>
                                <CardDescription>
                                    Top videos showcased across brand
                                    applications and discovery.
                                </CardDescription>
                            </div>
                            {isOwner && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href="/settings/highlights">
                                        Edit highlights
                                    </Link>
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            {highlights.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Select your favorite TikTok videos so brands
                                    see your best work first.
                                </p>
                            ) : (
                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                                    {highlights.map((video) => (
                                        <FeaturedVideoThumb
                                            key={video.id}
                                            video={video}
                                            onClick={() =>
                                                setActiveHighlight(video)
                                            }
                                        />
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Video showcase — one rail per connected platform, plus the
                    videos made through Trendnko itself. */}
                {(videoRails.length > 0 || platformVideos.length > 0) && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Videos</CardTitle>
                            <CardDescription>
                                Recent content from each connected platform.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-7">
                            {platformVideos.length > 0 && (
                                <VideoRail
                                    title={
                                        <>
                                            <Clapperboard className="size-4 text-primary" />
                                            <h3 className="text-sm font-semibold">
                                                Made on Trendnko
                                            </h3>
                                        </>
                                    }
                                    meta={
                                        <span className="text-xs text-muted-foreground">
                                            {platformVideos.length} video
                                            {platformVideos.length === 1
                                                ? ''
                                                : 's'}
                                        </span>
                                    }
                                >
                                    {platformVideos.map((video) => (
                                        <EntryVideoCard
                                            key={video.id}
                                            video={video}
                                        />
                                    ))}
                                </VideoRail>
                            )}

                            {videoRails.map((rail) => (
                                <VideoRail
                                    key={rail.platform.slug}
                                    title={
                                        <h3 className="text-sm font-semibold">
                                            {rail.platform.name}
                                        </h3>
                                    }
                                    meta={
                                        <span className="truncate text-xs text-muted-foreground">
                                            @{rail.handle}
                                        </span>
                                    }
                                >
                                    {rail.videos.map((video) => (
                                        <PlatformVideoCard
                                            key={video.id}
                                            video={video}
                                            platformSlug={rail.platform.slug}
                                        />
                                    ))}
                                </VideoRail>
                            ))}
                        </CardContent>
                    </Card>
                )}

                {/* Entry Portfolio */}
                <div>
                    <h2 className="mb-4 text-lg font-semibold">Portfolio</h2>
                    {entries.length === 0 ? (
                        <Card className="border-dashed">
                            <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                                <User className="size-8 text-muted-foreground" />
                                <p className="text-sm text-muted-foreground">
                                    No live campaigns yet.
                                </p>
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            {entries.map((entry) => (
                                <Card key={entry.id}>
                                    <CardHeader className="pb-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <CardTitle className="line-clamp-1 text-sm">
                                                {entry.campaign_title ?? '—'}
                                            </CardTitle>
                                            {entry.campaign_type && (
                                                <Badge
                                                    variant="outline"
                                                    className="shrink-0 text-xs capitalize"
                                                >
                                                    {CAMPAIGN_TYPE_LABELS[
                                                        entry.campaign_type
                                                    ] ?? entry.campaign_type}
                                                </Badge>
                                            )}
                                        </div>
                                        {entry.caption && (
                                            <CardDescription className="line-clamp-2 text-xs">
                                                {entry.caption}
                                            </CardDescription>
                                        )}
                                    </CardHeader>
                                    <CardContent>
                                        <div className="space-y-1.5">
                                            {entry.platforms.map((p, i) => (
                                                <div
                                                    key={i}
                                                    className="flex items-center justify-between text-sm"
                                                >
                                                    <span className="text-muted-foreground">
                                                        {p.name}
                                                    </span>
                                                    <span className="flex items-center gap-1 font-medium">
                                                        <Eye className="size-3.5 text-muted-foreground" />
                                                        {formatCount(
                                                            p.verified_view_count,
                                                        )}
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                        {entry.live_at && (
                                            <p className="mt-2 text-xs text-muted-foreground">
                                                Posted{' '}
                                                {new Date(
                                                    entry.live_at,
                                                ).toLocaleDateString('en-US', {
                                                    month: 'short',
                                                    day: 'numeric',
                                                    year: 'numeric',
                                                })}
                                            </p>
                                        )}
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            <Dialog
                open={activeHighlight !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setActiveHighlight(null);
                    }
                }}
            >
                <DialogContent className="overflow-hidden p-0 sm:max-w-sm sm:p-0">
                    <DialogHeader className="border-b px-4 py-3">
                        <DialogTitle className="truncate pr-6 text-sm font-semibold">
                            {activeHighlight?.title ?? creator.display_name}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="aspect-[9/16] max-h-[75vh] w-full bg-black">
                        {activeHighlight && (
                            <FeaturedVideoPlayer video={activeHighlight} />
                        )}
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}

CreatorProfileShow.layout = {
    breadcrumbs: [{ title: 'Creator Profile', href: '#' }],
};
