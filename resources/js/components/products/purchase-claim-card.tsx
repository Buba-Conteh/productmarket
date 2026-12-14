import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    ExternalLink,
    FileText,
    Receipt,
    Store,
    Truck,
    XCircle,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatUsd } from '@/lib/format';
import { formatShortDate } from '@/lib/product-fulfillment';
import type { ProductPurchaseClaim } from '@/types';

type Props = {
    claim: ProductPurchaseClaim;
    maxCap?: string | null;
    coversDelivery?: boolean;
};

function ClaimStatusBadge({
    status,
}: {
    status: ProductPurchaseClaim['status'];
}) {
    switch (status) {
        case 'approved':
            return (
                <Badge className="gap-1 rounded-full bg-emerald-500/15 text-emerald-700 hover:bg-emerald-500/15 dark:text-emerald-400">
                    <CheckCircle2 className="size-3" />
                    Expense approved
                </Badge>
            );
        case 'corrections_requested':
            return (
                <Badge className="gap-1 rounded-full bg-amber-500/15 text-amber-700 hover:bg-amber-500/15 dark:text-amber-400">
                    <AlertTriangle className="size-3" />
                    Corrections requested
                </Badge>
            );
        case 'rejected':
            return (
                <Badge className="gap-1 rounded-full bg-rose-500/15 text-rose-700 hover:bg-rose-500/15 dark:text-rose-400">
                    <XCircle className="size-3" />
                    Rejected
                </Badge>
            );
        default:
            return (
                <Badge className="gap-1 rounded-full bg-blue-500/15 text-blue-700 hover:bg-blue-500/15 dark:text-blue-400">
                    <Clock className="size-3" />
                    In review
                </Badge>
            );
    }
}

/**
 * Displays a creator's submitted itemized purchase receipt, breakdown,
 * private receipt link, brand review outcome, and reimbursement payout state.
 */
export function PurchaseClaimCard({
    claim,
    maxCap,
    coversDelivery = false,
}: Props) {
    const capNumber = maxCap ? Number(maxCap) : null;
    const exceedsCap =
        capNumber !== null &&
        capNumber > 0 &&
        Number(claim.claimed_total) > capNumber;

    return (
        <div className="space-y-3.5 rounded-xl border bg-muted/20 p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="space-y-0.5">
                    <p className="flex items-center gap-1.5 text-sm font-medium">
                        <Receipt className="size-4 text-primary" />
                        Purchase receipt
                    </p>
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted-foreground">
                        <span className="inline-flex items-center gap-1">
                            <Store className="size-3" />
                            {claim.purchase_channel}
                        </span>
                        <span>·</span>
                        <span>
                            {claim.is_local_purchase
                                ? 'Local store purchase'
                                : 'Online order'}
                        </span>
                        {claim.purchased_at && (
                            <>
                                <span>·</span>
                                <span>
                                    Bought {formatShortDate(claim.purchased_at)}
                                </span>
                            </>
                        )}
                    </p>
                </div>

                <ClaimStatusBadge status={claim.status} />
            </div>

            {/* Cost breakdown */}
            <dl className="divide-y rounded-lg border bg-background text-xs">
                <div className="flex items-center justify-between px-3 py-2">
                    <dt className="text-muted-foreground">Product subtotal</dt>
                    <dd className="font-medium tabular-nums">
                        {formatUsd(claim.product_subtotal)}
                    </dd>
                </div>
                <div className="flex items-center justify-between px-3 py-2">
                    <dt className="text-muted-foreground">Sales tax</dt>
                    <dd className="font-medium tabular-nums">
                        {formatUsd(claim.tax_amount)}
                    </dd>
                </div>
                {Number(claim.delivery_amount) > 0 && (
                    <div className="flex items-center justify-between px-3 py-2">
                        <dt className="text-muted-foreground">
                            Delivery / shipping
                            {!coversDelivery && (
                                <span className="ml-1 text-[11px] text-amber-600 dark:text-amber-400">
                                    (not covered by policy)
                                </span>
                            )}
                        </dt>
                        <dd className="font-medium tabular-nums">
                            {formatUsd(claim.delivery_amount)}
                        </dd>
                    </div>
                )}
                <div className="flex items-center justify-between bg-muted/30 px-3 py-2 font-medium">
                    <dt>Eligible claimed total ({claim.currency})</dt>
                    <dd className="tabular-nums">
                        {formatUsd(claim.claimed_total)}
                    </dd>
                </div>
                {claim.approved_amount && (
                    <div className="flex items-center justify-between bg-emerald-500/10 px-3 py-2 font-semibold text-emerald-700 dark:text-emerald-400">
                        <dt>Approved reimbursement (0% fee)</dt>
                        <dd className="tabular-nums">
                            {formatUsd(claim.approved_amount)}
                        </dd>
                    </div>
                )}
            </dl>

            {exceedsCap && !claim.approved_amount && (
                <p className="flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-800 dark:text-amber-300">
                    <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                    <span>
                        Claimed total exceeds the authorized cap of{' '}
                        <span className="font-semibold">
                            {formatUsd(maxCap ?? 0)}
                        </span>
                        . Reimbursement is capped at {formatUsd(maxCap ?? 0)}.
                    </span>
                </p>
            )}

            {/* Order ID, tracking & notes (detail pages only) */}
            <div className="space-y-1.5 text-xs text-muted-foreground">
                {claim.order_id && (
                    <p>
                        <span className="font-medium text-foreground">
                            Order ID:
                        </span>{' '}
                        <span className="font-mono">{claim.order_id}</span>
                    </p>
                )}
                {!claim.is_local_purchase &&
                    (claim.tracking_carrier || claim.tracking_number) && (
                        <p className="flex items-center gap-1.5">
                            <Truck className="size-3.5 shrink-0" />
                            <span>
                                {[claim.tracking_carrier, claim.tracking_number]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        </p>
                    )}
                {claim.creator_note && (
                    <p className="rounded-md bg-muted/50 px-2.5 py-1.5 italic">
                        Creator note: “{claim.creator_note}”
                    </p>
                )}
                {claim.reviewer_note && (
                    <p className="rounded-md border border-amber-500/25 bg-amber-500/5 px-2.5 py-1.5 text-foreground">
                        <span className="font-medium">Brand note:</span>{' '}
                        {claim.reviewer_note}
                    </p>
                )}
            </div>

            {/* Private receipt file link & payout status */}
            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                {claim.receipt_url ? (
                    <Button
                        variant="outline"
                        size="sm"
                        asChild
                        className="gap-1.5 text-xs"
                    >
                        <a
                            href={claim.receipt_url}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <FileText className="size-3.5" />
                            View private receipt
                            <ExternalLink className="size-3" />
                        </a>
                    </Button>
                ) : (
                    <span className="text-xs text-muted-foreground">
                        Private receipt attached
                    </span>
                )}

                {claim.payout && (
                    <Badge
                        variant="outline"
                        className="gap-1 rounded-full border-emerald-500/30 bg-emerald-500/10 text-xs text-emerald-700 dark:text-emerald-400"
                    >
                        <CheckCircle2 className="size-3" />
                        Payout {claim.payout.status}:{' '}
                        {formatUsd(claim.payout.net_amount)}
                    </Badge>
                )}
            </div>
        </div>
    );
}
