import { Link, router } from '@inertiajs/react';
import { Check, CheckCircle2, Clock, X } from 'lucide-react';
import { useState } from 'react';
import { ContentDeadlineNotice } from '@/components/products/content-deadline-notice';
import { EndedJobNotice } from '@/components/products/ended-job-notice';
import { LateJobPanel } from '@/components/products/late-job-panel';
import { OpenProblemNotice } from '@/components/products/open-problem-notice';
import { ProblemResolutionForm } from '@/components/products/problem-resolution-form';
import { PurchaseClaimCard } from '@/components/products/purchase-claim-card';
import { PurchaseClaimReviewForm } from '@/components/products/purchase-claim-review-form';
import { ShipmentForm } from '@/components/products/shipment-form';
import { ShippingAddressCard } from '@/components/products/shipping-address-card';
import { TrackingDetails } from '@/components/products/tracking-details';
import { Button } from '@/components/ui/button';
import { formatUsd } from '@/lib/format';
import { formatShortDate } from '@/lib/product-fulfillment';
import type { ProductFulfillment } from '@/types';

type Props = {
    fulfillment: ProductFulfillment;
    campaignId: string;
};

function Waiting({ children }: { children: React.ReactNode }) {
    return (
        <p className="flex items-center gap-2 rounded-lg bg-muted p-3 text-sm text-muted-foreground">
            <Clock className="size-4 shrink-0" />
            {children}
        </p>
    );
}

/** The brand's next step for one creator's product, whichever stage it is at. */
export function BrandFulfillmentActions({ fulfillment: f, campaignId }: Props) {
    const [editingTracking, setEditingTracking] = useState(false);
    const base = `/campaigns/${campaignId}/products/${f.id}`;
    const isPurchase = f.method === 'creator_purchases';
    const maxCap = f.terms.max_reimbursement_amount ?? null;
    const coversDelivery = Boolean(f.terms.covers_delivery_cost);

    function approve() {
        router.post(`${base}/approve`, {}, { preserveScroll: true });
    }

    function reject() {
        const reason = prompt(
            'Optional: tell the creator why (they will see this).',
        );

        if (reason === null) {
            return;
        }

        router.post(`${base}/reject`, { reason }, { preserveScroll: true });
    }

    function acceptContent() {
        const promptText =
            isPurchase && f.claim?.status === 'approved'
                ? `Accept this content? This completes the product job and queues the ${formatUsd(f.claim.approved_amount ?? 0)} reimbursement payout immediately.`
                : 'Accept this content? This completes the product job and cannot be undone.';

        if (!confirm(promptText)) {
            return;
        }

        router.post(`${base}/accept-content`, {}, { preserveScroll: true });
    }

    if (f.status === 'requested') {
        return (
            <div className="space-y-3">
                {f.request_note && (
                    <blockquote className="border-l-2 pl-3 text-sm text-muted-foreground italic">
                        “{f.request_note}”
                    </blockquote>
                )}
                <div className="flex flex-wrap gap-2">
                    <Button onClick={approve} className="gap-1.5">
                        <Check className="size-4" />
                        {isPurchase
                            ? `Authorize purchase (${formatUsd(maxCap ?? 0)} reserve)`
                            : 'Approve & send product'}
                    </Button>
                    <Button
                        variant="outline"
                        onClick={reject}
                        className="gap-1.5"
                    >
                        <X className="size-4" />
                        Decline
                    </Button>
                </div>
            </div>
        );
    }

    if (f.status !== 'approved') {
        // Cancelled after purchase: the creator spent money, so the brand must
        // still settle the receipt (approve to repay, or reject to free the reserve).
        const unsettledClaim =
            isPurchase &&
            f.status === 'cancelled' &&
            f.claim &&
            f.claim.status !== 'approved'
                ? f.claim
                : null;

        return (
            <div className="space-y-4">
                <EndedJobNotice fulfillment={f} audience="brand" />
                {isPurchase && f.claim && (
                    <PurchaseClaimCard
                        claim={f.claim}
                        maxCap={maxCap}
                        coversDelivery={coversDelivery}
                    />
                )}
                {unsettledClaim && (
                    <PurchaseClaimReviewForm
                        campaignId={campaignId}
                        fulfillmentId={f.id}
                        claim={unsettledClaim}
                        maxCap={maxCap}
                        reservedAmount={f.reserved_amount}
                        jobActive={false}
                    />
                )}
            </div>
        );
    }

    const entrySubmitted =
        f.entry?.submitted_at &&
        !['draft', 'rejected', 'disqualified'].includes(f.entry.status);

    return (
        <div className="space-y-4">
            <LateJobPanel
                fulfillment={f}
                audience="brand"
                campaignId={campaignId}
            />

            {f.problem_type && (
                <div className="space-y-3 rounded-lg border p-4">
                    <OpenProblemNotice fulfillment={f} audience="brand" />
                    <ProblemResolutionForm
                        campaignId={campaignId}
                        fulfillmentId={f.id}
                        canExtend={f.content_due_at !== null}
                        canReship={!isPurchase}
                    />
                </div>
            )}

            {/* Completion / reimbursement status */}
            {isPurchase && (f.reimbursement_released_at || f.claim?.payout) ? (
                <p className="flex items-center gap-2 rounded-lg bg-emerald-500/10 p-3 text-sm text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                    <CheckCircle2 className="size-4 shrink-0" />
                    Content accepted &amp; reimbursement (
                    {formatUsd(f.claim?.approved_amount ?? 0)}) queued from your
                    product fund.
                </p>
            ) : f.content_approved_at ? (
                <p className="flex items-center gap-2 rounded-lg bg-emerald-500/10 p-3 text-sm text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                    <CheckCircle2 className="size-4 shrink-0" />
                    {isPurchase
                        ? 'You accepted this content. Approve the purchase receipt below to release reimbursement.'
                        : 'You accepted this content. The product job is complete.'}
                </p>
            ) : null}

            {/* PURCHASE REIMBURSEMENT FLOW */}
            {isPurchase ? (
                <div className="space-y-4">
                    {f.shipment_status === 'awaiting_purchase' && !f.claim && (
                        <Waiting>
                            Purchase authorized (
                            {formatUsd(f.reserved_amount ?? maxCap ?? 0)}{' '}
                            reserved). Waiting for the creator to buy the
                            product and upload their receipt.
                        </Waiting>
                    )}

                    {f.claim && (
                        <>
                            <PurchaseClaimCard
                                claim={f.claim}
                                maxCap={maxCap}
                                coversDelivery={coversDelivery}
                            />

                            {f.claim.status !== 'approved' && (
                                <PurchaseClaimReviewForm
                                    campaignId={campaignId}
                                    fulfillmentId={f.id}
                                    claim={f.claim}
                                    maxCap={maxCap}
                                    reservedAmount={f.reserved_amount}
                                />
                            )}
                        </>
                    )}

                    {f.shipment_status === 'purchased' && (
                        <Waiting>
                            Waiting for the creator to confirm they have the
                            product in hand so their content deadline starts.
                        </Waiting>
                    )}
                </div>
            ) : (
                /* BRAND-SHIPPED FLOW (Slice 1) */
                <>
                    {f.shipment_status === 'awaiting_address' && (
                        <Waiting>
                            Waiting for the creator to confirm a delivery
                            address.
                        </Waiting>
                    )}

                    {f.address && <ShippingAddressCard address={f.address} />}

                    {f.shipment_status === 'ready_to_ship' && (
                        <div className="space-y-2">
                            <p className="text-sm font-medium">
                                Ship the product, then record it here.
                                {f.ship_due_at && (
                                    <span className="font-normal text-muted-foreground">
                                        {' '}
                                        Ship by {formatShortDate(f.ship_due_at)}
                                        .
                                    </span>
                                )}
                            </p>
                            <ShipmentForm
                                campaignId={campaignId}
                                fulfillment={f}
                            />
                        </div>
                    )}

                    {f.shipped_at && <TrackingDetails fulfillment={f} />}

                    {f.shipment_status === 'shipped' && (
                        <>
                            <Waiting>
                                In transit. The creator will confirm when it
                                arrives.
                            </Waiting>
                            {editingTracking ? (
                                <ShipmentForm
                                    campaignId={campaignId}
                                    fulfillment={f}
                                    onDone={() => setEditingTracking(false)}
                                />
                            ) : (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setEditingTracking(true)}
                                >
                                    Correct tracking details
                                </Button>
                            )}
                        </>
                    )}
                </>
            )}

            {f.content_due_at && !f.content_approved_at && (
                <ContentDeadlineNotice dueAt={f.content_due_at} />
            )}

            {f.received_at &&
                !f.content_approved_at &&
                (entrySubmitted && f.entry ? (
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link
                                href={`/campaigns/${campaignId}/entries/${f.entry.id}`}
                            >
                                Review entry
                            </Link>
                        </Button>
                        <Button onClick={acceptContent}>Accept content</Button>
                    </div>
                ) : (
                    <Waiting>
                        The creator has the product and is making content.
                    </Waiting>
                ))}
        </div>
    );
}
