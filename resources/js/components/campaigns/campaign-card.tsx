import { Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    Calendar,
    CheckCircle2,
    Clock,
    Megaphone,
    TrendingUp,
    Trophy,
    Users,
} from 'lucide-react';
import { CampaignThumbnail } from '@/components/campaigns/campaign-thumbnail';
import { EscrowFundedBadge } from '@/components/campaigns/escrow-funded-badge';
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
    gross?: string;
} {
    const pct = feePct(campaign);

    switch (campaign.type) {
        case 'contest': {
            if (!campaign.contest_details) {
                return { primary: 'Contest', label: 'prize pool' };
            }

            const gross = Number(campaign.contest_details.prize_amount);

            return {
                primary: formatUsdCompact(netAmount(gross, pct)),
                label: 'you keep if you win',
                gross: `${formatUsdCompact(gross)} prize`,
            };
        }

        case 'ripple': {
            if (!campaign.ripple_details) {
                return { primary: 'Ripple', label: 'pay per view' };
            }

            const upfrontNet = netAmount(
                campaign.ripple_details.initial_fee,
                pct,
            );
            const rpmNet = netAmount(campaign.ripple_details.rpm_rate, pct);

            return {
                primary: `${formatUsdCompact(upfrontNet)} + views`,
                label: `${formatUsdCompact(rpmNet)} / 1K verified views`,
                gross: `${formatUsdCompact(campaign.ripple_details.total_budget)} pool`,
            };
        }

        case 'pitch': {
            const maxBid = campaign.pitch_details?.max_bid;
            const budgetCap = campaign.pitch_details?.budget_cap;

            if (maxBid) {
                return {
                    primary: `Up to ${formatUsdCompact(netAmount(maxBid, pct))}`,
                    label: 'take-home per pitch',
                    gross: budgetCap
                        ? `${formatUsdCompact(budgetCap)} cap`
                        : undefined,
                };
            }

            if (budgetCap) {
                return {
                    primary: `Up to ${formatUsdCompact(budgetCap)}`,
                    label: 'open creator bids',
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
    campaignId,
    campaignType,
    enteredCampaignIds,
    applicationStatuses,
}: {
    campaignId: string;
    campaignType: string;
    enteredCampaignIds: string[];
    applicationStatuses: Record<string, string>;
}) {
    const hasEntry = enteredCampaignIds.includes(campaignId);
    const appStatus = applicationStatuses[campaignId];

    if (hasEntry) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-0.5 text-xs font-medium text-white shadow-sm">
                <CheckCircle2 className="size-3" />
                Entered
            </span>
        );
    }

    if (campaignType === 'pitch' && appStatus) {
        const isPending = appStatus === 'pending';

        return (
            <span
                className={cn(
                    'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium shadow-sm',
                    isPending
                        ? 'bg-amber-400 text-amber-950'
                        : appStatus === 'approved'
                          ? 'bg-sky-600 text-white'
                          : 'bg-zinc-500 text-white',
                )}
            >
                <Clock className="size-3" />
                {appStatus.charAt(0).toUpperCase() + appStatus.slice(1)}
            </span>
        );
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
 * Creator discovery campaign card: 16:10 visual cover, trust badges, clear
 * take-home payout strip, urgency countdown, and consistent card alignment.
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
    const briefText = stripHtml(campaign.brief);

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
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <Badge
                                        variant="secondary"
                                        className="gap-1 border-0 bg-black/60 text-xs font-medium text-white backdrop-blur-md hover:bg-black/60"
                                    >
                                        <TypeIcon className="size-3" />
                                        {campaignTypeLabel(campaign.type)}
                                    </Badge>
                                    {isEscrowFunded(campaign) && (
                                        <EscrowFundedBadge />
                                    )}
                                    {campaign.product_policy && (
                                        <FreeProductBadge
                                            method={
                                                campaign.product_policy
                                                    .fulfillment_method
                                            }
                                        />
                                    )}
                                </div>
                                <EntryStatusBadge
                                    campaignId={campaign.id}
                                    campaignType={campaign.type}
                                    enteredCampaignIds={enteredCampaignIds}
                                    applicationStatuses={applicationStatuses}
                                />
                            </>
                        }
                    />
                    <div
                        aria-hidden
                        className="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t from-black/55 to-transparent"
                    />
                    {/* Brand pill overlaid cleanly on bottom-left of cover */}
                    <div className="pointer-events-none absolute bottom-2.5 left-3 flex items-center gap-2">
                        <span className="flex size-6 items-center justify-center rounded-full border border-white/30 bg-black/60 text-[11px] font-semibold text-white backdrop-blur-sm">
                            {brandInitial}
                        </span>
                        <span className="max-w-[180px] truncate text-xs font-medium text-white drop-shadow-sm">
                            {brandName}
                        </span>
                    </div>
                </div>

                {/* Card body */}
                <div className="flex flex-1 flex-col p-4">
                    {/* Prominent take-home payout strip */}
                    <div className="mb-3 flex items-baseline justify-between gap-2 rounded-xl bg-muted/50 px-3 py-2">
                        <div className="min-w-0">
                            <p className="truncate text-base font-bold tracking-tight text-foreground tabular-nums">
                                {payout.primary}
                            </p>
                            {payout.label && (
                                <p className="truncate text-[11px] font-medium text-emerald-700 dark:text-emerald-400">
                                    {payout.label}
                                </p>
                            )}
                        </div>
                        {payout.gross && (
                            <span className="shrink-0 text-[11px] font-medium text-muted-foreground tabular-nums">
                                {payout.gross}
                            </span>
                        )}
                    </div>

                    <div className="flex items-start justify-between gap-2">
                        <h3 className="line-clamp-1 text-base font-semibold tracking-tight text-foreground transition-colors group-hover:text-primary">
                            {campaign.title}
                        </h3>
                        <ArrowUpRight className="mt-0.5 size-4 shrink-0 text-muted-foreground/60 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-primary" />
                    </div>

                    <p className="mt-1.5 line-clamp-2 text-xs leading-relaxed text-muted-foreground">
                        {briefText}
                    </p>

                    {/* Footer pinned to bottom */}
                    <div className="mt-auto space-y-2.5 pt-4">
                        {campaign.platforms &&
                            campaign.platforms.length > 0 && (
                                <div className="flex flex-wrap gap-1">
                                    {campaign.platforms.map((p) => (
                                        <Badge
                                            key={p.id}
                                            variant="secondary"
                                            className="px-2 py-0.5 text-[11px] font-normal"
                                        >
                                            {p.name}
                                        </Badge>
                                    ))}
                                </div>
                            )}

                        <div className="flex items-center justify-between border-t pt-2.5 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-1 tabular-nums">
                                <Users className="size-3.5" />
                                {campaign.entries_count ?? 0}{' '}
                                {(campaign.entries_count ?? 0) === 1
                                    ? 'entry'
                                    : 'entries'}
                                {campaign.max_creators
                                    ? ` / ${campaign.max_creators}`
                                    : ''}
                            </span>
                            <span
                                className={cn(
                                    'inline-flex items-center gap-1 font-medium',
                                    deadline.urgent &&
                                        'text-amber-600 dark:text-amber-400',
                                )}
                            >
                                <Calendar className="size-3.5" />
                                {deadline.shortLabel}
                            </span>
                        </div>
                    </div>
                </div>
            </Card>
        </Link>
    );
}
