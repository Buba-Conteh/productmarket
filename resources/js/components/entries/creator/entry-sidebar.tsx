import {
    Calendar,
    CalendarClock,
    CheckCircle2,
    ExternalLink,
    Eye,
    Globe,
    MessageCircle,
    ShieldCheck,
    Wallet,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatCompactNumber, formatUsd } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Entry, EntryPayout, EntryPlatform } from '@/types';

type Props = {
    entry: Entry;
};

function formatDate(date: string | null): string {
    if (!date) {
        return '—';
    }

    return new Date(date).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

function payoutStatusStyle(status: EntryPayout['status']): string {
    switch (status) {
        case 'paid':
            return 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-400';
        case 'processing':
            return 'bg-blue-500/10 text-blue-700 ring-blue-500/20 dark:text-blue-400';
        case 'failed':
            return 'bg-rose-500/10 text-rose-700 ring-rose-500/20 dark:text-rose-400';
        default:
            return 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-400';
    }
}

function platformStatusChip(platform: EntryPlatform): {
    label: string;
    tone: string;
} | null {
    const status = platform.pivot?.publish_status;

    if (status === 'published' || platform.pivot?.posted_url) {
        return {
            label: 'Posted',
            tone: 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-400',
        };
    }

    if (status === 'pending' || status === 'processing') {
        return {
            label: status === 'pending' ? 'Uploading' : 'Processing',
            tone: 'bg-blue-500/10 text-blue-700 ring-blue-500/20 dark:text-blue-400',
        };
    }

    if (status === 'failed') {
        return {
            label: 'Failed',
            tone: 'bg-rose-500/10 text-rose-700 ring-rose-500/20 dark:text-rose-400',
        };
    }

    return null;
}

/**
 * Right-hand sidebar for the creator entry detail page: platforms & verified
 * metrics, key dates/details, payouts, and edit request history.
 */
export function EntrySidebar({ entry }: Props) {
    const earningEndsAt =
        entry.campaign?.status === 'closed'
            ? (entry.campaign.ripple_details?.earning_ends_at ?? null)
            : null;

    return (
        <div className="space-y-4 lg:sticky lg:top-6">
            {/* Platforms & reach */}
            {entry.platforms && entry.platforms.length > 0 && (
                <Card className="rounded-2xl">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-sm font-semibold">
                            Platforms
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2.5">
                        {entry.platforms.map((p) => {
                            const chip = platformStatusChip(p);
                            const views = p.pivot?.verified_view_count ?? 0;
                            const comments = p.pivot?.comment_count ?? 0;

                            return (
                                <div
                                    key={p.id}
                                    className="rounded-xl border border-border/70 bg-muted/25 px-3 py-2.5"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-sm font-medium">
                                            {p.name}
                                        </span>
                                        <div className="flex items-center gap-2">
                                            {chip && (
                                                <span
                                                    className={cn(
                                                        'inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset',
                                                        chip.tone,
                                                    )}
                                                >
                                                    {chip.label}
                                                </span>
                                            )}
                                            {p.pivot?.posted_url && (
                                                <a
                                                    href={p.pivot.posted_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                                >
                                                    View
                                                    <ExternalLink className="size-3" />
                                                </a>
                                            )}
                                        </div>
                                    </div>

                                    {(views > 0 || comments > 0) && (
                                        <div className="mt-2 flex items-center gap-4 border-t border-border/60 pt-2 text-xs text-muted-foreground tabular-nums">
                                            <span className="flex items-center gap-1 font-medium text-foreground">
                                                <Eye className="size-3.5 text-muted-foreground" />
                                                {formatCompactNumber(views)}{' '}
                                                views
                                            </span>
                                            {comments > 0 && (
                                                <span className="flex items-center gap-1">
                                                    <MessageCircle className="size-3.5" />
                                                    {formatCompactNumber(
                                                        comments,
                                                    )}
                                                </span>
                                            )}
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </CardContent>
                </Card>
            )}

            {/* Timeline & details */}
            <Card className="rounded-2xl">
                <CardHeader className="pb-3">
                    <CardTitle className="text-sm font-semibold">
                        Details
                    </CardTitle>
                </CardHeader>
                <CardContent className="space-y-3 text-sm">
                    <div className="flex items-center justify-between gap-2">
                        <span className="flex items-center gap-2 text-muted-foreground">
                            <Calendar className="size-3.5" />
                            Submitted
                        </span>
                        <span className="font-medium tabular-nums">
                            {formatDate(entry.submitted_at)}
                        </span>
                    </div>

                    {entry.approved_at && (
                        <div className="flex items-center justify-between gap-2">
                            <span className="flex items-center gap-2 text-muted-foreground">
                                <CheckCircle2 className="size-3.5" />
                                Approved
                            </span>
                            <span className="font-medium tabular-nums">
                                {formatDate(entry.approved_at)}
                            </span>
                        </div>
                    )}

                    {entry.live_at && (
                        <div className="flex items-center justify-between gap-2">
                            <span className="flex items-center gap-2 text-muted-foreground">
                                <Globe className="size-3.5" />
                                Live since
                            </span>
                            <span className="font-medium tabular-nums">
                                {formatDate(entry.live_at)}
                            </span>
                        </div>
                    )}

                    {earningEndsAt && (
                        <div className="flex items-center justify-between gap-2">
                            <span className="flex items-center gap-2 text-muted-foreground">
                                <CalendarClock className="size-3.5" />
                                Last earning day
                            </span>
                            <span className="font-medium tabular-nums">
                                {formatDate(earningEndsAt)}
                            </span>
                        </div>
                    )}

                    {entry.rights_transferred_at && (
                        <div className="flex items-center justify-between gap-2 border-t border-border/70 pt-3">
                            <span className="flex items-center gap-2 text-muted-foreground">
                                <ShieldCheck className="size-3.5" />
                                Usage rights
                            </span>
                            <span className="text-xs font-medium text-emerald-700 dark:text-emerald-400">
                                Transferred
                            </span>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Payouts */}
            {entry.payouts && entry.payouts.length > 0 && (
                <Card className="rounded-2xl">
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-sm font-semibold">
                            <Wallet className="size-4 text-muted-foreground" />
                            Payouts
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-2.5">
                        {entry.payouts.map((payout) => (
                            <div
                                key={payout.id}
                                className="flex items-center justify-between gap-2 rounded-xl border border-border/70 bg-muted/25 px-3 py-2 text-sm"
                            >
                                <span className="text-muted-foreground capitalize">
                                    {payout.payout_type.replace(/_/g, ' ')}
                                </span>
                                <div className="flex items-center gap-2">
                                    <span className="font-semibold tabular-nums">
                                        {formatUsd(payout.net_amount)}
                                    </span>
                                    <span
                                        className={cn(
                                            'inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium capitalize ring-1 ring-inset',
                                            payoutStatusStyle(payout.status),
                                        )}
                                    >
                                        {payout.status}
                                    </span>
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            )}

            {/* Edit request history */}
            {entry.edit_requests && entry.edit_requests.length > 0 && (
                <Card className="rounded-2xl">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-sm font-semibold">
                            Edit requests
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {entry.edit_requests.map((er) => (
                            <div
                                key={er.id}
                                className="space-y-1.5 rounded-xl border border-border/70 bg-muted/25 p-3 text-sm"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        {formatDate(er.created_at)}
                                    </span>
                                    <Badge
                                        variant="outline"
                                        className="text-[11px] capitalize"
                                    >
                                        {er.status}
                                    </Badge>
                                </div>
                                <p className="text-xs leading-relaxed text-foreground">
                                    {er.notes}
                                </p>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            )}
        </div>
    );
}
