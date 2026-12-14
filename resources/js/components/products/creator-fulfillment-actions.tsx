import { Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    PackageCheck,
    Receipt,
    ShieldCheck,
} from 'lucide-react';
import { useState } from 'react';
import { ContentDeadlineNotice } from '@/components/products/content-deadline-notice';
import { EndedJobNotice } from '@/components/products/ended-job-notice';
import { LateJobPanel } from '@/components/products/late-job-panel';
import { OpenProblemNotice } from '@/components/products/open-problem-notice';
import { ProblemReportForm } from '@/components/products/problem-report-form';
import { PurchaseClaimCard } from '@/components/products/purchase-claim-card';
import { PurchaseClaimForm } from '@/components/products/purchase-claim-form';
import { ShippingAddressCard } from '@/components/products/shipping-address-card';
import { ShippingAddressForm } from '@/components/products/shipping-address-form';
import { TrackingDetails } from '@/components/products/tracking-details';
import { Button } from '@/components/ui/button';
import { formatUsd } from '@/lib/format';
import { formatShortDate } from '@/lib/product-fulfillment';
import type { ProductFulfillment, ProductProblemType } from '@/types';

type Props = {
    fulfillment: ProductFulfillment;
    campaignId: string;
    eligibleCountries: string[];
    problemTypes: ProductProblemType[];
};

function Waiting({ children }: { children: React.ReactNode }) {
    return (
        <p className="flex items-center gap-2 rounded-lg bg-muted p-3 text-sm text-muted-foreground">
            <Clock className="size-4 shrink-0" />
            {children}
        </p>
    );
}

/** The creator's next step for their product, whichever stage it is at. */
export function CreatorFulfillmentActions({
    fulfillment: f,
    campaignId,
    eligibleCountries,
    problemTypes,
}: Props) {
    const [editingAddress, setEditingAddress] = useState(false);
    const [editingClaim, setEditingClaim] = useState(false);
    const [reporting, setReporting] = useState(false);
    const [confirming, setConfirming] = useState(false);

    const isPurchase = f.method === 'creator_purchases';
    const maxCap = f.terms.max_reimbursement_amount ?? null;
    const coversDelivery = Boolean(f.terms.covers_delivery_cost);

    function confirmReceipt() {
        if (
            !confirm(
                isPurchase
                    ? 'Confirm you physically have the product? Your content deadline starts now.'
                    : 'Confirm the product has arrived? Your content deadline starts now.',
            )
        ) {
            return;
        }

        setConfirming(true);
        router.post(
            `/products/${f.id}/received`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setConfirming(false),
            },
        );
    }

    function withdraw() {
        const reason = prompt('Withdraw your request? Tell the brand why.');

        if (!reason?.trim()) {
            return;
        }

        router.post(
            `/products/${f.id}/cancel`,
            { reason: reason.trim() },
            { preserveScroll: true },
        );
    }

    if (f.status === 'requested') {
        return (
            <div className="space-y-2">
                <Waiting>
                    {isPurchase
                        ? 'Waiting for the brand to authorize your purchase. Do not buy the product until approved.'
                        : 'Waiting for the brand to review your request.'}
                </Waiting>
                <Button
                    variant="ghost"
                    size="sm"
                    className="text-muted-foreground"
                    onClick={withdraw}
                >
                    Withdraw request
                </Button>
            </div>
        );
    }

    if (f.status !== 'approved') {
        return <EndedJobNotice fulfillment={f} audience="creator" />;
    }

    const canReport =
        (f.shipped_at !== null ||
            (isPurchase &&
                ['purchased', 'received'].includes(f.shipment_status))) &&
        !f.problem_type &&
        !f.content_approved_at;
    const canEditAddress = ['awaiting_address', 'ready_to_ship'].includes(
        f.shipment_status,
    );
    const claimNeedsUpdate =
        f.claim?.status === 'corrections_requested' ||
        f.claim?.status === 'rejected';
    const canEditClaim = Boolean(f.claim && f.claim.status !== 'approved');

    return (
        <div className="space-y-4">
            <LateJobPanel fulfillment={f} audience="creator" />

            <OpenProblemNotice fulfillment={f} audience="creator" />

            {/* Completion / reimbursement status banners */}
            {isPurchase && (f.reimbursement_released_at || f.claim?.payout) ? (
                <div className="flex items-start gap-2.5 rounded-lg bg-emerald-500/10 p-3.5 text-sm text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                    <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                    <div>
                        <p className="font-medium">
                            Reimbursement{' '}
                            {f.claim?.payout?.status === 'paid'
                                ? 'paid'
                                : 'queued for payout'}{' '}
                            — {formatUsd(f.claim?.approved_amount ?? 0)} (0%
                            platform fee)
                        </p>
                        <p className="mt-0.5 text-xs text-emerald-700/80 dark:text-emerald-300/80">
                            Both your receipt and submitted content are
                            approved. Track the transfer in your{' '}
                            <Link href="/wallet" className="underline">
                                Wallet
                            </Link>
                            .
                        </p>
                    </div>
                </div>
            ) : f.content_approved_at ? (
                <p className="flex items-center gap-2 rounded-lg bg-emerald-500/10 p-3 text-sm text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                    <CheckCircle2 className="size-4 shrink-0" />
                    {isPurchase
                        ? 'Your content is accepted. Your reimbursement will release as soon as the brand approves your receipt.'
                        : 'The brand accepted your content. This product job is complete.'}
                </p>
            ) : null}

            {/* PURCHASE REIMBURSEMENT FLOW */}
            {isPurchase ? (
                <div className="space-y-4">
                    {/* Authorization notice */}
                    {f.shipment_status === 'awaiting_purchase' && (
                        <div className="flex items-start gap-2.5 rounded-xl border border-emerald-500/25 bg-emerald-500/5 p-3.5 text-xs">
                            <ShieldCheck className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                            <div className="space-y-1">
                                <p className="font-semibold text-foreground">
                                    Purchase authorized — up to{' '}
                                    {formatUsd(maxCap ?? 0)} USD reserved
                                </p>
                                <p className="text-muted-foreground">
                                    Buy{' '}
                                    <span className="font-medium text-foreground">
                                        {f.terms.product_name}
                                    </span>{' '}
                                    {f.terms.purchase_channels
                                        ? `from ${f.terms.purchase_channels}`
                                        : 'from an eligible store'}
                                    , then upload your itemized receipt below.
                                </p>
                            </div>
                        </div>
                    )}

                    {/* Receipt card or upload form */}
                    {!f.claim || editingClaim ? (
                        <PurchaseClaimForm
                            fulfillmentId={f.id}
                            maxCap={maxCap}
                            coversDelivery={coversDelivery}
                            existing={f.claim}
                            onDone={
                                f.claim
                                    ? () => setEditingClaim(false)
                                    : undefined
                            }
                        />
                    ) : (
                        <div className="space-y-2.5">
                            <PurchaseClaimCard
                                claim={f.claim}
                                maxCap={maxCap}
                                coversDelivery={coversDelivery}
                            />
                            {canEditClaim && (
                                <Button
                                    variant={
                                        claimNeedsUpdate ? 'default' : 'ghost'
                                    }
                                    size="sm"
                                    className="gap-1.5"
                                    onClick={() => setEditingClaim(true)}
                                >
                                    <Receipt className="size-3.5" />
                                    {claimNeedsUpdate
                                        ? 'Fix & resubmit receipt'
                                        : 'Edit receipt'}
                                </Button>
                            )}
                        </div>
                    )}

                    {/* Physical delivery / collection confirmation */}
                    {f.shipment_status === 'purchased' && (
                        <div className="space-y-2 rounded-xl border bg-muted/20 p-3.5">
                            <p className="text-xs text-muted-foreground">
                                Once you physically have the product in hand
                                (right away if you bought it in-store, or when
                                your parcel arrives), confirm below to unlock
                                content submission.
                            </p>
                            <Button
                                onClick={confirmReceipt}
                                disabled={confirming}
                                className="gap-2"
                            >
                                <PackageCheck className="size-4" />I have the
                                product
                            </Button>
                        </div>
                    )}
                </div>
            ) : (
                /* BRAND-SHIPPED FLOW (Slice 1) */
                <>
                    {/* Address */}
                    {f.shipment_status === 'awaiting_address' ||
                    editingAddress ? (
                        <div className="space-y-2">
                            <p className="text-sm font-medium">
                                Where should the brand ship it?
                            </p>
                            <ShippingAddressForm
                                fulfillmentId={f.id}
                                current={f.address}
                                eligibleCountries={eligibleCountries}
                                onDone={() => setEditingAddress(false)}
                            />
                        </div>
                    ) : (
                        f.address && (
                            <div className="space-y-2">
                                <ShippingAddressCard address={f.address} />
                                {canEditAddress && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => setEditingAddress(true)}
                                    >
                                        Change address
                                    </Button>
                                )}
                            </div>
                        )
                    )}

                    {f.shipment_status === 'ready_to_ship' &&
                        !editingAddress && (
                            <Waiting>
                                Address confirmed. Waiting for the brand to ship
                                your product
                                {f.ship_due_at
                                    ? ` (due by ${formatShortDate(f.ship_due_at)})`
                                    : ''}
                                .
                            </Waiting>
                        )}

                    {/* Shipping */}
                    {f.shipped_at && <TrackingDetails fulfillment={f} />}

                    {f.shipment_status === 'shipped' && (
                        <Button
                            onClick={confirmReceipt}
                            disabled={confirming}
                            className="gap-2"
                        >
                            <PackageCheck className="size-4" />I received the
                            product
                        </Button>
                    )}
                </>
            )}

            {/* Content */}
            {f.content_due_at && !f.content_approved_at && (
                <ContentDeadlineNotice dueAt={f.content_due_at} />
            )}

            {f.received_at &&
                !f.content_approved_at &&
                (f.entry?.submitted_at ? (
                    <Button variant="outline" asChild>
                        <Link href={`/entries/${f.entry.id}`}>
                            View your entry
                        </Link>
                    </Button>
                ) : (
                    <Button asChild>
                        <Link href={`/discover/${campaignId}/entry`}>
                            Submit your entry
                        </Link>
                    </Button>
                ))}

            {/* Problems */}
            {canReport && !reporting && (
                <div>
                    <Button
                        variant="link"
                        className="h-auto px-0 text-muted-foreground"
                        onClick={() => setReporting(true)}
                    >
                        Something wrong with the product or delivery?
                    </Button>
                </div>
            )}
            {canReport && reporting && (
                <div className="rounded-lg border p-4">
                    <ProblemReportForm
                        fulfillmentId={f.id}
                        problemTypes={problemTypes}
                        onDone={() => setReporting(false)}
                    />
                </div>
            )}
        </div>
    );
}
