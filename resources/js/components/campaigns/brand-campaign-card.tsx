import { Link } from '@inertiajs/react';
import {
    Calendar,
    CheckCircle2,
    FileEdit,
    Megaphone,
    Settings2,
    TrendingUp,
    Trophy,
    Users,
} from 'lucide-react';
import { CampaignStatusBadge } from '@/components/campaigns/campaign-status-badge';
import { CampaignThumbnail } from '@/components/campaigns/campaign-thumbnail';
import { FreeProductBadge } from '@/components/campaigns/free-product-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    campaignBudgetSummary,
    formatDeadlineMeta,
    formatUsdCompact,
} from '@/lib/campaign-format';
import { campaignTypeLabel } from '@/lib/campaign-type';
import { cn } from '@/lib/utils';
import type { Campaign } from '@/types';

const TYPE_ICONS: Record<string, React.ElementType> = {
    contest: Trophy,
    ripple: TrendingUp,
    pitch: Megaphone,
};

type Props = {
    campaign: Campaign;
};

/**
 * Brand campaign grid card: flush 16:10 cover, high-contrast status badge,
 * single budget + entry metric strip, incremental budget-spent bar (only for
 * active/closed Ripple & Pitch), and status-aware actions.
 */
export function BrandCampaignCard({ campaign }: Props) {
    const TypeIcon = TYPE_ICONS[campaign.type] ?? Trophy;
    const budget = campaignBudgetSummary(campaign);
    const deadline = formatDeadlineMeta(campaign.deadline);

    const isDraft = campaign.status === 'draft';
    const isCancelled = campaign.status === 'cancelled';
    const isCompleted = campaign.status === 'completed';
    const isTerminal = isCancelled || isCompleted;
    const isRunning =
        campaign.status === 'active' || campaign.status === 'closed';

    const entriesCount = campaign.entries_count ?? 0;
    const pendingCount = campaign.pending_entries_count ?? 0;

    const escrow = campaign.escrow_transaction;
    const held = Number(escrow?.total_held ?? 0);
    const released = Number(escrow?.total_released ?? 0);
    const showBudgetProgress =
        campaign.type !== 'contest' && isRunning && held > 0;
    const spentPct =
        held > 0 ? Math.min(100, Math.round((released / held) * 100)) : 0;

    const primaryHref = isDraft
        ? `/campaigns/${campaign.id}/edit`
        : `/campaigns/${campaign.id}`;

    const deadlineLabel = campaign.deadline
        ? deadline.shortLabel
        : 'No deadline';

    return (
        <Card className="group flex h-full flex-col gap-0 overflow-hidden border-border/80 py-0 transition-all duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-lg">
            <Link href={primaryHref} className="block overflow-hidden">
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
                                    className="gap-1 border-0 bg-black/65 text-xs font-medium text-white backdrop-blur-md hover:bg-black/65"
                                >
                                    <TypeIcon className="size-3" />
                                    {campaignTypeLabel(campaign.type)}
                                </Badge>
                                {campaign.product_policy && (
                                    <FreeProductBadge
                                        method={
                                            campaign.product_policy
                                                .fulfillment_method
                                        }
                                    />
                                )}
                            </div>
                            <CampaignStatusBadge status={campaign.status} />
                        </>
                    }
                />
            </Link>

            <div className="flex flex-1 flex-col p-4">
                <Link
                    href={primaryHref}
                    className="group/title block focus:outline-none"
                >
                    <h3 className="line-clamp-1 text-base font-semibold tracking-tight text-foreground transition-colors group-hover/title:text-primary">
                        {campaign.title}
                    </h3>
                </Link>

                {/* Budget & entries highlight */}
                <div className="mt-3 flex items-center justify-between gap-3 rounded-xl bg-muted/45 px-3 py-2.5">
                    <div className="min-w-0">
                        <p className="text-base font-bold text-foreground tabular-nums">
                            {budget.amount}
                        </p>
                        <p className="truncate text-[11px] text-muted-foreground">
                            {budget.caption}
                        </p>
                    </div>

                    {!isDraft && (
                        <div className="shrink-0 text-right">
                            {isRunning && pendingCount > 0 ? (
                                <>
                                    <p className="inline-flex items-center gap-1.5 text-sm font-semibold text-amber-600 tabular-nums dark:text-amber-400">
                                        <span
                                            aria-hidden
                                            className="size-1.5 rounded-full bg-amber-500"
                                        />
                                        {pendingCount}
                                    </p>
                                    <p className="text-[11px] text-muted-foreground">
                                        to review
                                    </p>
                                </>
                            ) : (
                                <>
                                    <p className="inline-flex items-center gap-1 text-sm font-semibold text-foreground tabular-nums">
                                        <Users className="size-3.5 text-muted-foreground" />
                                        {entriesCount}
                                    </p>
                                    <p className="text-[11px] text-muted-foreground">
                                        {entriesCount === 1
                                            ? 'entry'
                                            : 'entries'}
                                    </p>
                                </>
                            )}
                        </div>
                    )}
                </div>

                {/* Incremental spend progress (Ripple & Pitch while running) */}
                {showBudgetProgress && (
                    <div className="mt-3 space-y-1.5">
                        <div className="flex items-center justify-between text-[11px] text-muted-foreground">
                            <span>Budget spent</span>
                            <span className="font-medium text-foreground tabular-nums">
                                {formatUsdCompact(released)} /{' '}
                                {formatUsdCompact(held)}
                            </span>
                        </div>
                        <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                            <div
                                className="h-full rounded-full bg-emerald-500 transition-all"
                                style={{ width: `${spentPct}%` }}
                            />
                        </div>
                    </div>
                )}

                {/* Platforms, deadline & status-aware footer */}
                <div className="mt-auto space-y-3 pt-3.5">
                    <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                        <div className="flex min-w-0 flex-wrap gap-1">
                            {campaign.platforms?.slice(0, 3).map((p) => (
                                <Badge
                                    key={p.id}
                                    variant="secondary"
                                    className="px-2 py-0.5 text-[11px] font-normal"
                                >
                                    {p.name}
                                </Badge>
                            ))}
                        </div>
                        {!isTerminal && (
                            <span
                                className={cn(
                                    'inline-flex shrink-0 items-center gap-1 font-medium',
                                    deadline.urgent &&
                                        campaign.status === 'active' &&
                                        'text-amber-600 dark:text-amber-400',
                                )}
                            >
                                <Calendar className="size-3.5" />
                                {deadlineLabel}
                            </span>
                        )}
                    </div>

                    <div className="flex items-center gap-2 border-t pt-3">
                        {isDraft ? (
                            <Button
                                asChild
                                size="sm"
                                variant="default"
                                className="w-full gap-1.5"
                            >
                                <Link href={`/campaigns/${campaign.id}/edit`}>
                                    <FileEdit className="size-3.5" />
                                    Continue draft
                                </Link>
                            </Button>
                        ) : isCancelled ? (
                            <>
                                <Button
                                    asChild
                                    size="sm"
                                    variant="outline"
                                    className="flex-1 gap-1.5"
                                >
                                    <Link href={`/campaigns/${campaign.id}`}>
                                        <Settings2 className="size-3.5" />
                                        Manage campaign
                                    </Link>
                                </Button>
                                {entriesCount > 0 && (
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="ghost"
                                        className="px-3"
                                    >
                                        <Link
                                            href={`/campaigns/${campaign.id}/entries`}
                                        >
                                            Entries
                                        </Link>
                                    </Button>
                                )}
                            </>
                        ) : isCompleted ? (
                            <>
                                <Button
                                    asChild
                                    size="sm"
                                    variant="outline"
                                    className="flex-1 gap-1.5"
                                >
                                    <Link href={`/campaigns/${campaign.id}`}>
                                        <Trophy className="size-3.5" />
                                        View results
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    size="sm"
                                    variant="ghost"
                                    className="px-3"
                                >
                                    <Link
                                        href={`/campaigns/${campaign.id}/entries`}
                                    >
                                        Entries
                                    </Link>
                                </Button>
                            </>
                        ) : (
                            <>
                                <Button
                                    asChild
                                    size="sm"
                                    variant={
                                        pendingCount > 0 ? 'default' : 'outline'
                                    }
                                    className="flex-1 gap-1.5"
                                >
                                    <Link
                                        href={
                                            pendingCount > 0
                                                ? `/campaigns/${campaign.id}/entries?status=pending_review`
                                                : `/campaigns/${campaign.id}/entries`
                                        }
                                    >
                                        <CheckCircle2 className="size-3.5" />
                                        {pendingCount > 0
                                            ? 'Review entries'
                                            : 'Entries'}
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    size="sm"
                                    variant="ghost"
                                    className="px-3"
                                >
                                    <Link href={`/campaigns/${campaign.id}`}>
                                        Manage
                                    </Link>
                                </Button>
                            </>
                        )}
                    </div>
                </div>
            </div>
        </Card>
    );
}
