import { Megaphone, TrendingUp, Trophy } from 'lucide-react';
import type { ReactNode } from 'react';
import { EscrowFundedBadge } from '@/components/campaigns/escrow-funded-badge';
import { FreeProductBadge } from '@/components/campaigns/free-product-badge';
import { Badge } from '@/components/ui/badge';
import {
    campaignStatusStyle,
    campaignTypeGradient,
    campaignTypeLabel,
} from '@/lib/campaign-type';
import { isEscrowFunded } from '@/lib/creator-pay';
import { cn } from '@/lib/utils';
import type { Campaign } from '@/types';

export type HeroStat = {
    label: string;
    value: string;
    sublabel?: string;
    accent?: 'default' | 'positive' | 'urgent';
};

type Props = {
    campaign: Campaign;
    /** Show brand status pill (Draft / Active / Closed / etc.). */
    showStatus?: boolean;
    /** Brand name display for creator-side pages. */
    showBrand?: boolean;
    /** Action buttons rendered top-right in the hero body. */
    actions?: ReactNode;
    /** Key summary metrics strip along the bottom of the hero card. */
    stats: HeroStat[];
};

const TYPE_ICONS: Record<string, React.ElementType> = {
    contest: Trophy,
    ripple: TrendingUp,
    pitch: Megaphone,
};

/**
 * Editorial hero header shared by Creator and Brand campaign detail pages:
 * cover banner, trust/type badges, title, actions, and a 4-column metric bar.
 */
export function CampaignHero({
    campaign,
    showStatus = false,
    showBrand = false,
    actions,
    stats,
}: Props) {
    const TypeIcon = TYPE_ICONS[campaign.type] ?? Trophy;
    const brandInitial = (campaign.brand?.company_name ?? campaign.title)
        .charAt(0)
        .toUpperCase();

    return (
        <section className="overflow-hidden rounded-2xl border bg-card shadow-xs">
            {/* Cover banner */}
            <div className="relative h-44 w-full overflow-hidden sm:h-56">
                {campaign.thumbnail_url ? (
                    <img
                        src={campaign.thumbnail_url}
                        alt={campaign.title}
                        className="h-full w-full object-cover"
                    />
                ) : (
                    <div
                        className={cn(
                            'flex h-full w-full items-center justify-center bg-gradient-to-br',
                            campaignTypeGradient(campaign.type),
                        )}
                    >
                        <TypeIcon className="size-16 text-white/15" />
                    </div>
                )}

                <div
                    aria-hidden
                    className="absolute inset-0 bg-gradient-to-t from-black/60 via-black/15 to-transparent"
                />

                {/* Top overlay badges */}
                <div className="absolute top-3 right-3 left-3 flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Badge
                            variant="secondary"
                            className="gap-1.5 border-0 bg-black/55 px-2.5 py-1 text-xs font-medium text-white backdrop-blur-md hover:bg-black/55"
                        >
                            <TypeIcon className="size-3.5" />
                            {campaignTypeLabel(campaign.type)}
                        </Badge>
                        {isEscrowFunded(campaign) && <EscrowFundedBadge />}
                        {campaign.product_policy && (
                            <FreeProductBadge
                                method={
                                    campaign.product_policy.fulfillment_method
                                }
                            />
                        )}
                        {campaign.ad_usage_rights && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/90 px-2.5 py-0.5 text-xs font-medium text-white shadow backdrop-blur-sm">
                                Ad usage rights
                            </span>
                        )}
                    </div>

                    {showStatus && (
                        <span
                            className={cn(
                                'rounded-full bg-background/95 px-2.5 py-1 text-xs font-semibold capitalize shadow-sm ring-1 backdrop-blur-sm ring-inset',
                                campaignStatusStyle(campaign.status),
                            )}
                        >
                            {campaign.status.replace('_', ' ')}
                        </span>
                    )}
                </div>

                {/* Brand pill anchored bottom-left of cover on creator view */}
                {showBrand && campaign.brand && (
                    <div className="absolute bottom-3 left-4 flex items-center gap-2.5">
                        <span className="flex size-8 items-center justify-center rounded-full border border-white/30 bg-black/55 text-xs font-semibold text-white backdrop-blur-md">
                            {brandInitial}
                        </span>
                        <span className="text-sm font-medium text-white drop-shadow-sm">
                            {campaign.brand.company_name}
                        </span>
                    </div>
                )}
            </div>

            {/* Title & actions */}
            <div className="flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-start sm:p-6">
                <div className="min-w-0 space-y-1.5">
                    <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                        {campaign.title}
                    </h1>
                    {campaign.platforms && campaign.platforms.length > 0 && (
                        <div className="flex flex-wrap items-center gap-1.5 pt-1">
                            {campaign.platforms.map((platform) => (
                                <Badge
                                    key={platform.id}
                                    variant="secondary"
                                    className="text-xs font-normal"
                                >
                                    {platform.name}
                                </Badge>
                            ))}
                            {campaign.content_types?.map((ct) => (
                                <Badge
                                    key={ct.id}
                                    variant="outline"
                                    className="text-xs font-normal text-muted-foreground"
                                >
                                    {ct.name}
                                </Badge>
                            ))}
                        </div>
                    )}
                </div>

                {actions && (
                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                        {actions}
                    </div>
                )}
            </div>

            {/* 4-column metric bar */}
            {stats.length > 0 && (
                <div className="grid grid-cols-2 divide-x divide-y border-t bg-muted/25 sm:grid-cols-4 sm:divide-y-0">
                    {stats.map((stat) => (
                        <div key={stat.label} className="px-4 py-3.5 sm:px-5">
                            <p className="text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
                                {stat.label}
                            </p>
                            <p
                                className={cn(
                                    'mt-0.5 text-base font-semibold tabular-nums sm:text-lg',
                                    stat.accent === 'positive' &&
                                        'text-emerald-600 dark:text-emerald-400',
                                    stat.accent === 'urgent' &&
                                        'text-amber-600 dark:text-amber-400',
                                )}
                            >
                                {stat.value}
                            </p>
                            {stat.sublabel && (
                                <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                    {stat.sublabel}
                                </p>
                            )}
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}
