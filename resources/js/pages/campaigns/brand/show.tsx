import { Head, Link, router, usePage } from '@inertiajs/react';
import DOMPurify from 'dompurify';
import {
    AlertCircle,
    ArrowLeft,
    CheckCircle2,
    ExternalLink,
    Hash,
    Megaphone,
    Package,
    Pencil,
    ShieldCheck,
    TrendingUp,
    Trophy,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { CampaignConfirmDialog } from '@/components/campaigns/campaign-confirm-dialog';
import { CampaignHero } from '@/components/campaigns/campaign-hero';
import type { HeroStat } from '@/components/campaigns/campaign-hero';
import { CampaignInspirationGrid } from '@/components/campaigns/campaign-inspiration-grid';
import { CampaignResourcesList } from '@/components/campaigns/campaign-resources-list';
import { RippleClosingNotice } from '@/components/campaigns/ripple-closing-notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import {
    campaignBudgetSummary,
    formatDateLong,
    formatDeadlineMeta,
} from '@/lib/campaign-format';
import { formatUsd } from '@/lib/format';
import type { Campaign, RippleClosingStage } from '@/types';

type Props = {
    campaign: Campaign;
    /** Days creators keep earning after closing; null when closing has no refund. */
    rippleEarningDays?: number | null;
    /** Null unless a closed Ripple campaign is on its way to a refund. */
    rippleClosingStage?: RippleClosingStage | null;
    /** Why the campaign can't be cancelled or ended right now, if it can't. */
    cancelBlockedReason?: string | null;
};

type LifecycleAction = 'publish' | 'close' | 'cancel' | 'republish';

function buildBrandHeroStats(campaign: Campaign): HeroStat[] {
    const budget = campaignBudgetSummary(campaign);
    const deadline = formatDeadlineMeta(campaign.deadline);

    return [
        {
            label:
                campaign.type === 'contest'
                    ? 'Prize pool'
                    : campaign.type === 'ripple'
                      ? 'Total budget'
                      : 'Budget',
            value: budget.amount,
            sublabel: budget.caption,
        },
        {
            label: 'Entries',
            value: String(campaign.entries_count ?? 0),
            sublabel: campaign.max_creators
                ? `of ${campaign.max_creators} max creators`
                : 'Unlimited creators',
        },
        {
            label: 'Deadline',
            value: deadline.shortLabel,
            sublabel: campaign.deadline
                ? formatDateLong(campaign.deadline)
                : 'No fixed deadline',
            accent:
                deadline.urgent && campaign.status === 'active'
                    ? 'urgent'
                    : 'default',
        },
        {
            label: 'Platform fee',
            value: `${campaign.platform_fee_pct}%`,
            sublabel: campaign.published_at
                ? `Published ${formatDateLong(campaign.published_at)}`
                : 'Not published yet',
        },
    ];
}

export default function BrandCampaignShow({
    campaign,
    rippleEarningDays = null,
    rippleClosingStage = null,
    cancelBlockedReason = null,
}: Props) {
    const { props } = usePage();
    const flash = (props as { flash?: { success?: string; error?: string } })
        .flash;

    const [confirmAction, setConfirmAction] = useState<LifecycleAction | null>(
        null,
    );
    const [processingAction, setProcessingAction] = useState(false);

    function runLifecycleAction() {
        if (!confirmAction) {
            return;
        }

        setProcessingAction(true);
        router.post(
            `/campaigns/${campaign.id}/${confirmAction}`,
            {},
            {
                onFinish: () => {
                    setProcessingAction(false);
                    setConfirmAction(null);
                },
            },
        );
    }

    const confirmCopy: Record<
        LifecycleAction,
        {
            title: string;
            description: string;
            confirmLabel: string;
            variant?: 'default' | 'destructive';
        }
    > = {
        publish: {
            title: 'Publish this campaign?',
            description:
                'Your campaign will go live immediately in the Creator Discover feed and its escrow budget will be funded from your saved payment method.',
            confirmLabel: 'Publish campaign',
        },
        close: {
            title: 'Close campaign to new entries?',
            description:
                rippleEarningDays !== null
                    ? `No new creators can join. Live posts keep earning for ${rippleEarningDays} days, then the campaign ends and your unused budget is refunded. Review any waiting entries before then.`
                    : 'Creators will no longer be able to submit new entries. You can still review existing entries, pick winners, release payouts, or end the campaign to refund any unused escrow budget.',
            confirmLabel: 'Close campaign',
        },
        cancel: {
            title:
                campaign.status === 'closed'
                    ? 'End campaign & refund unused budget?'
                    : 'Cancel this campaign?',
            description:
                'The campaign will stop immediately. Any earned payouts or accepted Pitch commitments remain covered, and the remaining unspent escrow balance will be refunded to your payment method.',
            confirmLabel:
                campaign.status === 'closed'
                    ? 'End & refund escrow'
                    : 'Cancel & refund escrow',
            variant: 'destructive',
        },
        republish: {
            title: 'Republish this campaign?',
            description:
                'The campaign will return to Active status and accept new creator entries again.',
            confirmLabel: 'Republish campaign',
        },
    };

    const escrow = campaign.escrow_transaction;
    const held = Number(escrow?.total_held ?? 0);
    const released = Number(escrow?.total_released ?? 0);
    const refunded = Number(escrow?.total_refunded ?? 0);
    const remaining = Math.max(0, held - released - refunded);
    const releasePct =
        held > 0 ? Math.min(100, Math.round((released / held) * 100)) : 0;

    const heroActions = (
        <>
            {campaign.status !== 'draft' && (
                <Button size="sm" asChild className="gap-1.5">
                    <Link href={`/campaigns/${campaign.id}/entries`}>
                        <Users className="size-3.5" />
                        Review entries ({campaign.entries_count ?? 0})
                    </Link>
                </Button>
            )}
            {campaign.status !== 'draft' && campaign.type === 'pitch' && (
                <Button variant="outline" size="sm" asChild>
                    <Link href={`/campaigns/${campaign.id}/applications`}>
                        Applications
                    </Link>
                </Button>
            )}
            {campaign.status !== 'draft' && campaign.product_policy && (
                <Button variant="outline" size="sm" asChild className="gap-1.5">
                    <Link href={`/campaigns/${campaign.id}/products`}>
                        <Package className="size-3.5" />
                        {campaign.product_policy.fulfillment_method ===
                        'creator_purchases'
                            ? 'Reimbursements'
                            : campaign.product_policy.fulfillment_method ===
                                'either'
                              ? 'Products'
                              : 'Shipments'}
                    </Link>
                </Button>
            )}
            {(campaign.status === 'draft' ||
                campaign.status === 'active' ||
                campaign.status === 'closed') && (
                <Button variant="outline" size="sm" asChild className="gap-1.5">
                    <Link href={`/campaigns/${campaign.id}/edit`}>
                        <Pencil className="size-3.5" />
                        {campaign.status === 'draft' ? 'Edit draft' : 'Edit'}
                    </Link>
                </Button>
            )}
            {campaign.status === 'draft' && (
                <Button size="sm" onClick={() => setConfirmAction('publish')}>
                    Publish
                </Button>
            )}
            {campaign.status === 'active' && (
                <>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setConfirmAction('close')}
                    >
                        Close
                    </Button>
                    {!cancelBlockedReason && (
                        <Button
                            variant="destructive"
                            size="sm"
                            onClick={() => setConfirmAction('cancel')}
                        >
                            Cancel
                        </Button>
                    )}
                </>
            )}
            {(campaign.status === 'closed' ||
                campaign.status === 'cancelled') && (
                <Button size="sm" onClick={() => setConfirmAction('republish')}>
                    Republish
                </Button>
            )}
            {campaign.status === 'closed' && !cancelBlockedReason && (
                <Button
                    variant="destructive"
                    size="sm"
                    onClick={() => setConfirmAction('cancel')}
                >
                    End &amp; refund
                </Button>
            )}
        </>
    );

    return (
        <>
            <Head title={campaign.title} />

            <div className="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6">
                {/* Flash messages */}
                {flash?.success && (
                    <div className="flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <CheckCircle2 className="size-4 shrink-0" />
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div className="flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300">
                        <AlertCircle className="size-4 shrink-0" />
                        {flash.error}
                    </div>
                )}

                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="-ml-2 gap-1.5"
                >
                    <Link href="/campaigns">
                        <ArrowLeft className="size-4" />
                        All campaigns
                    </Link>
                </Button>

                <RippleClosingNotice
                    campaign={campaign}
                    stage={rippleClosingStage}
                />

                {campaign.type === 'contest' && cancelBlockedReason && (
                    <div className="flex items-start gap-3 rounded-xl border bg-muted/30 px-4 py-3 text-sm">
                        <Trophy className="mt-0.5 size-4 shrink-0 text-primary" />
                        {cancelBlockedReason}
                    </div>
                )}

                {/* Editorial hero */}
                <CampaignHero
                    campaign={campaign}
                    showStatus
                    actions={heroActions}
                    stats={buildBrandHeroStats(campaign)}
                />

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Main content */}
                    <div className="space-y-6 lg:col-span-8">
                        {/* Brief */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">
                                    Campaign brief
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div
                                    className="prose prose-sm dark:prose-invert max-w-none leading-relaxed"
                                    dangerouslySetInnerHTML={{
                                        __html: DOMPurify.sanitize(
                                            campaign.brief,
                                        ),
                                    }}
                                />
                            </CardContent>
                        </Card>

                        {/* Requirements */}
                        {campaign.requirements &&
                            campaign.requirements.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-lg">
                                            Creator requirements
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <ul className="space-y-2.5">
                                            {campaign.requirements.map(
                                                (req, i) => (
                                                    <li
                                                        key={i}
                                                        className="flex items-start gap-3 rounded-xl border bg-muted/25 px-3.5 py-2.5 text-sm"
                                                    >
                                                        <span className="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-emerald-500/15 text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                                                            {i + 1}
                                                        </span>
                                                        <span className="leading-relaxed">
                                                            {req}
                                                        </span>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </CardContent>
                                </Card>
                            )}

                        {/* Type-specific financial terms */}
                        {campaign.type === 'contest' &&
                            campaign.contest_details && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="flex items-center gap-2 text-lg">
                                            <Trophy className="size-5 text-primary" />
                                            Contest terms
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="grid gap-3 sm:grid-cols-2">
                                        <div className="rounded-xl border bg-muted/30 p-4">
                                            <p className="text-xs text-muted-foreground">
                                                Grand prize
                                            </p>
                                            <p className="mt-1 text-xl font-bold tabular-nums">
                                                {formatUsd(
                                                    campaign.contest_details
                                                        .prize_amount,
                                                )}
                                            </p>
                                        </div>
                                        {campaign.contest_details
                                            .runner_up_prize && (
                                            <div className="rounded-xl border bg-muted/30 p-4">
                                                <p className="text-xs text-muted-foreground">
                                                    Runner-up prize
                                                </p>
                                                <p className="mt-1 text-xl font-bold tabular-nums">
                                                    {formatUsd(
                                                        campaign.contest_details
                                                            .runner_up_prize,
                                                    )}
                                                </p>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            )}

                        {campaign.type === 'ripple' &&
                            campaign.ripple_details && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="flex items-center gap-2 text-lg">
                                            <TrendingUp className="size-5 text-primary" />
                                            Ripple terms
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <div className="rounded-xl border bg-muted/30 p-3.5">
                                                <p className="text-xs text-muted-foreground">
                                                    Initial fee
                                                </p>
                                                <p className="mt-1 text-lg font-bold tabular-nums">
                                                    {formatUsd(
                                                        campaign.ripple_details
                                                            .initial_fee,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-xl border bg-muted/30 p-3.5">
                                                <p className="text-xs text-muted-foreground">
                                                    RPM rate
                                                </p>
                                                <p className="mt-1 text-lg font-bold tabular-nums">
                                                    {formatUsd(
                                                        campaign.ripple_details
                                                            .rpm_rate,
                                                    )}{' '}
                                                    <span className="text-xs font-normal text-muted-foreground">
                                                        / 1K
                                                    </span>
                                                </p>
                                            </div>
                                            <div className="rounded-xl border bg-muted/30 p-3.5">
                                                <p className="text-xs text-muted-foreground">
                                                    Milestone
                                                </p>
                                                <p className="mt-1 text-lg font-bold tabular-nums">
                                                    {Number(
                                                        campaign.ripple_details
                                                            .milestone_interval,
                                                    ).toLocaleString()}{' '}
                                                    <span className="text-xs font-normal text-muted-foreground">
                                                        views
                                                    </span>
                                                </p>
                                            </div>
                                        </div>
                                        <Separator />
                                        <div className="flex flex-wrap items-center justify-between gap-4 text-sm">
                                            <div>
                                                <span className="text-xs text-muted-foreground">
                                                    Total budget
                                                </span>
                                                <p className="font-semibold tabular-nums">
                                                    {formatUsd(
                                                        campaign.ripple_details
                                                            .total_budget,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <span className="text-xs text-muted-foreground">
                                                    Budget spent
                                                </span>
                                                <p className="font-semibold tabular-nums">
                                                    {formatUsd(
                                                        campaign.ripple_details
                                                            .budget_spent,
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            )}

                        {campaign.type === 'pitch' &&
                            campaign.pitch_details && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="flex items-center gap-2 text-lg">
                                            <Megaphone className="size-5 text-primary" />
                                            Pitch terms
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p className="font-semibold">
                                                    {
                                                        campaign.pitch_details
                                                            .product_name
                                                    }
                                                </p>
                                                {campaign.pitch_details
                                                    .product_description && (
                                                    <p className="mt-1 text-sm text-muted-foreground">
                                                        {
                                                            campaign
                                                                .pitch_details
                                                                .product_description
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                            {campaign.pitch_details
                                                .product_url && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                    className="gap-1.5"
                                                >
                                                    <a
                                                        href={
                                                            campaign
                                                                .pitch_details
                                                                .product_url
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        Product link
                                                        <ExternalLink className="size-3.5" />
                                                    </a>
                                                </Button>
                                            )}
                                        </div>
                                        <Separator />
                                        <div className="grid grid-cols-1 gap-3 text-sm sm:grid-cols-3 sm:gap-4">
                                            <div>
                                                <span className="text-xs text-muted-foreground">
                                                    Budget cap
                                                </span>
                                                <p className="mt-0.5 font-semibold tabular-nums">
                                                    {campaign.pitch_details
                                                        .budget_cap
                                                        ? formatUsd(
                                                              campaign
                                                                  .pitch_details
                                                                  .budget_cap,
                                                          )
                                                        : 'None'}
                                                </p>
                                            </div>
                                            <div>
                                                <span className="text-xs text-muted-foreground">
                                                    Min bid
                                                </span>
                                                <p className="mt-0.5 font-semibold tabular-nums">
                                                    {campaign.pitch_details
                                                        .min_bid
                                                        ? formatUsd(
                                                              campaign
                                                                  .pitch_details
                                                                  .min_bid,
                                                          )
                                                        : 'None'}
                                                </p>
                                            </div>
                                            <div>
                                                <span className="text-xs text-muted-foreground">
                                                    Max bid
                                                </span>
                                                <p className="mt-0.5 font-semibold tabular-nums">
                                                    {campaign.pitch_details
                                                        .max_bid
                                                        ? formatUsd(
                                                              campaign
                                                                  .pitch_details
                                                                  .max_bid,
                                                          )
                                                        : 'None'}
                                                </p>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            )}

                        {/* Inspiration links */}
                        {campaign.inspiration_links &&
                            campaign.inspiration_links.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-lg">
                                            Creative inspiration
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <CampaignInspirationGrid
                                            links={campaign.inspiration_links}
                                        />
                                    </CardContent>
                                </Card>
                            )}

                        {/* Brand resources */}
                        {campaign.resources &&
                            campaign.resources.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-lg">
                                            Brand resources
                                        </CardTitle>
                                        <CardDescription>
                                            Assets shared with creators for this
                                            campaign
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        <CampaignResourcesList
                                            resources={campaign.resources}
                                        />
                                    </CardContent>
                                </Card>
                            )}
                    </div>

                    {/* Right sidebar */}
                    <aside className="space-y-4 lg:col-span-4">
                        <div className="space-y-4 lg:sticky lg:top-6">
                            {/* Visual escrow progress card */}
                            {escrow && (
                                <Card>
                                    <CardHeader className="pb-3">
                                        <CardTitle className="flex items-center gap-2 text-base">
                                            <ShieldCheck className="size-4 text-emerald-600" />
                                            Escrow balance
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="space-y-1.5">
                                            <div className="flex items-baseline justify-between">
                                                <span className="text-2xl font-bold tabular-nums">
                                                    {formatUsd(remaining)}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    remaining
                                                </span>
                                            </div>
                                            <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-emerald-500 transition-all"
                                                    style={{
                                                        width: `${releasePct}%`,
                                                    }}
                                                />
                                            </div>
                                            <p className="text-xs text-muted-foreground tabular-nums">
                                                {releasePct}% released of{' '}
                                                {formatUsd(held)} deposited
                                            </p>
                                        </div>

                                        <Separator />

                                        <div className="space-y-2 text-sm">
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Held
                                                </span>
                                                <span className="font-medium tabular-nums">
                                                    {formatUsd(held)}
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Released to creators
                                                </span>
                                                <span className="font-medium text-emerald-600 tabular-nums dark:text-emerald-400">
                                                    {formatUsd(released)}
                                                </span>
                                            </div>
                                            {refunded > 0 && (
                                                <div className="flex justify-between">
                                                    <span className="text-muted-foreground">
                                                        Refunded
                                                    </span>
                                                    <span className="font-medium tabular-nums">
                                                        {formatUsd(refunded)}
                                                    </span>
                                                </div>
                                            )}
                                        </div>
                                    </CardContent>
                                </Card>
                            )}

                            {/* Required hashtags */}
                            {campaign.required_hashtags &&
                                campaign.required_hashtags.length > 0 && (
                                    <Card>
                                        <CardHeader className="pb-3">
                                            <CardTitle className="text-base">
                                                Required hashtags
                                            </CardTitle>
                                        </CardHeader>
                                        <CardContent>
                                            <div className="flex flex-wrap gap-1.5">
                                                {campaign.required_hashtags.map(
                                                    (h, i) => (
                                                        <Badge
                                                            key={i}
                                                            variant="secondary"
                                                            className="gap-1 rounded-full"
                                                        >
                                                            <Hash className="size-3 text-primary" />
                                                            {h.replace(
                                                                /^#/,
                                                                '',
                                                            )}
                                                        </Badge>
                                                    ),
                                                )}
                                            </div>
                                        </CardContent>
                                    </Card>
                                )}

                            {/* Campaign settings summary */}
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">
                                        Campaign settings
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-2.5 text-sm">
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">
                                            Ad usage rights
                                        </span>
                                        <Badge
                                            variant={
                                                campaign.ad_usage_rights
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {campaign.ad_usage_rights
                                                ? 'Included'
                                                : 'Not included'}
                                        </Badge>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">
                                            Free product shipping
                                        </span>
                                        <Badge
                                            variant={
                                                campaign.product_policy
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {campaign.product_policy
                                                ? 'Enabled'
                                                : 'Off'}
                                        </Badge>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    </aside>
                </div>
            </div>

            {confirmAction && (
                <CampaignConfirmDialog
                    open={Boolean(confirmAction)}
                    onOpenChange={(open) => {
                        if (!open) {
                            setConfirmAction(null);
                        }
                    }}
                    title={confirmCopy[confirmAction].title}
                    description={confirmCopy[confirmAction].description}
                    confirmLabel={confirmCopy[confirmAction].confirmLabel}
                    variant={confirmCopy[confirmAction].variant}
                    loading={processingAction}
                    onConfirm={runLifecycleAction}
                />
            )}
        </>
    );
}

BrandCampaignShow.layout = {
    breadcrumbs: [
        { title: 'Campaigns', href: '/campaigns' },
        { title: 'Details', href: '#' },
    ],
};
