import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    DollarSign,
    Eye,
    Globe,
    MessageCircle,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import { EntryContentCard } from '@/components/entries/creator/entry-content-card';
import { EntryLifecycleStepper } from '@/components/entries/creator/entry-lifecycle-stepper';
import { EntrySidebar } from '@/components/entries/creator/entry-sidebar';
import { EntryStatusBanner } from '@/components/entries/creator/entry-status-banner';
import { ManualPublishCard } from '@/components/entries/creator/manual-publish-card';
import { EntryStatusBadge } from '@/components/entries/entry-status-badge';
import { TikTokPostingCard } from '@/components/entries/tiktok/tiktok-posting-card';
import { FlashAlert } from '@/components/shared/flash-alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatCompactNumber, formatUsd } from '@/lib/format';
import type { Entry } from '@/types';

type Props = {
    entry: Entry;
};

export default function CreatorEntryShow({ entry }: Props) {
    const canMarkLive = entry.status === 'approved' || entry.status === 'won';

    // TikTok posting helpers
    const tiktokPlatform = entry.platforms?.find((p) => p.slug === 'tiktok');
    const tiktokAccount = entry.creator?.user?.social_accounts?.find(
        (sa) => sa.platform.slug === 'tiktok',
    );
    const hasTikTokPostingScope =
        tiktokAccount?.scopes?.includes('video.publish') ?? false;
    // Keep the card after the entry goes live so the creator still sees the
    // TikTok confirmation and link.
    const showTikTokCard =
        tiktokPlatform !== undefined &&
        (canMarkLive || tiktokPlatform.pivot?.publish_status === 'published');
    const nonTiktokPlatforms =
        entry.platforms?.filter((p) => p.slug !== 'tiktok') ?? [];
    const showManualPublish = canMarkLive && nonTiktokPlatforms.length > 0;

    // Live performance summary metrics
    const totalViews =
        entry.platforms?.reduce(
            (sum, p) => sum + (p.pivot?.verified_view_count ?? 0),
            0,
        ) ?? 0;
    const totalComments =
        entry.platforms?.reduce(
            (sum, p) => sum + (p.pivot?.comment_count ?? 0),
            0,
        ) ?? 0;
    const totalPayouts =
        entry.payouts?.reduce((sum, p) => sum + Number(p.net_amount), 0) ?? 0;
    const postedPlatformCount =
        entry.platforms?.filter(
            (p) =>
                Boolean(p.pivot?.posted_url) ||
                p.pivot?.publish_status === 'published',
        ).length ?? 0;
    const totalPlatformCount = entry.platforms?.length ?? 0;

    const publishingSection = (
        <>
            {showTikTokCard && (
                <TikTokPostingCard
                    entry={entry}
                    tiktokPlatformId={tiktokPlatform!.id}
                    hasPostingScope={hasTikTokPostingScope}
                    initialStatus={
                        tiktokPlatform!.pivot?.publish_status ?? null
                    }
                    initialPostedUrl={tiktokPlatform!.pivot?.posted_url ?? null}
                />
            )}

            {showManualPublish && (
                <ManualPublishCard
                    entry={entry}
                    platforms={nonTiktokPlatforms}
                />
            )}
        </>
    );

    return (
        <>
            <Head title={`Entry — ${entry.campaign?.title ?? 'Entry'}`} />

            <div className="mx-auto max-w-5xl px-4 py-6">
                <FlashAlert />

                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="mb-4 -ml-2 gap-1.5 text-muted-foreground hover:text-foreground"
                >
                    <Link href="/entries">
                        <ArrowLeft className="size-4" />
                        My Entries
                    </Link>
                </Button>

                {/* Page header */}
                <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div className="min-w-0 space-y-2">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {entry.campaign?.title ?? 'Entry'}
                        </h1>
                        <div className="flex flex-wrap items-center gap-2">
                            <EntryStatusBadge status={entry.status} size="md" />
                            <Badge variant="outline" className="capitalize">
                                {entry.type}
                            </Badge>
                            {entry.campaign?.brand && (
                                <span className="text-sm text-muted-foreground">
                                    by{' '}
                                    <span className="font-medium text-foreground">
                                        {entry.campaign.brand.company_name}
                                    </span>
                                </span>
                            )}
                        </div>
                    </div>

                    {entry.status === 'draft' && (
                        <div className="flex shrink-0 gap-2">
                            <Button size="sm" asChild>
                                <Link
                                    href={`/discover/${entry.campaign_id}/entry`}
                                >
                                    Continue editing
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                {/* Lifecycle stepper */}
                <EntryLifecycleStepper entry={entry} />

                {/* Status notices (edit request, rejection, win) */}
                <EntryStatusBanner entry={entry} />

                {/* Live performance summary strip */}
                {entry.status === 'live' && (
                    <div className="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-border/80 bg-border sm:grid-cols-4">
                        <div className="flex flex-col gap-1 bg-card p-4">
                            <span className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                <Eye className="size-3.5" />
                                Verified views
                            </span>
                            <span className="text-xl font-semibold tracking-tight tabular-nums">
                                {formatCompactNumber(totalViews)}
                            </span>
                        </div>
                        <div className="flex flex-col gap-1 bg-card p-4">
                            <span className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                <MessageCircle className="size-3.5" />
                                Comments
                            </span>
                            <span className="text-xl font-semibold tracking-tight tabular-nums">
                                {formatCompactNumber(totalComments)}
                            </span>
                        </div>
                        <div className="flex flex-col gap-1 bg-card p-4">
                            <span className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                <Wallet className="size-3.5" />
                                Payouts
                            </span>
                            <span className="text-xl font-semibold tracking-tight tabular-nums">
                                {formatUsd(totalPayouts)}
                            </span>
                        </div>
                        <div className="flex flex-col gap-1 bg-card p-4">
                            <span className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                <Globe className="size-3.5" />
                                Platforms posted
                            </span>
                            <span className="text-xl font-semibold tracking-tight tabular-nums">
                                {postedPlatformCount}
                                {totalPlatformCount > 0 && (
                                    <span className="text-sm font-normal text-muted-foreground">
                                        {' '}
                                        / {totalPlatformCount}
                                    </span>
                                )}
                            </span>
                        </div>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Main column */}
                    <div className="space-y-6 lg:col-span-8">
                        {/* Surface publishing actions first when ready to go live */}
                        {canMarkLive && publishingSection}

                        <EntryContentCard entry={entry} />

                        {/* Keep TikTok confirmation visible alongside live content */}
                        {!canMarkLive && publishingSection}

                        {/* Pitch details */}
                        {entry.pitch_details && (
                            <Card className="rounded-2xl">
                                <CardHeader className="pb-3">
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <DollarSign className="size-4 text-muted-foreground" />
                                        Pitch details
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="rounded-xl border border-border/70 bg-muted/25 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                Proposed bid
                                            </p>
                                            <p className="mt-0.5 text-lg font-semibold tabular-nums">
                                                {formatUsd(
                                                    entry.pitch_details
                                                        .proposed_bid,
                                                )}
                                            </p>
                                        </div>
                                        {entry.pitch_details.accepted_bid && (
                                            <div className="rounded-xl bg-emerald-500/10 p-3 ring-1 ring-emerald-500/20 ring-inset">
                                                <p className="text-xs text-emerald-700 dark:text-emerald-400">
                                                    Accepted bid
                                                </p>
                                                <p className="mt-0.5 text-lg font-semibold text-emerald-700 tabular-nums dark:text-emerald-300">
                                                    {formatUsd(
                                                        entry.pitch_details
                                                            .accepted_bid,
                                                    )}
                                                </p>
                                            </div>
                                        )}
                                    </div>
                                    {entry.pitch_details.pitch && (
                                        <div className="space-y-1">
                                            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                Your pitch
                                            </p>
                                            <p className="text-sm leading-relaxed whitespace-pre-line text-foreground">
                                                {entry.pitch_details.pitch}
                                            </p>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {/* Ripple earnings */}
                        {entry.ripple_earnings &&
                            entry.ripple_earnings.length > 0 && (
                                <Card className="rounded-2xl">
                                    <CardHeader className="pb-3">
                                        <CardTitle className="flex items-center gap-2 text-base">
                                            <TrendingUp className="size-4 text-muted-foreground" />
                                            Ripple earnings
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-2">
                                        {entry.ripple_earnings.map(
                                            (earning) => (
                                                <div
                                                    key={earning.id}
                                                    className="flex items-center justify-between rounded-xl border border-border/70 bg-muted/25 px-3.5 py-2.5 text-sm"
                                                >
                                                    <span className="text-muted-foreground">
                                                        {earning.type ===
                                                        'initial_fee'
                                                            ? 'Initial fee'
                                                            : `Milestone #${earning.milestone_number}`}
                                                    </span>
                                                    <span className="font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                        {formatUsd(
                                                            earning.amount,
                                                        )}
                                                    </span>
                                                </div>
                                            ),
                                        )}
                                    </CardContent>
                                </Card>
                            )}
                    </div>

                    {/* Sticky sidebar */}
                    <div className="lg:col-span-4">
                        <EntrySidebar entry={entry} />
                    </div>
                </div>
            </div>
        </>
    );
}

CreatorEntryShow.layout = {
    breadcrumbs: [
        { title: 'My Entries', href: '/entries' },
        { title: 'Entry Details', href: '#' },
    ],
};
