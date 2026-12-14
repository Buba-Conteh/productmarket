import { Head, Link, router, usePage } from '@inertiajs/react';
import DOMPurify from 'dompurify';
import {
    AlertCircle,
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Check,
    CheckCircle2,
    Copy,
    DollarSign,
    ExternalLink,
    Hash,
    Megaphone,
    Package,
    Sparkles,
    TrendingUp,
    Trophy,
} from 'lucide-react';
import { useState } from 'react';
import { AdUsageRightsNotice } from '@/components/campaigns/ad-usage-rights-notice';
import { CampaignHero } from '@/components/campaigns/campaign-hero';
import type { HeroStat } from '@/components/campaigns/campaign-hero';
import { CampaignInspirationGrid } from '@/components/campaigns/campaign-inspiration-grid';
import { CampaignResourcesList } from '@/components/campaigns/campaign-resources-list';
import { CreatorTakeHomeCard } from '@/components/campaigns/creator-take-home-card';
import { FulfillmentMethodPicker } from '@/components/products/fulfillment-method-picker';
import { ProductOfferCard } from '@/components/products/product-offer-card';
import { ProductTermsConsent } from '@/components/products/product-terms-consent';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import {
    formatDateLong,
    formatDeadlineMeta,
    formatUsdCompact,
} from '@/lib/campaign-format';
import { feePct, netAmount, takeHomeHeadline } from '@/lib/creator-pay';
import { formatUsd } from '@/lib/format';
import type {
    Campaign,
    ChosenFulfillmentMethod,
    ProductFulfillmentSummary,
} from '@/types';

type Props = {
    campaign: Campaign;
    hasApplied: boolean;
    applicationStatus: string | null;
    hasEntry: boolean;
    productFulfillment?: ProductFulfillmentSummary | null;
    creatorCountry?: string | null;
};

const VIEW_PROJECTIONS = [10_000, 100_000, 500_000];

function buildCreatorHeroStats(campaign: Campaign): HeroStat[] {
    const pct = feePct(campaign);
    const deadline = formatDeadlineMeta(campaign.deadline);

    const primaryStat: HeroStat = (() => {
        if (campaign.type === 'contest' && campaign.contest_details) {
            const gross = Number(campaign.contest_details.prize_amount);

            return {
                label: 'Winner take-home',
                value: formatUsdCompact(netAmount(gross, pct)),
                sublabel: `of ${formatUsdCompact(gross)} prize`,
                accent: 'positive',
            };
        }

        if (campaign.type === 'ripple' && campaign.ripple_details) {
            const upfront = netAmount(campaign.ripple_details.initial_fee, pct);
            const rpm = netAmount(campaign.ripple_details.rpm_rate, pct);

            return {
                label: 'Upfront + RPM',
                value: `${formatUsdCompact(upfront)} + ${formatUsdCompact(rpm)}/1K`,
                sublabel: `${formatUsdCompact(campaign.ripple_details.total_budget)} total pool`,
                accent: 'positive',
            };
        }

        if (campaign.type === 'pitch') {
            const maxBid = campaign.pitch_details?.max_bid;

            return {
                label: 'Bid range',
                value: maxBid
                    ? `Up to ${formatUsdCompact(netAmount(maxBid, pct))}`
                    : 'Open bidding',
                sublabel: campaign.pitch_details?.budget_cap
                    ? `${formatUsdCompact(campaign.pitch_details.budget_cap)} campaign cap`
                    : 'Propose your rate',
                accent: 'positive',
            };
        }

        return { label: 'Payout', value: '—' };
    })();

    return [
        primaryStat,
        {
            label: 'Entries',
            value: String(campaign.entries_count ?? 0),
            sublabel: campaign.max_creators
                ? `of ${campaign.max_creators} max spots`
                : 'Open to creators',
        },
        {
            label: 'Deadline',
            value: deadline.shortLabel,
            sublabel: campaign.deadline
                ? formatDateLong(campaign.deadline)
                : 'No fixed end date',
            accent: deadline.urgent ? 'urgent' : 'default',
        },
        {
            label: 'Platform fee',
            value: `${pct}%`,
            sublabel: `You keep ${100 - pct}% of payouts`,
        },
    ];
}

export default function CreatorCampaignShow({
    campaign,
    hasApplied,
    applicationStatus,
    hasEntry,
    productFulfillment = null,
    creatorCountry = null,
}: Props) {
    const { props } = usePage();
    const flash = (props as { flash?: { success?: string; error?: string } })
        .flash;

    const [pitchText, setPitchText] = useState('');
    const [proposedRate, setProposedRate] = useState('');
    const [variantPreference, setVariantPreference] = useState('');
    const [productMethod, setProductMethod] =
        useState<ChosenFulfillmentMethod>('brand_ships');
    const [acceptTerms, setAcceptTerms] = useState(false);
    const [applyError, setApplyError] = useState<string | null>(null);
    const [applying, setApplying] = useState(false);
    const [showPitchForm, setShowPitchForm] = useState(false);
    const [copiedHashtags, setCopiedHashtags] = useState(false);

    const productOfferMethod = campaign.product_policy?.fulfillment_method;
    const isEitherProductOffer = productOfferMethod === 'either';
    const appliesToBuyProduct = isEitherProductOffer
        ? productMethod === 'creator_purchases'
        : productOfferMethod === 'creator_purchases';

    const eligibleCountries = campaign.product_policy?.eligible_countries ?? [];
    const shippingIneligible =
        Boolean(campaign.product_policy) &&
        eligibleCountries.length > 0 &&
        Boolean(creatorCountry) &&
        !eligibleCountries.includes(String(creatorCountry).toUpperCase());

    function submitApplication() {
        setApplying(true);
        setApplyError(null);
        router.post(
            `/discover/${campaign.id}/apply`,
            {
                pitch: pitchText.trim() || null,
                proposed_rate: proposedRate ? Number(proposedRate) : null,
                variant_preference: variantPreference.trim() || null,
                product_method: isEitherProductOffer ? productMethod : null,
                accept_terms: acceptTerms ? '1' : '0',
            },
            {
                onError: (errors) =>
                    setApplyError(
                        errors.accept_terms ??
                            errors.product_method ??
                            errors.country ??
                            errors.proposed_rate ??
                            errors.variant_preference ??
                            errors.pitch ??
                            null,
                    ),
                onFinish: () => setApplying(false),
            },
        );
    }

    function copyHashtags() {
        if (!campaign.required_hashtags?.length) {
            return;
        }

        const formatted = campaign.required_hashtags
            .map((h) => (h.startsWith('#') ? h : `#${h}`))
            .join(' ');
        void navigator.clipboard.writeText(formatted);
        setCopiedHashtags(true);
        setTimeout(() => setCopiedHashtags(false), 2000);
    }

    const canApply = campaign.type === 'pitch' && !hasApplied && !hasEntry;
    const passesApplication =
        campaign.type !== 'pitch' || applicationStatus === 'approved';
    const holdsProduct =
        !campaign.product_policy || Boolean(productFulfillment?.can_submit);
    const canEnter = passesApplication && holdsProduct && !hasEntry;
    const pct = feePct(campaign);
    const heroStats = buildCreatorHeroStats(campaign);
    const mobileHeadline = takeHomeHeadline(campaign);

    return (
        <>
            <Head title={campaign.title} />

            <div className="mx-auto max-w-6xl space-y-6 px-4 py-6 pb-24 sm:px-6 lg:pb-10">
                {/* Flash */}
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
                    <Link href="/discover">
                        <ArrowLeft className="size-4" />
                        Back to Discover
                    </Link>
                </Button>

                {/* Editorial hero */}
                <CampaignHero campaign={campaign} showBrand stats={heroStats} />

                {/* 2-column content + sticky action rail */}
                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Left main column */}
                    <div className="space-y-6 lg:col-span-8">
                        {/* Campaign brief */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">
                                    Campaign brief
                                </CardTitle>
                                <CardDescription>
                                    What the brand wants to see in your video
                                </CardDescription>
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

                        {/* Requirements checklist */}
                        {campaign.requirements &&
                            campaign.requirements.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-lg">
                                            Requirements checklist
                                        </CardTitle>
                                        <CardDescription>
                                            Make sure your video covers every
                                            point before submitting
                                        </CardDescription>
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

                        {/* Required hashtags with 1-click copy */}
                        {campaign.required_hashtags &&
                            campaign.required_hashtags.length > 0 && (
                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                                        <div>
                                            <CardTitle className="text-base">
                                                Required hashtags
                                            </CardTitle>
                                            <CardDescription className="text-xs">
                                                Include these in your post
                                                caption
                                            </CardDescription>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={copyHashtags}
                                            className="h-8 gap-1.5 text-xs"
                                        >
                                            {copiedHashtags ? (
                                                <>
                                                    <Check className="size-3.5 text-emerald-600" />
                                                    Copied
                                                </>
                                            ) : (
                                                <>
                                                    <Copy className="size-3.5" />
                                                    Copy all
                                                </>
                                            )}
                                        </Button>
                                    </CardHeader>
                                    <CardContent>
                                        <div className="flex flex-wrap gap-2">
                                            {campaign.required_hashtags.map(
                                                (h, i) => (
                                                    <Badge
                                                        key={i}
                                                        variant="secondary"
                                                        className="gap-1 rounded-full px-3 py-1 text-xs font-medium"
                                                    >
                                                        <Hash className="size-3 text-primary" />
                                                        {h.replace(/^#/, '')}
                                                    </Badge>
                                                ),
                                            )}
                                        </div>
                                    </CardContent>
                                </Card>
                            )}

                        {/* Type-specific compensation & earnings preview */}
                        {campaign.type === 'contest' &&
                            campaign.contest_details && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="flex items-center gap-2 text-lg">
                                            <Trophy className="size-5 text-primary" />
                                            Contest prizes
                                        </CardTitle>
                                        <CardDescription>
                                            The brand picks the winning creator
                                            after reviewing entries
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="grid gap-3 sm:grid-cols-2">
                                        <div className="rounded-xl border bg-muted/30 p-4">
                                            <p className="text-xs font-medium text-muted-foreground">
                                                1st place · Grand prize
                                            </p>
                                            <p className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums dark:text-emerald-400">
                                                {formatUsd(
                                                    netAmount(
                                                        campaign.contest_details
                                                            .prize_amount,
                                                        pct,
                                                    ),
                                                )}
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                Your take-home (of{' '}
                                                {formatUsd(
                                                    campaign.contest_details
                                                        .prize_amount,
                                                )}
                                                )
                                            </p>
                                        </div>
                                        {campaign.contest_details
                                            .runner_up_prize && (
                                            <div className="rounded-xl border bg-muted/30 p-4">
                                                <p className="text-xs font-medium text-muted-foreground">
                                                    Runner-up prize
                                                </p>
                                                <p className="mt-1 text-2xl font-bold tabular-nums">
                                                    {formatUsd(
                                                        netAmount(
                                                            campaign
                                                                .contest_details
                                                                .runner_up_prize,
                                                            pct,
                                                        ),
                                                    )}
                                                </p>
                                                <p className="mt-0.5 text-xs text-muted-foreground">
                                                    Your take-home (of{' '}
                                                    {formatUsd(
                                                        campaign.contest_details
                                                            .runner_up_prize,
                                                    )}
                                                    )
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
                                            Ripple earnings breakdown
                                        </CardTitle>
                                        <CardDescription>
                                            Guaranteed upfront payout on
                                            approval, plus automatic milestone
                                            payouts for verified views
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-5">
                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <div className="rounded-xl border bg-muted/30 p-3.5">
                                                <p className="text-xs text-muted-foreground">
                                                    Upfront on approval
                                                </p>
                                                <p className="mt-1 text-xl font-bold text-emerald-600 tabular-nums dark:text-emerald-400">
                                                    {formatUsdCompact(
                                                        netAmount(
                                                            campaign
                                                                .ripple_details
                                                                .initial_fee,
                                                            pct,
                                                        ),
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-xl border bg-muted/30 p-3.5">
                                                <p className="text-xs text-muted-foreground">
                                                    Net per 1K views
                                                </p>
                                                <p className="mt-1 text-xl font-bold tabular-nums">
                                                    {formatUsd(
                                                        netAmount(
                                                            campaign
                                                                .ripple_details
                                                                .rpm_rate,
                                                            pct,
                                                        ),
                                                    )}
                                                </p>
                                            </div>
                                            <div className="rounded-xl border bg-muted/30 p-3.5">
                                                <p className="text-xs text-muted-foreground">
                                                    Payout milestone
                                                </p>
                                                <p className="mt-1 text-xl font-bold tabular-nums">
                                                    Every{' '}
                                                    {Number(
                                                        campaign.ripple_details
                                                            .milestone_interval,
                                                    ).toLocaleString()}
                                                </p>
                                            </div>
                                        </div>

                                        {/* Earnings forecaster */}
                                        <div className="rounded-xl border border-primary/20 bg-primary/5 p-4">
                                            <p className="mb-3 flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                                <Sparkles className="size-3.5 text-primary" />
                                                Estimated net take-home if your
                                                video hits...
                                            </p>
                                            <div className="grid grid-cols-3 gap-2">
                                                {VIEW_PROJECTIONS.map(
                                                    (views) => {
                                                        const d =
                                                            campaign.ripple_details!;
                                                        const rawTotal =
                                                            Number(
                                                                d.initial_fee,
                                                            ) +
                                                            (views / 1000) *
                                                                Number(
                                                                    d.rpm_rate,
                                                                );
                                                        const capped =
                                                            d.max_payout_per_creator
                                                                ? Math.min(
                                                                      rawTotal,
                                                                      Number(
                                                                          d.max_payout_per_creator,
                                                                      ),
                                                                  )
                                                                : rawTotal;

                                                        return (
                                                            <div
                                                                key={views}
                                                                className="rounded-lg bg-background/85 px-3 py-2 text-center shadow-2xs"
                                                            >
                                                                <p className="text-[11px] font-medium text-muted-foreground">
                                                                    {(
                                                                        views /
                                                                        1000
                                                                    ).toLocaleString()}
                                                                    K views
                                                                </p>
                                                                <p className="mt-0.5 text-sm font-bold text-emerald-600 tabular-nums dark:text-emerald-400">
                                                                    {formatUsdCompact(
                                                                        netAmount(
                                                                            capped,
                                                                            pct,
                                                                        ),
                                                                    )}
                                                                </p>
                                                            </div>
                                                        );
                                                    },
                                                )}
                                            </div>
                                            {campaign.ripple_details
                                                .max_payout_per_creator && (
                                                <p className="mt-2.5 text-[11px] text-muted-foreground">
                                                    Capped at{' '}
                                                    {formatUsd(
                                                        netAmount(
                                                            campaign
                                                                .ripple_details
                                                                .max_payout_per_creator,
                                                            pct,
                                                        ),
                                                    )}{' '}
                                                    net per creator.
                                                </p>
                                            )}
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
                                            Product & pitch details
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p className="text-base font-semibold">
                                                    {
                                                        campaign.pitch_details
                                                            .product_name
                                                    }
                                                </p>
                                                {campaign.pitch_details
                                                    .product_description && (
                                                    <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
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
                                                        View product
                                                        <ExternalLink className="size-3.5" />
                                                    </a>
                                                </Button>
                                            )}
                                        </div>
                                        <Separator />
                                        <div className="grid gap-4 text-sm sm:grid-cols-2">
                                            <div>
                                                <span className="text-xs text-muted-foreground">
                                                    Campaign budget cap
                                                </span>
                                                <p className="mt-0.5 font-semibold tabular-nums">
                                                    {campaign.pitch_details
                                                        .budget_cap
                                                        ? formatUsd(
                                                              campaign
                                                                  .pitch_details
                                                                  .budget_cap,
                                                          )
                                                        : 'Open'}
                                                </p>
                                            </div>
                                            <div>
                                                <span className="text-xs text-muted-foreground">
                                                    Suggested bid range
                                                </span>
                                                <p className="mt-0.5 font-semibold tabular-nums">
                                                    {campaign.pitch_details
                                                        .min_bid
                                                        ? formatUsdCompact(
                                                              campaign
                                                                  .pitch_details
                                                                  .min_bid,
                                                          )
                                                        : 'No min'}{' '}
                                                    –{' '}
                                                    {campaign.pitch_details
                                                        .max_bid
                                                        ? formatUsdCompact(
                                                              campaign
                                                                  .pitch_details
                                                                  .max_bid,
                                                          )
                                                        : 'No max'}
                                                </p>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            )}

                        {/* Inspiration links (moved from crowded sidebar into main column) */}
                        {campaign.inspiration_links &&
                            campaign.inspiration_links.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-lg">
                                            Creative inspiration
                                        </CardTitle>
                                        <CardDescription>
                                            Reference videos and examples from
                                            the brand
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        <CampaignInspirationGrid
                                            links={campaign.inspiration_links}
                                        />
                                    </CardContent>
                                </Card>
                            )}

                        {/* Brand resources (moved from crowded sidebar into main column) */}
                        {campaign.resources &&
                            campaign.resources.length > 0 && (
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-lg">
                                            Brand assets & resources
                                        </CardTitle>
                                        <CardDescription>
                                            Logos, guidelines, and scripts you
                                            can use in your video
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

                    {/* Right sticky action rail */}
                    <aside className="space-y-4 lg:col-span-4">
                        <div className="space-y-4 lg:sticky lg:top-6">
                            {/* Primary CTA card (hidden when Contest/Ripple is waiting on ProductOfferCard below) */}
                            {(hasEntry ||
                                canEnter ||
                                canApply ||
                                hasApplied) && (
                                <Card className="border-primary/25 shadow-sm">
                                    <CardContent className="space-y-4 p-5">
                                        {hasEntry && (
                                            <div className="flex items-center justify-center gap-2 rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">
                                                <CheckCircle2 className="size-4 shrink-0" />
                                                You already submitted an entry
                                            </div>
                                        )}

                                        {canEnter && (
                                            <Button
                                                className="w-full gap-2"
                                                size="lg"
                                                asChild
                                            >
                                                <Link
                                                    href={`/discover/${campaign.id}/entry`}
                                                >
                                                    Submit entry
                                                    <ArrowRight className="size-4" />
                                                </Link>
                                            </Button>
                                        )}

                                        {canApply && shippingIneligible && (
                                            <div className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                                                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                                <p className="leading-relaxed">
                                                    This campaign ships a
                                                    product to{' '}
                                                    <span className="font-semibold">
                                                        {eligibleCountries.join(
                                                            ', ',
                                                        )}
                                                    </span>{' '}
                                                    only. Your profile country
                                                    is{' '}
                                                    <span className="font-semibold">
                                                        {creatorCountry}
                                                    </span>
                                                    .
                                                </p>
                                            </div>
                                        )}

                                        {canApply &&
                                            !shippingIneligible &&
                                            !showPitchForm && (
                                                <div className="space-y-2.5">
                                                    <Button
                                                        className="w-full gap-2"
                                                        size="lg"
                                                        onClick={() =>
                                                            setShowPitchForm(
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        {campaign.product_policy ? (
                                                            <>
                                                                <Package className="size-4" />
                                                                Apply &amp;
                                                                request product
                                                            </>
                                                        ) : (
                                                            <>
                                                                Apply to this
                                                                campaign
                                                                <ArrowRight className="size-4" />
                                                            </>
                                                        )}
                                                    </Button>
                                                    <p className="text-center text-[11px] text-muted-foreground">
                                                        Your profile &amp;{' '}
                                                        <Link
                                                            href="/settings/highlights"
                                                            className="underline underline-offset-2 hover:text-foreground"
                                                        >
                                                            default highlights
                                                        </Link>{' '}
                                                        are attached
                                                        automatically.
                                                    </p>
                                                </div>
                                            )}

                                        {canApply &&
                                            !shippingIneligible &&
                                            showPitchForm && (
                                                <div className="space-y-3.5">
                                                    <div className="space-y-0.5">
                                                        <p className="text-sm font-semibold">
                                                            {campaign.product_policy
                                                                ? 'Apply & request sample'
                                                                : 'Apply to campaign'}
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            Your profile, reach,
                                                            and sample videos
                                                            are sent with your
                                                            application.
                                                        </p>
                                                    </div>

                                                    <div className="space-y-1.5">
                                                        <Label
                                                            htmlFor="apply_proposed_rate"
                                                            className="text-xs"
                                                        >
                                                            Proposed rate ($){' '}
                                                            <span className="font-normal text-muted-foreground">
                                                                (optional)
                                                            </span>
                                                        </Label>
                                                        <div className="relative">
                                                            <DollarSign className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                                            <Input
                                                                id="apply_proposed_rate"
                                                                type="number"
                                                                min="1"
                                                                value={
                                                                    proposedRate
                                                                }
                                                                onChange={(e) =>
                                                                    setProposedRate(
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder={
                                                                    campaign
                                                                        .pitch_details
                                                                        ?.min_bid
                                                                        ? `${campaign.pitch_details.min_bid} – ${campaign.pitch_details.max_bid ?? ''}`
                                                                        : 'e.g., 150'
                                                                }
                                                                className="h-9 pl-8 text-xs tabular-nums"
                                                            />
                                                        </div>
                                                        {Number(proposedRate) >
                                                            0 && (
                                                            <p className="text-[11px] text-emerald-700 dark:text-emerald-400">
                                                                You keep{' '}
                                                                <span className="font-semibold">
                                                                    {formatUsd(
                                                                        netAmount(
                                                                            proposedRate,
                                                                            pct,
                                                                        ),
                                                                    )}
                                                                </span>{' '}
                                                                after the {pct}%
                                                                fee.
                                                            </p>
                                                        )}
                                                    </div>

                                                    {campaign.product_policy
                                                        ?.variant_notes && (
                                                        <div className="space-y-1.5">
                                                            <Label
                                                                htmlFor="apply_variant_preference"
                                                                className="text-xs"
                                                            >
                                                                Product variant
                                                                preference
                                                            </Label>
                                                            <Input
                                                                id="apply_variant_preference"
                                                                value={
                                                                    variantPreference
                                                                }
                                                                onChange={(e) =>
                                                                    setVariantPreference(
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                placeholder="e.g., Size M, Shade Neutral..."
                                                                className="h-9 text-xs"
                                                            />
                                                        </div>
                                                    )}

                                                    <div className="space-y-1.5">
                                                        <Label
                                                            htmlFor="apply_pitch_text"
                                                            className="text-xs"
                                                        >
                                                            Short creative pitch{' '}
                                                            <span className="font-normal text-muted-foreground">
                                                                (optional)
                                                            </span>
                                                        </Label>
                                                        <Textarea
                                                            id="apply_pitch_text"
                                                            value={pitchText}
                                                            onChange={(e) =>
                                                                setPitchText(
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            placeholder="Share your hook idea and why you're a great fit..."
                                                            rows={3}
                                                            className="text-xs"
                                                        />
                                                    </div>

                                                    {isEitherProductOffer && (
                                                        <FulfillmentMethodPicker
                                                            value={
                                                                productMethod
                                                            }
                                                            onChange={
                                                                setProductMethod
                                                            }
                                                        />
                                                    )}

                                                    {campaign.product_policy && (
                                                        <p className="rounded-lg bg-violet-50 px-3 py-2 text-[11px] leading-relaxed text-violet-900 dark:bg-violet-950/40 dark:text-violet-200">
                                                            Includes{' '}
                                                            {appliesToBuyProduct
                                                                ? 'reimbursed '
                                                                : 'free '}
                                                            <span className="font-semibold">
                                                                {
                                                                    campaign
                                                                        .product_policy
                                                                        .product_name
                                                                }
                                                            </span>
                                                            .{' '}
                                                            {appliesToBuyProduct
                                                                ? 'If approved, reimbursement funds are reserved automatically so you can buy the product and upload your receipt right away.'
                                                                : 'If approved, a unit is reserved automatically so you can add your delivery address right away.'}
                                                        </p>
                                                    )}

                                                    {campaign.product_policy && (
                                                        <ProductTermsConsent
                                                            id="apply_accept_terms"
                                                            checked={
                                                                acceptTerms
                                                            }
                                                            onChange={
                                                                setAcceptTerms
                                                            }
                                                            contentDays={
                                                                campaign
                                                                    .product_policy
                                                                    .content_delivery_days
                                                            }
                                                            isPurchase={
                                                                appliesToBuyProduct
                                                            }
                                                        />
                                                    )}

                                                    {applyError && (
                                                        <p className="text-xs text-destructive">
                                                            {applyError}
                                                        </p>
                                                    )}

                                                    <div className="flex gap-2">
                                                        <Button
                                                            className="flex-1"
                                                            onClick={
                                                                submitApplication
                                                            }
                                                            disabled={
                                                                applying ||
                                                                (Boolean(
                                                                    campaign.product_policy,
                                                                ) &&
                                                                    !acceptTerms)
                                                            }
                                                        >
                                                            {applying
                                                                ? 'Submitting...'
                                                                : 'Submit application'}
                                                        </Button>
                                                        <Button
                                                            variant="outline"
                                                            onClick={() =>
                                                                setShowPitchForm(
                                                                    false,
                                                                )
                                                            }
                                                        >
                                                            Cancel
                                                        </Button>
                                                    </div>
                                                </div>
                                            )}

                                        {hasApplied && (
                                            <div className="rounded-xl bg-muted p-3 text-center text-sm">
                                                Application status:{' '}
                                                <span className="font-semibold capitalize">
                                                    {applicationStatus}
                                                </span>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            )}

                            {campaign.product_policy && (
                                <ProductOfferCard
                                    campaignId={campaign.id}
                                    policy={campaign.product_policy}
                                    fulfillment={productFulfillment}
                                    canRequest={passesApplication && !hasEntry}
                                    creatorCountry={creatorCountry}
                                    isPitchCampaign={campaign.type === 'pitch'}
                                />
                            )}

                            <CreatorTakeHomeCard campaign={campaign} />

                            {campaign.ad_usage_rights && (
                                <AdUsageRightsNotice />
                            )}
                        </div>
                    </aside>
                </div>
            </div>

            {/* Mobile sticky CTA bar */}
            {(canEnter || (canApply && !showPitchForm)) && (
                <div className="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 px-4 py-3 shadow-lg backdrop-blur-md lg:hidden">
                    <div className="mx-auto flex max-w-6xl items-center justify-between gap-3">
                        <div className="min-w-0">
                            <p className="truncate text-sm font-semibold text-foreground">
                                {mobileHeadline ?? campaign.title}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {formatDeadlineMeta(campaign.deadline).label}
                            </p>
                        </div>
                        {canEnter ? (
                            <Button
                                asChild
                                size="sm"
                                className="shrink-0 gap-1.5"
                            >
                                <Link href={`/discover/${campaign.id}/entry`}>
                                    Submit entry
                                    <ArrowRight className="size-3.5" />
                                </Link>
                            </Button>
                        ) : (
                            <Button
                                size="sm"
                                className="shrink-0 gap-1.5"
                                onClick={() => {
                                    setShowPitchForm(true);
                                    window.scrollTo({
                                        top: 0,
                                        behavior: 'smooth',
                                    });
                                }}
                            >
                                Apply now
                                <ArrowRight className="size-3.5" />
                            </Button>
                        )}
                    </div>
                </div>
            )}
        </>
    );
}

CreatorCampaignShow.layout = {
    breadcrumbs: [
        { title: 'Discover', href: '/discover' },
        { title: 'Campaign', href: '#' },
    ],
};
