import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    Eye,
    Film,
    Play,
    RefreshCw,
    RotateCcw,
    Save,
    Sparkles,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { FeaturedVideoPlayer } from '@/components/creators/featured-video-player';
import { PlatformChip } from '@/components/creators/platform-chip';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/shared/empty-state';
import { FlashAlert } from '@/components/shared/flash-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDuration } from '@/components/videos/platform-video-card';
import { formatCompactNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { FeaturedVideo } from '@/types/profile';

type HighlightSelection = {
    source: 'platform';
    source_id: string;
};

type Props = {
    videos: FeaturedVideo[];
    selected: HighlightSelection[];
    hasTikTokConnected: boolean;
    tiktokHandle: string | null;
    maxHighlights: number;
    profileUrl: string;
};

type SortMode = 'views' | 'newest';

function videoSourceId(video: FeaturedVideo): string {
    return video.source_id ?? video.id;
}

export default function CreatorHighlightsSettings({
    videos,
    selected: initialSelected,
    hasTikTokConnected,
    tiktokHandle,
    maxHighlights,
    profileUrl,
}: Props) {
    const [selected, setSelected] =
        useState<HighlightSelection[]>(initialSelected);
    const [sort, setSort] = useState<SortMode>('views');
    const [saving, setSaving] = useState(false);
    const [syncing, setSyncing] = useState(false);
    const [previewVideo, setPreviewVideo] = useState<FeaturedVideo | null>(
        null,
    );

    const videoById = new Map<string, FeaturedVideo>(
        videos.map((v) => [videoSourceId(v), v]),
    );

    const selectedIds = selected.map((s) => s.source_id);
    const initialIds = initialSelected.map((s) => s.source_id);
    const isDirty =
        selectedIds.length !== initialIds.length ||
        selectedIds.some((id, i) => id !== initialIds[i]);

    function toggleVideo(video: FeaturedVideo) {
        const sourceId = videoSourceId(video);
        const existingIndex = selectedIds.indexOf(sourceId);

        if (existingIndex !== -1) {
            setSelected((prev) => prev.filter((_, i) => i !== existingIndex));

            return;
        }

        if (selected.length >= maxHighlights) {
            return;
        }

        setSelected((prev) => [
            ...prev,
            { source: 'platform', source_id: sourceId },
        ]);
    }

    function moveHighlight(index: number, direction: -1 | 1) {
        const target = index + direction;

        if (target < 0 || target >= selected.length) {
            return;
        }

        setSelected((prev) => {
            const next = [...prev];
            const [item] = next.splice(index, 1);
            next.splice(target, 0, item);

            return next;
        });
    }

    function removeHighlight(index: number) {
        setSelected((prev) => prev.filter((_, i) => i !== index));
    }

    function save() {
        setSaving(true);
        router.put(
            '/settings/highlights',
            { highlights: selected },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            },
        );
    }

    function syncTikTokVideos() {
        setSyncing(true);
        router.post(
            '/creator/social/tiktok/refresh',
            {},
            {
                preserveScroll: true,
                onFinish: () => setSyncing(false),
            },
        );
    }

    const sortedVideos = [...videos].sort((a, b) => {
        if (sort === 'newest') {
            const timeA = a.posted_at ? new Date(a.posted_at).getTime() : 0;
            const timeB = b.posted_at ? new Date(b.posted_at).getTime() : 0;

            return timeB - timeA;
        }

        return b.view_count - a.view_count;
    });

    const atLimit = selected.length >= maxHighlights;

    return (
        <>
            <Head title="Default highlights" />

            <div className="space-y-6 pb-20">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading
                        variant="small"
                        title="Default highlights"
                        description={`Choose up to ${maxHighlights} videos from your TikTok account to showcase first on brand applications, shipping requests, and your profile.`}
                    />
                    <div className="flex items-center gap-2">
                        {hasTikTokConnected && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={syncing}
                                onClick={syncTikTokVideos}
                                className="gap-1.5"
                            >
                                <RefreshCw
                                    className={cn(
                                        'size-3.5',
                                        syncing && 'animate-spin',
                                    )}
                                />
                                {syncing ? 'Syncing...' : 'Sync TikTok'}
                            </Button>
                        )}
                        <Button variant="ghost" size="sm" asChild>
                            <Link href={profileUrl}>View profile</Link>
                        </Button>
                    </div>
                </div>

                <FlashAlert />

                {/* Selected TikTok Highlights */}
                {hasTikTokConnected && (
                    <Card className="border-primary/20 shadow-xs">
                        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2 pb-3">
                            <div className="space-y-0.5">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Sparkles className="size-4 text-primary" />
                                    Selected TikTok highlights
                                    <Badge
                                        variant="secondary"
                                        className="rounded-full text-xs tabular-nums"
                                    >
                                        {selected.length} / {maxHighlights}
                                    </Badge>
                                </CardTitle>
                                <p className="text-xs text-muted-foreground">
                                    Your first 4 picks are shown automatically
                                    whenever a brand reviews your application or
                                    product request.
                                </p>
                            </div>

                            {selected.length > 0 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setSelected([])}
                                    className="h-8 gap-1.5 text-xs text-muted-foreground"
                                >
                                    <RotateCcw className="size-3.5" />
                                    Reset to automatic
                                </Button>
                            )}
                        </CardHeader>

                        <CardContent>
                            {selected.length === 0 ? (
                                <div className="rounded-xl border border-dashed bg-muted/30 px-4 py-6 text-center">
                                    <p className="text-sm font-medium text-foreground">
                                        Using automatic highlights
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Select any TikTok video below to pin
                                        your best clips in the exact order you
                                        want brands to see them.
                                    </p>
                                </div>
                            ) : (
                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                    {selected.map((item, idx) => {
                                        const video = videoById.get(
                                            item.source_id,
                                        );

                                        if (!video) {
                                            return null;
                                        }

                                        return (
                                            <div
                                                key={item.source_id}
                                                className="group relative overflow-hidden rounded-xl border border-primary/40 bg-card shadow-2xs"
                                            >
                                                <div className="relative aspect-[9/16] w-full overflow-hidden bg-muted">
                                                    {video.thumbnail_url ? (
                                                        <img
                                                            src={
                                                                video.thumbnail_url
                                                            }
                                                            alt=""
                                                            className="size-full object-cover"
                                                        />
                                                    ) : (
                                                        <div className="flex size-full items-center justify-center bg-gradient-to-br from-primary/25 via-muted to-muted">
                                                            <Film className="size-6 text-muted-foreground/60" />
                                                        </div>
                                                    )}

                                                    <div className="absolute inset-x-0 top-0 flex items-center justify-between bg-gradient-to-b from-black/65 to-transparent p-2">
                                                        <span className="inline-flex items-center rounded-full bg-primary px-2 py-0.5 text-[11px] font-semibold text-primary-foreground shadow">
                                                            #{idx + 1}
                                                            {idx === 0
                                                                ? ' Lead'
                                                                : ''}
                                                        </span>
                                                        <button
                                                            type="button"
                                                            aria-label="Remove from highlights"
                                                            onClick={() =>
                                                                removeHighlight(
                                                                    idx,
                                                                )
                                                            }
                                                            className="flex size-6 items-center justify-center rounded-full bg-black/60 text-white hover:bg-rose-600"
                                                        >
                                                            <X className="size-3.5" />
                                                        </button>
                                                    </div>

                                                    <button
                                                        type="button"
                                                        aria-label={`Play ${video.title ?? 'TikTok video'}`}
                                                        onClick={() =>
                                                            setPreviewVideo(
                                                                video,
                                                            )
                                                        }
                                                        className="absolute inset-0 m-auto flex size-10 items-center justify-center rounded-full bg-white/90 text-black shadow-md transition-transform hover:scale-105"
                                                    >
                                                        <Play className="size-4 translate-x-px fill-current" />
                                                    </button>
                                                </div>

                                                <div className="flex items-center justify-between gap-1 border-t bg-card px-2 py-1.5">
                                                    <span className="truncate text-[11px] font-medium text-muted-foreground">
                                                        {video.title ??
                                                            'TikTok video'}
                                                    </span>
                                                    <div className="flex shrink-0 items-center gap-0.5">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            disabled={idx === 0}
                                                            aria-label="Move left"
                                                            onClick={() =>
                                                                moveHighlight(
                                                                    idx,
                                                                    -1,
                                                                )
                                                            }
                                                            className="size-6"
                                                        >
                                                            <ArrowLeft className="size-3" />
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            disabled={
                                                                idx ===
                                                                selected.length -
                                                                    1
                                                            }
                                                            aria-label="Move right"
                                                            onClick={() =>
                                                                moveHighlight(
                                                                    idx,
                                                                    1,
                                                                )
                                                            }
                                                            className="size-6"
                                                        >
                                                            <ArrowRight className="size-3" />
                                                        </Button>
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* TikTok video library */}
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <PlatformChip slug="tiktok" className="size-6" />
                            <div>
                                <h3 className="text-sm font-semibold">
                                    Your TikTok videos
                                    {tiktokHandle ? ` (@${tiktokHandle})` : ''}
                                </h3>
                                <p className="text-xs text-muted-foreground">
                                    Click any TikTok video to select or remove
                                    it from your highlights.
                                </p>
                            </div>
                        </div>

                        {videos.length > 1 && (
                            <div className="inline-flex items-center gap-1 rounded-xl border bg-muted/50 p-1">
                                {(
                                    [
                                        { key: 'views', label: 'Most viewed' },
                                        { key: 'newest', label: 'Newest' },
                                    ] as const
                                ).map((tab) => (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setSort(tab.key)}
                                        className={cn(
                                            'rounded-lg px-2.5 py-1 text-xs font-medium transition-all',
                                            sort === tab.key
                                                ? 'bg-background text-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    {!hasTikTokConnected ? (
                        <EmptyState
                            icon={Film}
                            title="Connect your TikTok account"
                            description="Link your TikTok account to pull in your videos and choose which clips brands see as your default highlights."
                            action={
                                <Button asChild size="sm">
                                    <Link href="/settings/social-accounts">
                                        Connect TikTok
                                    </Link>
                                </Button>
                            }
                        />
                    ) : videos.length === 0 ? (
                        <EmptyState
                            icon={Film}
                            title="No TikTok videos synced yet"
                            description="Sync your connected TikTok account to load your videos and pick your default highlights."
                            action={
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={syncing}
                                    onClick={syncTikTokVideos}
                                    className="gap-1.5"
                                >
                                    <RefreshCw
                                        className={cn(
                                            'size-3.5',
                                            syncing && 'animate-spin',
                                        )}
                                    />
                                    {syncing
                                        ? 'Syncing...'
                                        : 'Sync TikTok videos'}
                                </Button>
                            }
                        />
                    ) : (
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            {sortedVideos.map((video) => {
                                const sourceId = videoSourceId(video);
                                const pinIndex = selectedIds.indexOf(sourceId);
                                const isPinned = pinIndex !== -1;
                                const disabled = !isPinned && atLimit;
                                const duration = formatDuration(
                                    video.duration_sec,
                                );

                                return (
                                    <div
                                        key={sourceId}
                                        className={cn(
                                            'group relative overflow-hidden rounded-xl border transition-all',
                                            isPinned
                                                ? 'border-primary ring-2 ring-primary/25'
                                                : disabled
                                                  ? 'opacity-55'
                                                  : 'hover:border-primary/40',
                                        )}
                                    >
                                        <button
                                            type="button"
                                            disabled={disabled}
                                            onClick={() => toggleVideo(video)}
                                            className="relative block aspect-[9/16] w-full overflow-hidden bg-muted text-left focus-visible:outline-none"
                                        >
                                            {video.thumbnail_url ? (
                                                <img
                                                    src={video.thumbnail_url}
                                                    alt=""
                                                    loading="lazy"
                                                    className="size-full object-cover transition-transform duration-300 group-hover:scale-105"
                                                />
                                            ) : (
                                                <div className="flex size-full flex-col items-center justify-center gap-1.5 bg-gradient-to-br from-primary/25 via-muted to-muted px-3 text-center">
                                                    <Film className="size-6 text-muted-foreground/70" />
                                                    <span className="line-clamp-2 text-xs font-medium text-foreground/80">
                                                        {video.title ??
                                                            'TikTok video'}
                                                    </span>
                                                </div>
                                            )}

                                            {/* Top overlay: TikTok chip + selection pill */}
                                            <div className="absolute inset-x-0 top-0 flex items-center justify-between p-2">
                                                <PlatformChip
                                                    slug="tiktok"
                                                    className="size-5 bg-black/60 text-[8px] text-white backdrop-blur"
                                                />

                                                <span
                                                    className={cn(
                                                        'flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold shadow',
                                                        isPinned
                                                            ? 'bg-primary text-primary-foreground'
                                                            : 'bg-black/55 text-white/90',
                                                    )}
                                                >
                                                    {isPinned ? (
                                                        <>
                                                            <Check className="size-3" />
                                                            #{pinIndex + 1}
                                                        </>
                                                    ) : (
                                                        'Select'
                                                    )}
                                                </span>
                                            </div>

                                            {/* Bottom stats */}
                                            <div className="absolute inset-x-0 bottom-0 flex items-center justify-between bg-gradient-to-t from-black/75 via-black/30 to-transparent px-2 pt-6 pb-2 text-[11px] font-medium text-white">
                                                <span className="inline-flex items-center gap-1 tabular-nums">
                                                    <Eye className="size-3" />
                                                    {formatCompactNumber(
                                                        video.view_count,
                                                    )}
                                                </span>
                                                {duration && (
                                                    <span className="tabular-nums opacity-90">
                                                        {duration}
                                                    </span>
                                                )}
                                            </div>
                                        </button>

                                        {/* Play button separate from select toggle */}
                                        <button
                                            type="button"
                                            aria-label={`Preview ${video.title ?? 'TikTok video'}`}
                                            onClick={() =>
                                                setPreviewVideo(video)
                                            }
                                            className="absolute right-2 bottom-9 flex size-8 items-center justify-center rounded-full bg-white/90 text-black shadow-md transition-transform hover:scale-105"
                                        >
                                            <Play className="size-3.5 translate-x-px fill-current" />
                                        </button>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>

                {/* Sticky Save bar when dirty */}
                {isDirty && (
                    <div className="sticky bottom-4 z-20 rounded-2xl border bg-background/95 px-4 py-3 shadow-lg backdrop-blur-md">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-xs font-medium text-foreground">
                                Unsaved highlight changes ({selected.length}{' '}
                                selected)
                            </p>
                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    disabled={saving}
                                    onClick={() => setSelected(initialSelected)}
                                >
                                    Discard
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={saving}
                                    onClick={save}
                                    className="gap-1.5"
                                >
                                    <Save className="size-3.5" />
                                    {saving ? 'Saving...' : 'Save highlights'}
                                </Button>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            {/* Inline player modal */}
            <Dialog
                open={previewVideo !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPreviewVideo(null);
                    }
                }}
            >
                <DialogContent className="overflow-hidden p-0 sm:max-w-sm">
                    <DialogHeader className="border-b px-4 py-3">
                        <DialogTitle className="truncate pr-6 text-sm font-semibold">
                            {previewVideo?.title ?? 'TikTok video preview'}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="aspect-[9/16] max-h-[75vh] w-full bg-black">
                        {previewVideo && (
                            <FeaturedVideoPlayer video={previewVideo} />
                        )}
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}

CreatorHighlightsSettings.layout = {
    breadcrumbs: [
        { title: 'Settings', href: '/settings/profile' },
        { title: 'Default highlights', href: '/settings/highlights' },
    ],
};
