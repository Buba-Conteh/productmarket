import {
    CheckCircle2,
    ExternalLink,
    Loader2,
    RefreshCw,
    XCircle,
} from 'lucide-react';
import { TikTokIcon } from '@/components/entries/tiktok/tiktok-icon';
import { TikTokLinkForm } from '@/components/entries/tiktok/tiktok-link-form';
import { TikTokPostForm } from '@/components/entries/tiktok/tiktok-post-form';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useTikTokPublish } from '@/hooks/use-tiktok-publish';
import { cn } from '@/lib/utils';
import type { Entry, TikTokPublishStatus } from '@/types';

type Props = {
    entry: Entry;
    tiktokPlatformId: string;
    hasPostingScope: boolean;
    initialStatus: TikTokPublishStatus;
    initialPostedUrl: string | null;
};

export function TikTokPostingCard({
    entry,
    tiktokPlatformId,
    hasPostingScope,
    initialStatus,
    initialPostedUrl,
}: Props) {
    const {
        status,
        postedUrl,
        posting,
        error,
        pollStalled,
        post,
        retryPoll,
        reset,
    } = useTikTokPublish(entry.id, initialStatus, initialPostedUrl);

    // A pitch entry only goes live (and releases payment) with a post link;
    // if TikTok has not given us one, the creator supplies it.
    const needsLink =
        entry.type === 'pitch' &&
        (entry.status === 'approved' || entry.status === 'won');

    // Check published state before posting scope so already-posted entries
    // stay confirmed even if the creator later disconnects TikTok.
    if (status === 'published') {
        return (
            <Card className="overflow-hidden rounded-2xl">
                <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <span className="flex size-7 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                                <CheckCircle2 className="size-4" />
                            </span>
                            Posted to TikTok
                        </CardTitle>
                        <span className="inline-flex items-center rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                            Published
                        </span>
                    </div>
                </CardHeader>
                <CardContent>
                    {postedUrl ? (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border/80 bg-muted/30 px-3.5 py-3">
                            <div className="min-w-0">
                                <p className="text-sm font-medium">
                                    Your video is live on TikTok
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    {postedUrl}
                                </p>
                            </div>
                            <Button
                                size="sm"
                                variant="outline"
                                asChild
                                className="shrink-0 gap-1.5"
                            >
                                <a
                                    href={postedUrl}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    View on TikTok
                                    <ExternalLink className="size-3.5" />
                                </a>
                            </Button>
                        </div>
                    ) : needsLink ? (
                        <TikTokLinkForm
                            entryId={entry.id}
                            tiktokPlatformId={tiktokPlatformId}
                            acceptedBid={entry.pitch_details?.accepted_bid}
                        />
                    ) : (
                        <p className="rounded-xl bg-emerald-500/10 px-3.5 py-3 text-sm text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                            Your video has been posted to your TikTok account.
                            The link will appear here once TikTok makes it
                            available.
                        </p>
                    )}
                </CardContent>
            </Card>
        );
    }

    // No posting scope — prompt re-connect
    if (!hasPostingScope) {
        return (
            <Card className="overflow-hidden rounded-2xl">
                <CardHeader className="pb-3">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <span className="flex size-7 items-center justify-center rounded-lg bg-muted text-foreground ring-1 ring-border">
                            <TikTokIcon className="size-3.5" />
                        </span>
                        Post to TikTok
                    </CardTitle>
                    <CardDescription>
                        Re-connect your TikTok account to enable direct posting
                        from the platform.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <Button size="sm" variant="outline" asChild>
                        <a href="/creator/social/tiktok/connect">
                            Re-connect TikTok
                        </a>
                    </Button>
                </CardContent>
            </Card>
        );
    }

    if (status === 'pending' || status === 'processing') {
        const isProcessing = status === 'processing';

        return (
            <Card className="overflow-hidden rounded-2xl">
                <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <span className="flex size-7 items-center justify-center rounded-lg bg-blue-500/10 text-blue-600 ring-1 ring-blue-500/20 ring-inset dark:text-blue-400">
                                <Loader2 className="size-4 animate-spin" />
                            </span>
                            {isProcessing
                                ? 'TikTok is processing your video…'
                                : 'Uploading to TikTok…'}
                        </CardTitle>
                        <span className="inline-flex items-center rounded-full bg-blue-500/10 px-2.5 py-0.5 text-xs font-medium text-blue-700 ring-1 ring-blue-500/20 ring-inset dark:text-blue-400">
                            In progress
                        </span>
                    </div>
                    <CardDescription className="pt-1">
                        It may take a few minutes for your video to finish
                        processing and appear on your TikTok profile. This page
                        will update automatically.
                    </CardDescription>
                </CardHeader>
                <CardContent className="space-y-3">
                    <div className="grid grid-cols-2 gap-2">
                        <div
                            className={cn(
                                'flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-medium',
                                isProcessing
                                    ? 'border-emerald-500/25 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                                    : 'border-blue-500/25 bg-blue-500/10 text-blue-700 dark:text-blue-400',
                            )}
                        >
                            {isProcessing ? (
                                <CheckCircle2 className="size-3.5 shrink-0" />
                            ) : (
                                <Loader2 className="size-3.5 shrink-0 animate-spin" />
                            )}
                            1. Upload video
                        </div>
                        <div
                            className={cn(
                                'flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-medium',
                                isProcessing
                                    ? 'border-blue-500/25 bg-blue-500/10 text-blue-700 dark:text-blue-400'
                                    : 'border-border/70 bg-muted/30 text-muted-foreground',
                            )}
                        >
                            {isProcessing ? (
                                <Loader2 className="size-3.5 shrink-0 animate-spin" />
                            ) : (
                                <span className="size-1.5 rounded-full bg-muted-foreground/50" />
                            )}
                            2. TikTok processing
                        </div>
                    </div>

                    {pollStalled && (
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-amber-500/10 px-3 py-2 text-xs text-amber-700 ring-1 ring-amber-500/20 ring-inset dark:text-amber-400">
                            <span>
                                Status checks paused after a connection hiccup.
                            </span>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={retryPoll}
                                className="h-7 gap-1 px-2.5 text-xs"
                            >
                                <RefreshCw className="size-3" />
                                Check status
                            </Button>
                        </div>
                    )}
                </CardContent>
            </Card>
        );
    }

    if (status === 'failed') {
        return (
            <Card className="overflow-hidden rounded-2xl">
                <CardHeader className="pb-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <span className="flex size-7 items-center justify-center rounded-lg bg-rose-500/10 text-rose-600 ring-1 ring-rose-500/20 ring-inset dark:text-rose-400">
                                <XCircle className="size-4" />
                            </span>
                            TikTok posting failed
                        </CardTitle>
                        <span className="inline-flex items-center rounded-full bg-rose-500/10 px-2.5 py-0.5 text-xs font-medium text-rose-700 ring-1 ring-rose-500/20 ring-inset dark:text-rose-400">
                            Failed
                        </span>
                    </div>
                    <CardDescription className="pt-1">
                        TikTok could not publish this video. Check your TikTok
                        app to make sure it was not posted, then try again.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={reset}
                        className="gap-1.5"
                    >
                        <RefreshCw className="size-3.5" />
                        Try again
                    </Button>
                </CardContent>
            </Card>
        );
    }

    return (
        <Card className="overflow-hidden rounded-2xl">
            <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <span className="flex size-7 items-center justify-center rounded-lg bg-muted text-foreground ring-1 ring-border">
                            <TikTokIcon className="size-3.5" />
                        </span>
                        Post to TikTok
                    </CardTitle>
                    <span className="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary ring-1 ring-primary/20 ring-inset">
                        Direct post
                    </span>
                </div>
                <CardDescription className="pt-1">
                    Review the details below, then post your video directly to
                    TikTok. Your entry will be marked as live once it is
                    published.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <TikTokPostForm
                    entryId={entry.id}
                    videoUrl={entry.video_full_url ?? null}
                    initialCaption={entry.caption ?? ''}
                    posting={posting}
                    error={error}
                    onSubmit={post}
                />
            </CardContent>
        </Card>
    );
}
