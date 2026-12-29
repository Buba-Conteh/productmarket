import { Link } from '@inertiajs/react';
import {
    CheckCircle2,
    ExternalLink,
    FileBadge,
    MapPin,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { FeaturedVideoPlayer } from '@/components/creators/featured-video-player';
import { FeaturedVideoThumb } from '@/components/creators/featured-video-thumb';
import { PlatformChip } from '@/components/creators/platform-chip';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useInitials } from '@/hooks/use-initials';
import { formatCompactNumber } from '@/lib/format';
import type { CreatorProof } from '@/types';
import type { FeaturedVideo } from '@/types/profile';

type Props = {
    creator: CreatorProof;
    /** Hide bio and video reel when rendering a compact header. */
    compact?: boolean;
};

/**
 * Rich creator proof block embedded in brand review queues (Pitch applications
 * and product shipping requests): avatar, country, social reach, niches,
 * profile/media-kit links, and playable inline 9:16 portfolio reels.
 */
export function CreatorProofPanel({ creator, compact = false }: Props) {
    const getInitials = useInitials();
    const [activeVideo, setActiveVideo] = useState<FeaturedVideo | null>(null);

    const accounts = creator.social_accounts ?? [];
    const videos = creator.featured_videos ?? [];
    const totalFollowers = creator.total_followers ?? 0;
    const completedEntries = creator.completed_entries ?? 0;

    return (
        <>
            <div className="space-y-3.5">
                {/* Identity + quick profile links */}
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex min-w-0 items-center gap-3">
                        <Avatar className="size-12 shrink-0 ring-2 ring-border">
                            <AvatarImage
                                src={creator.avatar ?? undefined}
                                alt={creator.display_name}
                            />
                            <AvatarFallback className="text-xs font-semibold">
                                {getInitials(creator.display_name)}
                            </AvatarFallback>
                        </Avatar>

                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <Link
                                    href={`/creators/${creator.id}`}
                                    className="truncate text-base font-semibold tracking-tight text-foreground hover:text-primary hover:underline"
                                >
                                    {creator.display_name}
                                </Link>
                                {creator.country && (
                                    <span className="inline-flex items-center gap-0.5 rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                        <MapPin className="size-3" />
                                        {creator.country}
                                    </span>
                                )}
                            </div>

                            {/* Reach & track record strip */}
                            <div className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                <span className="inline-flex items-center gap-1 font-medium text-foreground/85 tabular-nums">
                                    <Users className="size-3.5 text-muted-foreground" />
                                    {totalFollowers > 0
                                        ? `${formatCompactNumber(totalFollowers)} followers`
                                        : 'UGC creator'}
                                </span>
                                {completedEntries > 0 && (
                                    <span className="inline-flex items-center gap-1 text-emerald-700 tabular-nums dark:text-emerald-400">
                                        <CheckCircle2 className="size-3.5" />
                                        {completedEntries} completed{' '}
                                        {completedEntries === 1
                                            ? 'video'
                                            : 'videos'}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="flex shrink-0 items-center gap-1.5">
                        <Button
                            variant="outline"
                            size="sm"
                            asChild
                            className="h-8 gap-1.5 text-xs"
                        >
                            <Link href={`/creators/${creator.id}`}>
                                Profile
                                <ExternalLink className="size-3" />
                            </Link>
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            asChild
                            className="h-8 gap-1.5 text-xs text-muted-foreground"
                        >
                            <Link href={`/creators/${creator.id}/media-kit`}>
                                <FileBadge className="size-3.5" />
                                Media kit
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* Connected social handles + niches */}
                {(accounts.length > 0 || (creator.niches?.length ?? 0) > 0) && (
                    <div className="flex flex-wrap items-center gap-1.5">
                        {accounts.map((acc) => (
                            <span
                                key={acc.id}
                                className="inline-flex items-center gap-1.5 rounded-full border bg-muted/40 py-0.5 pr-2.5 pl-1 text-xs"
                            >
                                {acc.platform && (
                                    <PlatformChip
                                        slug={acc.platform.slug}
                                        className="size-4 text-[8px]"
                                    />
                                )}
                                <span className="font-medium text-foreground">
                                    @{acc.handle}
                                </span>
                                {acc.follower_count > 0 && (
                                    <span className="text-[11px] text-muted-foreground tabular-nums">
                                        {formatCompactNumber(
                                            acc.follower_count,
                                        )}
                                    </span>
                                )}
                            </span>
                        ))}

                        {creator.niches?.slice(0, 4).map((niche) => (
                            <Badge
                                key={niche.id}
                                variant="secondary"
                                className="rounded-full text-[11px] font-normal"
                            >
                                {niche.name}
                            </Badge>
                        ))}
                    </div>
                )}

                {!compact && creator.bio && (
                    <p className="line-clamp-2 text-xs leading-relaxed text-muted-foreground">
                        {creator.bio}
                    </p>
                )}

                {/* Playable 9:16 portfolio strip */}
                {!compact && videos.length > 0 && (
                    <div className="space-y-1.5 pt-0.5">
                        <p className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
                            Sample videos ({videos.length})
                        </p>
                        <div className="grid grid-cols-2 gap-2 sm:max-w-md sm:grid-cols-4">
                            {videos.map((video) => (
                                <FeaturedVideoThumb
                                    key={video.id}
                                    video={video}
                                    onClick={() => setActiveVideo(video)}
                                />
                            ))}
                        </div>
                    </div>
                )}
            </div>

            {/* Inline player dialog so the brand stays in the review queue */}
            <Dialog
                open={activeVideo !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setActiveVideo(null);
                    }
                }}
            >
                <DialogContent className="overflow-hidden p-0 sm:max-w-sm sm:p-0">
                    <DialogHeader className="border-b px-4 py-3">
                        <DialogTitle className="truncate pr-6 text-sm font-semibold">
                            {activeVideo?.title ?? creator.display_name}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="aspect-[9/16] max-h-[75vh] w-full bg-black">
                        {activeVideo && (
                            <FeaturedVideoPlayer video={activeVideo} />
                        )}
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
