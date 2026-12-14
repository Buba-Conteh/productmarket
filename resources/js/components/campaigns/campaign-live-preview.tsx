import {
    Calendar,
    Megaphone,
    Package,
    ShieldCheck,
    Sparkles,
    TrendingUp,
    Trophy,
    Users,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import {
    estimateEscrowDeposit,
    formatDeadlineMeta,
    formatUsdCompact,
    stripHtml,
} from '@/lib/campaign-format';
import { campaignTypeGradient, campaignTypeLabel } from '@/lib/campaign-type';
import { netAmount } from '@/lib/creator-pay';
import { cn } from '@/lib/utils';
import type { CampaignFormData, Platform } from '@/types';

type Props = {
    form: CampaignFormData;
    thumbnailPreview: string | null;
    platforms: Platform[];
    hasFreeProduct: boolean;
    platformFeePct?: number;
};

const TYPE_ICONS: Record<string, React.ElementType> = {
    contest: Trophy,
    ripple: TrendingUp,
    pitch: Megaphone,
};

/**
 * Sticky desktop preview card in the brand campaign creation wizard: shows
 * exactly how the campaign will look to creators + real-time escrow math.
 */
export function CampaignLivePreview({
    form,
    thumbnailPreview,
    platforms,
    hasFreeProduct,
    platformFeePct = 15,
}: Props) {
    const TypeIcon = TYPE_ICONS[form.type] ?? Trophy;
    const selectedPlatforms = platforms.filter((p) =>
        form.platform_ids.includes(p.id),
    );
    const deadline = formatDeadlineMeta(form.deadline || null);
    const escrow = estimateEscrowDeposit(form);

    const previewPayout = (() => {
        if (form.type === 'contest' && Number(form.prize_amount) > 0) {
            return {
                net: formatUsdCompact(
                    netAmount(form.prize_amount, platformFeePct),
                ),
                sub: 'winner take-home',
            };
        }

        if (form.type === 'ripple' && Number(form.initial_fee) > 0) {
            return {
                net: formatUsdCompact(
                    netAmount(form.initial_fee, platformFeePct),
                ),
                sub: Number(form.rpm_rate)
                    ? `upfront + ${formatUsdCompact(netAmount(form.rpm_rate, platformFeePct))}/1K views`
                    : 'upfront + views',
            };
        }

        if (form.type === 'pitch' && Number(form.max_bid) > 0) {
            return {
                net: `Up to ${formatUsdCompact(netAmount(form.max_bid, platformFeePct))}`,
                sub: 'creator take-home',
            };
        }

        return null;
    })();

    const cleanBrief = stripHtml(form.brief);

    return (
        <div className="space-y-4">
            <div className="flex items-center justify-between">
                <span className="inline-flex items-center gap-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    <Sparkles className="size-3.5 text-primary" />
                    Creator feed preview
                </span>
                <span className="text-[11px] text-muted-foreground">
                    Updates live
                </span>
            </div>

            {/* Simulated Creator Discover Card */}
            <Card className="gap-0 overflow-hidden border py-0 shadow-sm">
                <div className="relative aspect-[16/10] w-full overflow-hidden border-b border-border/50">
                    {thumbnailPreview ? (
                        <img
                            src={thumbnailPreview}
                            alt="Campaign cover preview"
                            className="h-full w-full object-cover"
                        />
                    ) : (
                        <div
                            className={cn(
                                'flex h-full w-full flex-col items-center justify-center gap-1.5 bg-gradient-to-br text-white/75',
                                campaignTypeGradient(form.type),
                            )}
                        >
                            <TypeIcon className="size-8 opacity-40" />
                            <span className="text-xs font-medium opacity-75">
                                Add a cover on Step 3
                            </span>
                        </div>
                    )}
                    <div
                        aria-hidden
                        className="absolute inset-0 bg-gradient-to-t from-black/55 via-transparent to-black/20"
                    />
                    <div className="absolute top-2.5 right-2.5 left-2.5 flex flex-wrap items-center gap-1.5">
                        <Badge
                            variant="secondary"
                            className="gap-1 border-0 bg-black/55 text-[11px] text-white backdrop-blur-sm hover:bg-black/55"
                        >
                            <TypeIcon className="size-3" />
                            {campaignTypeLabel(form.type)}
                        </Badge>
                        {hasFreeProduct && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-violet-600 px-2 py-0.5 text-[11px] font-medium text-white shadow">
                                <Package className="size-3" />
                                Free product
                            </span>
                        )}
                    </div>
                    {previewPayout && (
                        <div className="absolute right-2.5 bottom-2.5 left-2.5 flex items-end justify-between">
                            <div className="rounded-lg bg-black/65 px-2.5 py-1 text-white backdrop-blur-md">
                                <span className="text-sm font-semibold tabular-nums">
                                    {previewPayout.net}
                                </span>
                                <span className="ml-1.5 text-[11px] text-white/80">
                                    {previewPayout.sub}
                                </span>
                            </div>
                        </div>
                    )}
                </div>

                <CardContent className="space-y-3 p-4">
                    <div>
                        <p className="line-clamp-1 font-semibold text-foreground">
                            {form.title.trim() || 'Your campaign title'}
                        </p>
                        <p className="mt-1 line-clamp-2 text-xs leading-relaxed text-muted-foreground">
                            {cleanBrief ||
                                'Your campaign brief summary will appear here so creators know what to film.'}
                        </p>
                    </div>

                    <div className="flex items-center justify-between border-t pt-2.5 text-xs text-muted-foreground">
                        <span className="inline-flex items-center gap-1">
                            <Users className="size-3.5" />
                            {form.max_creators
                                ? `0 / ${form.max_creators} spots`
                                : 'Open entries'}
                        </span>
                        <span className="inline-flex items-center gap-1">
                            <Calendar className="size-3.5" />
                            {deadline.shortLabel}
                        </span>
                    </div>

                    {selectedPlatforms.length > 0 && (
                        <div className="flex flex-wrap gap-1">
                            {selectedPlatforms.map((p) => (
                                <Badge
                                    key={p.id}
                                    variant="secondary"
                                    className="text-[11px] font-normal"
                                >
                                    {p.name}
                                </Badge>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Real-time escrow & fee summary */}
            <Card className="bg-muted/30">
                <CardHeader className="pb-2">
                    <CardTitle className="flex items-center gap-2 text-sm">
                        <ShieldCheck className="size-4 text-emerald-600" />
                        Escrow & payout estimate
                    </CardTitle>
                </CardHeader>
                <CardContent className="space-y-2 text-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-muted-foreground">
                            Escrow deposit on publish
                        </span>
                        <span className="font-semibold text-foreground tabular-nums">
                            {escrow > 0 ? formatUsdCompact(escrow) : '—'}
                        </span>
                    </div>
                    <div className="flex items-center justify-between">
                        <span className="text-muted-foreground">
                            Platform fee (deducted from payouts)
                        </span>
                        <span className="font-medium tabular-nums">
                            {platformFeePct}%
                        </span>
                    </div>
                    {form.ad_usage_rights && (
                        <>
                            <Separator />
                            <p className="text-[11px] text-amber-700 dark:text-amber-400">
                                Creators must accept full ad usage rights before
                                entering.
                            </p>
                        </>
                    )}
                    <Separator />
                    <p className="leading-relaxed text-muted-foreground">
                        Saving creates a draft — your card is only charged when
                        you publish.
                    </p>
                </CardContent>
            </Card>
        </div>
    );
}
