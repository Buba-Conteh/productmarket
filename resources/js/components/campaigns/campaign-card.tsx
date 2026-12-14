import { Link } from '@inertiajs/react';
import {
    Calendar,
    CheckCircle2,
    Clock,
    Megaphone,
    Package,
    ShieldCheck,
    Sparkles,
    TrendingUp,
    Trophy,
    Users,
} from 'lucide-react';
import { CampaignThumbnail } from '@/components/campaigns/campaign-thumbnail';
import { FreeProductBadge } from '@/components/campaigns/free-product-badge';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import {
    formatDeadlineMeta,
    formatUsdCompact,
    stripHtml,
} from '@/lib/campaign-format';
import { campaignTypeLabel } from '@/lib/campaign-type';
import { feePct, isEscrowFunded, netAmount } from '@/lib/creator-pay';
import { cn } from '@/lib/utils';
import type { Campaign } from '@/types';

const TYPE_ICONS: Record<string, React.ElementType> = {
    contest: Trophy,
    ripple: TrendingUp,
    pitch: Megaphone,
};

function payoutCallout(campaign: Campaign): {
    primary: string;
    label: string;
    secondary?: string;
} {
    const pct = feePct(campaign);

    switch (campaign.type) {
        case 'contest': {
            if (!campaign.contest_details) {
                return { primary: 'Contest', label: 'prize pool' };
            }

            const gross = Number(campaign.contest_details.prize_amount ?? 0);
            const runnerUp = Number(
                campaign.contest_details.runner_up_prize ?? 0,
            );

            return {
                primary: formatUsdCompact(netAmount(gross, pct)),
                label: 'you keep if you win',
                secondary:
                    runnerUp > 0
                        ? `+ ${formatUsdCompact(netAmount(runnerUp, pct))} runner-up`
                        : `${formatUsdCompact(gross)} prize`,
            };
        }

        case 'ripple': {
            if (!campaign.ripple_details) {
                return { primary: 'Ripple', label: 'pay per view' };
            }

            const upfrontGross = Number(
                campaign.ripple_details.initial_fee ?? 0,
            );
            const upfrontNet = netAmount(upfrontGross, pct);
            const rpmNet = netAmount(campaign.ripple_details.rpm_rate, pct);
            const pool = `${formatUsdCompact(campaign.ripple_details.total_budget)} pool`;

            if (upfrontGross <= 0) {
                return {
                    primary: `${formatUsdCompact(rpmNet)} / 1K`,
                    label: 'per verified views',
                    secondary: pool,
                };
            }

            return {
                primary: `${formatUsdCompact(upfrontNet)} + views`,
                label: `${formatUsdCompact(rpmNet)} / 1K verified views`,
                secondary: pool,
            };
        }

        case 'pitch': {
            const maxBid = Number(campaign.pitch_details?.max_bid ?? 0);
            const budgetCap = Number(campaign.pitch_details?.budget_cap ?? 0);

            if (maxBid > 0) {
                return {
                    primary: `Up to ${formatUsdCompact(netAmount(maxBid, pct))}`,
                    label: 'take-home per pitch',
                    secondary:
                        budgetCap > 0
                            ? `${formatUsdCompact(budgetCap)} cap`
                            : undefined,
                };
            }

            if (budgetCap > 0) {
                return {
                    primary: `Up to ${formatUsdCompact(netAmount(budgetCap, pct))}`,
                    label: 'open creator bids',
                    secondary: `${formatUsdCompact(budgetCap)} cap`,
                };
            }

            return {
                primary: 'Name your rate',
                label: 'open creator bids',
            };
        }

        default:
            return { primary: 'View deal', label: '' };
    }
}

function EntryStatusBadge({
    hasEntry,
    appStatus,
}: {
    hasEntry: boolean;
    appStatus?: string;
}) {
    if (hasEntry) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-0.5 text-xs font-medium text-white shadow-sm">
                <CheckCircle2 className="size-3" />
                Entered
            </span>
        );
    }

    if (appStatus) {
        const isPending = appStatus === 'pending';

        return (
            <span
                className={cn(
                    'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium shadow-sm',
                    isPending
                        ? 'bg-amber-400 text-amber-950'
                        : appStatus === 'approved'
                          ? 'bg-sky-600 text-white'
                          : 'bg-zinc-600 text-white',
                )}
            >
                <Clock className="size-3" />
                {appStatus.charAt(0).toUpperCase() + appStatus.slice(1)}
            </span>
        );
    }

    return null;
}

function resolveBrandLogo(logo: string | null | undefined): string | null {
    if (!logo) {
        return null;
    }

    if (logo.startsWith('http://') || logo.startsWith('https://')) {
        return logo;
    }

    if (logo.startsWith('/')) {
        return logo;
    }

    return null;
}

type Props = {
    campaign: Campaign;
    href: string;
    enteredCampaignIds: string[];
    applicationStatuses: Record<string, string>;
};

/**
 * Creator discovery campaign card: uncluttered 16:10 visual cover, clear
 * title & brief, dedicated take-home payout strip with escrow verification,
 * and scannable platform / competition / deadline footer.
 */
export function CampaignCard({
    campaign,
    href,
    enteredCampaignIds,
    applicationStatuses,
}: Props) {
    const TypeIcon = TYPE_ICONS[campaign.type] ?? Trophy;
    const payout = payoutCallout(campaign);
    const deadline = formatDeadlineMeta(campaign.deadline);
    const brandName = campaign.brand?.company_name ?? 'Brand';
    const brandInitial = brandName.charAt(0).toUpperCase();
    const brandLogo = resolveBrandLogo(campaign.brand?.logo);
    const briefText = stripHtml(campaign.brief);

    const hasEntry = enteredCampaignIds.includes(campaign.id);
    const appStatus =
        campaign.type === 'pitch'
            ? applicationStatuses[campaign.id]
            : undefined;
    const hasPersonalStatus = hasEntry || Boolean(appStatus);
    const funded = isEscrowFunded(campaign);
    const entriesCount = campaign.entries_count ?? 0;

    const platforms = campaign.platforms ?? [];
    const visiblePlatforms = platforms.slice(0, 3);
    const overflowPlatforms = platforms.length - visiblePlatforms.length;
    const primaryContentType = campaign.content_types?.[0];
    const deadlineLabel = campaign.deadline
        ? deadline.shortLabel
        : 'No deadline';

    return (
        <Link href={href} className="group block h-full focus:outline-none">
            <Card className="flex h-full flex-col gap-0 overflow-hidden border-border/80 bg-card py-0 transition-all duration-200 group-hover:-translate-y-0.5 group-hover:border-primary/40 group-hover:shadow-lg group-focus-visible:ring-2 group-focus-visible:ring-primary">
                {/* Visual cover */}
                <div className="relative overflow-hidden">
                    <CampaignThumbnail
                        thumbnailUrl={campaign.thumbnail_url}
                        title={campaign.title}
                        type={campaign.type}
                        className="aspect-[16/10] border-b border-border/50 transition-transform duration-300 group-hover:scale-[1.03]"
                        topOverlay={
                            <>
                                <Badge
                                    variant="secondary"
                                    className="gap-1 border-0 bg-black/65 text-xs font-medium text-white backdrop-blur-md hover:bg-black/65"
                                >
                                    <TypeIcon className="size-3" />
                                    {campaignTypeLabel(campaign.type)}
                                </Badge>

                                {hasPersonalStatus ? (
                                    <EntryStatusBadge
                                        hasEntry={hasEntry}
                                        appStatus={appStatus}
                                    />
                                ) : campaign.product_policy ? (
                                    <FreeProductBadge
                                        method={
                                            campaign.product_policy
                                                .fulfillment_method
                                        }
                                    />
                                ) : null}
                            </>
                        }
                    />
                    <div
                        aria-hidden
                        className="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t from-black/60 via-black/20 to-transparent"
                    />
                    {/* Brand attribution overlaid cleanly bottom-left */}
                    <div className="pointer-events-none absolute right-3 bottom-2.5 left-3 flex items-center gap-2">
                        {brandLogo ? (
                            <img
                                src={brandLogo}
                                alt=""
                                className="size-6 shrink-0 rounded-full border border-white/30 bg-white object-cover shadow-xs"
                            />
                        ) : (
                            <span className="flex size-6 shrink-0 items-center justify-center rounded-full border border-white/30 bg-black/60 text-[11px] font-semibold text-white backdrop-blur-sm">
                                {brandInitial}
                            </span>
                        )}
                        <span className="truncate text-xs font-medium text-white drop-shadow-xs">
                            {brandName}
                        </span>
                    </div>
                </div>

                {/* Card body */}
                <div className="flex flex-1 flex-col p-4">
                    <h3 className="line-clamp-1 text-[15px] leading-snug font-semibold tracking-tight text-foreground transition-colors group-hover:text-primary">
                        {campaign.title}
                    </h3>

                    <p className="mt-1 line-clamp-2 min-h-[2.25rem] text-xs leading-relaxed text-muted-foreground">
                        {briefText ||
                            'View the full brief and creative requirements.'}
                    </p>

                    {/* Take-home payout callout + escrow trust signal */}
                    <div className="mt-3.5 rounded-xl border border-border/60 bg-muted/40 px-3 py-2.5">
                        <div className="flex items-center justify-between gap-2">
                            <p className="truncate text-base font-bold tracking-tight text-foreground tabular-nums">
                                {payout.primary}
                            </p>
                            {funded && (
                                <span
                                    title="The brand has already deposited this campaign's budget into escrow."
                                    className="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-[11px] font-medium text-emerald-700 dark:text-emerald-400"
                                >
                                    <ShieldCheck className="size-3" />
                                    Escrow
                                </span>
                            )}
                        </div>
                        <div className="mt-0.5 flex items-baseline justify-between gap-2">
                            {payout.label && (
                                <p className="truncate text-[11px] font-medium text-emerald-700 dark:text-emerald-400">
                                    {payout.label}
                                </p>
                            )}
                            {payout.secondary && (
                                <span className="shrink-0 text-[11px] text-muted-foreground tabular-nums">
                                    {payout.secondary}
                                </span>
                            )}
                        </div>
                    </div>

                    {/* Footer pinned to bottom */}
                    <div className="mt-auto space-y-2.5 pt-3.5">
                        {(visiblePlatforms.length > 0 ||
                            primaryContentType ||
                            (hasPersonalStatus && campaign.product_policy)) && (
                            <div className="flex flex-wrap items-center gap-1">
                                {visiblePlatforms.map((p) => (
                                    <Badge
                                        key={p.id}
                                        variant="secondary"
                                        className="px-2 py-0.5 text-[11px] font-normal"
                                    >
                                        {p.name}
                                    </Badge>
                                ))}
                                {overflowPlatforms > 0 && (
                                    <Badge
                                        variant="secondary"
                                        className="px-1.5 py-0.5 text-[11px] font-normal text-muted-foreground"
                                    >
                                        +{overflowPlatforms}
                                    </Badge>
                                )}
                                {primaryContentType && (
                                    <Badge
                                        variant="outline"
                                        className="px-2 py-0.5 text-[11px] font-normal text-muted-foreground"
                                    >
                                        {primaryContentType.name}
                                    </Badge>
                                )}
                                {hasPersonalStatus &&
                                    campaign.product_policy && (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-violet-500/10 px-2 py-0.5 text-[11px] font-medium text-violet-700 dark:text-violet-300">
                                            <Package className="size-3" />
                                            Product
                                        </span>
                                    )}
                            </div>
                        )}

                        <div className="flex items-center justify-between border-t border-border/60 pt-2.5 text-xs text-muted-foreground">
                            {campaign.max_creators ? (
                                <span className="inline-flex items-center gap-1 tabular-nums">
                                    <Users className="size-3.5" />
                                    {entriesCount} / {campaign.max_creators}{' '}
                                    spots
                                </span>
                            ) : entriesCount === 0 ? (
                                <span className="inline-flex items-center gap-1 font-medium text-primary">
                                    <Sparkles className="size-3.5" />
                                    Be first to enter
                                </span>
                            ) : (
                                <span className="inline-flex items-center gap-1 tabular-nums">
                                    <Users className="size-3.5" />
                                    {entriesCount}{' '}
                                    {entriesCount === 1 ? 'entry' : 'entries'}
                                </span>
                            )}

                            <span
                                className={cn(
                                    'inline-flex shrink-0 items-center gap-1 font-medium',
                                    deadline.urgent &&
                                        'text-amber-600 dark:text-amber-400',
                                )}
                            >
                                <Calendar className="size-3.5" />
                                {deadlineLabel}
                            </span>
                        </div>
                    </div>
                </div>
            </Card>
        </Link>
    );
}
