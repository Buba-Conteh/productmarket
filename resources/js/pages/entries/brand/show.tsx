import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    Calendar,
    CheckCircle2,
    DollarSign,
    ExternalLink,
    Eye,
    FileEdit,
    FileVideo,
    Globe,
    MessageCircle,
    ShieldCheck,
    Trophy,
    User,
    Users,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { EntryStatusBadge } from '@/components/entries/entry-status-badge';
import { VideoOwnershipCard } from '@/components/entries/video-ownership-card';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import type { Campaign, Entry } from '@/types';

type Props = {
    campaign: Campaign;
    entry: Entry;
};

function formatDate(date: string | null): string {
    if (!date) {
        return '-';
    }

    return new Date(date).toLocaleDateString('en-US', {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });
}

function formatCurrency(value: string | number | null | undefined): string {
    if (value === null || value === undefined) {
        return '$0';
    }

    return `$${Number(value).toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
}

export default function BrandEntryShow({ campaign, entry }: Props) {
    const { props } = usePage();
    const flash = (props as { flash?: { success?: string; error?: string } })
        .flash;

    const [rejectionReason, setRejectionReason] = useState('');
    const [editNotes, setEditNotes] = useState('');
    const [acceptedBid, setAcceptedBid] = useState(
        entry.pitch_details?.proposed_bid ?? '',
    );
    const [processing, setProcessing] = useState(false);
    const [rejectOpen, setRejectOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);

    const basePath = `/campaigns/${campaign.id}/entries/${entry.id}`;

    function approveEntry() {
        if (
            !confirm(
                campaign.type === 'contest'
                    ? 'Select this entry as the winner? All other entries will be marked as not selected.'
                    : 'Approve this entry?',
            )
        ) {
            return;
        }

        setProcessing(true);
        const route =
            campaign.type === 'contest'
                ? `${basePath}/select-winner`
                : campaign.type === 'ripple'
                  ? `${basePath}/approve-ripple`
                  : `${basePath}/approve-pitch`;

        const data =
            campaign.type === 'pitch' ? { accepted_bid: acceptedBid } : {};

        router.post(route, data, {
            onFinish: () => setProcessing(false),
        });
    }

    function confirmLive() {
        if (!confirm('Confirm that this creator has posted their content?')) {
            return;
        }

        setProcessing(true);
        router.post(
            `${basePath}/confirm-live`,
            {},
            {
                onFinish: () => setProcessing(false),
            },
        );
    }

    function rejectEntry() {
        if (!rejectionReason.trim()) {
            return;
        }

        setProcessing(true);
        router.post(
            `${basePath}/reject`,
            { rejection_reason: rejectionReason },
            {
                onFinish: () => {
                    setProcessing(false);
                    setRejectOpen(false);
                },
            },
        );
    }

    function requestEdit() {
        if (!editNotes.trim()) {
            return;
        }

        setProcessing(true);
        router.post(
            `${basePath}/request-edit`,
            { notes: editNotes },
            {
                onFinish: () => {
                    setProcessing(false);
                    setEditOpen(false);
                },
            },
        );
    }

    const isPending = entry.status === 'pending_review';
    const isLive = entry.status === 'live';
    // Posting pays a pitch automatically; confirming is only for unpaid ones.
    const pitchPaid =
        entry.payouts?.some((p) => p.payout_type === 'pitch_payment') ?? false;
    const errors = (props as { errors?: Record<string, string> }).errors ?? {};

    return (
        <>
            <Head
                title={`Entry by ${entry.creator?.user?.name ?? 'Creator'}`}
            />

            <div className="mx-auto max-w-4xl px-4 py-6">
                {flash?.success && (
                    <div className="mb-4 flex items-center gap-2 rounded-lg bg-green-50 p-3 text-sm text-green-700">
                        <CheckCircle2 className="size-4 shrink-0" />
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div className="mb-4 flex items-center gap-2 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                        <AlertCircle className="size-4 shrink-0" />
                        {flash.error}
                    </div>
                )}

                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="mb-4 gap-1"
                >
                    <Link href={`/campaigns/${campaign.id}/entries`}>
                        <ArrowLeft className="size-4" />
                        All entries
                    </Link>
                </Button>

                {/* Header */}
                <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div className="min-w-0 space-y-2">
                        <div className="flex items-center gap-3">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-full bg-muted">
                                <User className="size-5 text-muted-foreground" />
                            </div>
                            <div className="min-w-0">
                                <h1 className="truncate text-xl font-semibold">
                                    {entry.creator?.user?.name ??
                                        entry.creator?.display_name ??
                                        'Creator'}
                                </h1>
                                {entry.creator?.niches &&
                                    entry.creator.niches.length > 0 && (
                                        <p className="truncate text-sm text-muted-foreground">
                                            {entry.creator.niches
                                                .map((n) => n.name)
                                                .join(', ')}
                                        </p>
                                    )}
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" className="capitalize">
                                {entry.type}
                            </Badge>
                            <EntryStatusBadge status={entry.status} />
                        </div>
                    </div>

                    {/* Action buttons */}
                    {isPending && (
                        <div className="flex flex-wrap gap-2 sm:shrink-0">
                            {/* Edit request dialog */}
                            <Dialog open={editOpen} onOpenChange={setEditOpen}>
                                <DialogTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="gap-1"
                                    >
                                        <FileEdit className="size-4" />
                                        Request edit
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>
                                            Request changes
                                        </DialogTitle>
                                        <DialogDescription>
                                            The creator will be asked to revise
                                            and resubmit.
                                        </DialogDescription>
                                    </DialogHeader>
                                    <div className="space-y-2">
                                        <Label>Notes for the creator</Label>
                                        <Textarea
                                            value={editNotes}
                                            onChange={(e) =>
                                                setEditNotes(e.target.value)
                                            }
                                            placeholder="Describe what needs to change..."
                                            rows={4}
                                        />
                                    </div>
                                    <DialogFooter>
                                        <Button
                                            variant="outline"
                                            onClick={() => setEditOpen(false)}
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            onClick={requestEdit}
                                            disabled={
                                                processing || !editNotes.trim()
                                            }
                                        >
                                            {processing
                                                ? 'Sending...'
                                                : 'Send request'}
                                        </Button>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>

                            {/* Reject dialog */}
                            <Dialog
                                open={rejectOpen}
                                onOpenChange={setRejectOpen}
                            >
                                <DialogTrigger asChild>
                                    <Button
                                        variant="destructive"
                                        size="sm"
                                        className="gap-1"
                                    >
                                        <XCircle className="size-4" />
                                        Reject
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>Reject entry</DialogTitle>
                                        <DialogDescription>
                                            Please provide a reason for the
                                            rejection.
                                        </DialogDescription>
                                    </DialogHeader>
                                    <div className="space-y-2">
                                        <Label>Reason</Label>
                                        <Textarea
                                            value={rejectionReason}
                                            onChange={(e) =>
                                                setRejectionReason(
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Why is this entry being rejected?"
                                            rows={3}
                                        />
                                    </div>
                                    <DialogFooter>
                                        <Button
                                            variant="outline"
                                            onClick={() => setRejectOpen(false)}
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            variant="destructive"
                                            onClick={rejectEntry}
                                            disabled={
                                                processing ||
                                                !rejectionReason.trim()
                                            }
                                        >
                                            {processing
                                                ? 'Rejecting...'
                                                : 'Reject'}
                                        </Button>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>

                            {/* Approve button */}
                            <Button
                                size="sm"
                                className="gap-1"
                                onClick={approveEntry}
                                disabled={processing}
                            >
                                {campaign.type === 'contest' ? (
                                    <>
                                        <Trophy className="size-4" />
                                        Select winner
                                    </>
                                ) : (
                                    <>
                                        <CheckCircle2 className="size-4" />
                                        Approve
                                    </>
                                )}
                            </Button>
                        </div>
                    )}

                    {/* Pitch: confirm live (only if not paid yet) */}
                    {campaign.type === 'pitch' && isLive && !pitchPaid && (
                        <Button
                            size="sm"
                            className="gap-1"
                            onClick={confirmLive}
                            disabled={processing}
                        >
                            <CheckCircle2 className="size-4" />
                            {processing
                                ? 'Confirming...'
                                : 'Confirm post & pay'}
                        </Button>
                    )}
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        {/* Video content */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <FileVideo className="size-4" />
                                    Submitted content
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {entry.video_full_url && (
                                    <video
                                        src={entry.video_full_url}
                                        controls
                                        className="aspect-video w-full rounded-lg bg-black"
                                    />
                                )}
                                {entry.video_duration_sec && (
                                    <div className="text-sm">
                                        <span className="text-muted-foreground">
                                            Duration:{' '}
                                        </span>
                                        {entry.video_duration_sec}s
                                    </div>
                                )}
                                {entry.caption && (
                                    <div>
                                        <span className="text-sm text-muted-foreground">
                                            Caption
                                        </span>
                                        <p className="mt-1 text-sm">
                                            {entry.caption}
                                        </p>
                                    </div>
                                )}
                                {entry.tags && entry.tags.length > 0 && (
                                    <div className="flex flex-wrap gap-1">
                                        {entry.tags.map((t, i) => (
                                            <Badge
                                                key={i}
                                                variant="secondary"
                                                className="text-xs"
                                            >
                                                {t}
                                            </Badge>
                                        ))}
                                    </div>
                                )}
                                {entry.content_type && (
                                    <div className="text-sm">
                                        <span className="text-muted-foreground">
                                            Content type:{' '}
                                        </span>
                                        {entry.content_type.name}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Pitch details with bid acceptance */}
                        {entry.type === 'pitch' && entry.pitch_details && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <DollarSign className="size-4" />
                                        Bid details
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground">
                                            Proposed bid
                                        </span>
                                        <span className="font-semibold text-green-600">
                                            {formatCurrency(
                                                entry.pitch_details
                                                    .proposed_bid,
                                            )}
                                        </span>
                                    </div>
                                    {entry.pitch_details.accepted_bid && (
                                        <div className="flex justify-between text-sm">
                                            <span className="text-muted-foreground">
                                                Accepted bid
                                            </span>
                                            <span className="font-semibold">
                                                {formatCurrency(
                                                    entry.pitch_details
                                                        .accepted_bid,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                    {entry.pitch_details.pitch && (
                                        <div>
                                            <span className="text-sm text-muted-foreground">
                                                Creator's pitch
                                            </span>
                                            <p className="mt-1 text-sm">
                                                {entry.pitch_details.pitch}
                                            </p>
                                        </div>
                                    )}

                                    {/* Bid negotiation for pending entries */}
                                    {isPending && (
                                        <>
                                            <Separator />
                                            <div className="space-y-2">
                                                <Label>
                                                    Accept at amount ($)
                                                </Label>
                                                <Input
                                                    type="number"
                                                    value={acceptedBid}
                                                    onChange={(e) =>
                                                        setAcceptedBid(
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Leave blank to accept proposed bid"
                                                />
                                                <InputError
                                                    message={
                                                        errors.accepted_bid
                                                    }
                                                />
                                                <p className="text-xs text-muted-foreground">
                                                    Modify to counter-offer, or
                                                    leave as-is to accept the
                                                    proposed bid.
                                                </p>
                                            </div>
                                        </>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {/* Ripple earnings */}
                        {entry.ripple_earnings &&
                            entry.ripple_earnings.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base">
                                            Ripple earnings
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <div className="space-y-2">
                                            {entry.ripple_earnings.map(
                                                (earning) => (
                                                    <div
                                                        key={earning.id}
                                                        className="flex items-center justify-between text-sm"
                                                    >
                                                        <span className="text-muted-foreground">
                                                            {earning.type ===
                                                            'initial_fee'
                                                                ? 'Initial fee'
                                                                : `Milestone #${earning.milestone_number}`}
                                                        </span>
                                                        <span className="font-medium">
                                                            {formatCurrency(
                                                                earning.amount,
                                                            )}
                                                        </span>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    </CardContent>
                                </Card>
                            )}

                        {/* Edit request history */}
                        {entry.edit_requests &&
                            entry.edit_requests.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base">
                                            Edit request history
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        {entry.edit_requests.map((er) => (
                                            <div
                                                key={er.id}
                                                className="rounded-lg border p-3"
                                            >
                                                <div className="flex items-center justify-between text-xs">
                                                    <span className="text-muted-foreground">
                                                        {formatDate(
                                                            er.created_at,
                                                        )}
                                                    </span>
                                                    <Badge
                                                        variant="outline"
                                                        className="capitalize"
                                                    >
                                                        {er.status}
                                                    </Badge>
                                                </div>
                                                <p className="mt-1 text-sm">
                                                    {er.notes}
                                                </p>
                                                {er.requested_by && (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        by{' '}
                                                        {er.requested_by.name}
                                                    </p>
                                                )}
                                            </div>
                                        ))}
                                    </CardContent>
                                </Card>
                            )}
                    </div>

                    {/* Sidebar */}
                    <div className="space-y-4">
                        <VideoOwnershipCard campaign={campaign} entry={entry} />

                        {/* Creator info */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">
                                    Creator
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <div className="text-sm font-medium">
                                    {entry.creator?.user?.name ??
                                        entry.creator?.display_name}
                                </div>
                                {entry.creator?.bio && (
                                    <p className="line-clamp-3 text-xs text-muted-foreground">
                                        {entry.creator.bio}
                                    </p>
                                )}
                                {entry.creator?.niches &&
                                    entry.creator.niches.length > 0 && (
                                        <div className="flex flex-wrap gap-1">
                                            {entry.creator.niches.map((n) => (
                                                <Badge
                                                    key={n.id}
                                                    variant="secondary"
                                                    className="text-xs"
                                                >
                                                    {n.name}
                                                </Badge>
                                            ))}
                                        </div>
                                    )}
                                {entry.creator?.user?.social_accounts &&
                                    entry.creator.user.social_accounts.length >
                                        0 && (
                                        <div className="space-y-2 border-t pt-2">
                                            {entry.creator.user.social_accounts.map(
                                                (acc, i) => (
                                                    <div
                                                        key={i}
                                                        className="flex items-center justify-between text-xs"
                                                    >
                                                        <div className="flex items-center gap-1.5 text-muted-foreground">
                                                            <span className="capitalize">
                                                                {
                                                                    acc.platform
                                                                        .name
                                                                }
                                                            </span>
                                                            <span className="font-medium text-foreground">
                                                                @{acc.handle}
                                                            </span>
                                                        </div>
                                                        <div className="flex items-center gap-1 text-muted-foreground">
                                                            <Users className="size-3" />
                                                            <span>
                                                                {acc.follower_count.toLocaleString()}
                                                            </span>
                                                        </div>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    )}
                            </CardContent>
                        </Card>

                        {/* Timeline */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">
                                    Timeline
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <div className="flex items-center justify-between text-sm">
                                    <span className="flex items-center gap-2 text-muted-foreground">
                                        <Calendar className="size-4" />
                                        Submitted
                                    </span>
                                    <span className="font-medium">
                                        {formatDate(entry.submitted_at)}
                                    </span>
                                </div>
                                {entry.approved_at && (
                                    <div className="flex items-center justify-between text-sm">
                                        <span className="flex items-center gap-2 text-muted-foreground">
                                            <CheckCircle2 className="size-4" />
                                            Approved
                                        </span>
                                        <span className="font-medium">
                                            {formatDate(entry.approved_at)}
                                        </span>
                                    </div>
                                )}
                                {entry.live_at && (
                                    <div className="flex items-center justify-between text-sm">
                                        <span className="flex items-center gap-2 text-muted-foreground">
                                            <Globe className="size-4" />
                                            Live
                                        </span>
                                        <span className="font-medium">
                                            {formatDate(entry.live_at)}
                                        </span>
                                    </div>
                                )}
                                {entry.status === 'rejected' && (
                                    <div className="flex items-center justify-between text-sm">
                                        <span className="flex items-center gap-2 text-red-600">
                                            <XCircle className="size-4" />
                                            Rejected
                                        </span>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Platforms & video metrics */}
                        {entry.platforms && entry.platforms.length > 0 && (
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">
                                        Video metrics
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {entry.platforms.map((p) => (
                                        <div key={p.id} className="space-y-1.5">
                                            <div className="flex items-center justify-between text-sm">
                                                <span className="font-medium">
                                                    {p.name}
                                                </span>
                                                {p.pivot?.posted_url && (
                                                    <a
                                                        href={
                                                            p.pivot.posted_url
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="flex items-center gap-1 text-xs text-primary hover:underline"
                                                    >
                                                        View post
                                                        <ExternalLink className="size-3" />
                                                    </a>
                                                )}
                                            </div>
                                            <div className="flex gap-4 text-sm">
                                                <span className="flex items-center gap-1 text-muted-foreground">
                                                    <Eye className="size-3.5" />
                                                    {p.pivot
                                                        ?.verified_view_count
                                                        ? Number(
                                                              p.pivot
                                                                  .verified_view_count,
                                                          ).toLocaleString()
                                                        : '—'}{' '}
                                                    views
                                                </span>
                                                <span className="flex items-center gap-1 text-muted-foreground">
                                                    <MessageCircle className="size-3.5" />
                                                    {p.pivot?.comment_count
                                                        ? Number(
                                                              p.pivot
                                                                  .comment_count,
                                                          ).toLocaleString()
                                                        : '—'}{' '}
                                                    comments
                                                </span>
                                            </div>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        {/* Content rights */}
                        {entry.status === 'live' && (
                            <Card className="border-blue-200 bg-blue-50/40 dark:border-blue-900/50 dark:bg-blue-950/20">
                                <CardHeader className="pb-2">
                                    <CardTitle className="flex items-center gap-2 text-sm text-blue-800 dark:text-blue-300">
                                        <ShieldCheck className="size-4" />
                                        Content rights
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-xs text-blue-700 dark:text-blue-400">
                                        By accepting this campaign, the creator
                                        grants your brand a perpetual,
                                        royalty-free licence to use, repurpose,
                                        and distribute this content across all
                                        marketing channels.
                                    </p>
                                </CardContent>
                            </Card>
                        )}

                        {/* Payouts */}
                        {entry.payouts && entry.payouts.length > 0 && (
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">
                                        Payouts
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-2">
                                    {entry.payouts.map((p) => (
                                        <div
                                            key={p.id}
                                            className="flex items-center justify-between text-sm"
                                        >
                                            <span className="text-muted-foreground capitalize">
                                                {p.payout_type.replace(
                                                    /_/g,
                                                    ' ',
                                                )}
                                            </span>
                                            <div className="text-right">
                                                <span className="font-medium">
                                                    {formatCurrency(
                                                        p.gross_amount,
                                                    )}
                                                </span>
                                                <Badge
                                                    variant="outline"
                                                    className="ml-2 text-xs capitalize"
                                                >
                                                    {p.status}
                                                </Badge>
                                            </div>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

BrandEntryShow.layout = {
    breadcrumbs: [
        { title: 'Campaigns', href: '/campaigns' },
        { title: 'Entry', href: '#' },
    ],
};
