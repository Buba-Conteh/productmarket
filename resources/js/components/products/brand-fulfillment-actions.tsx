import { Link, router } from '@inertiajs/react';
import { Check, CheckCircle2, Clock, X } from 'lucide-react';
import { useState } from 'react';
import { ContentDeadlineNotice } from '@/components/products/content-deadline-notice';
import { EndedJobNotice } from '@/components/products/ended-job-notice';
import { LateJobPanel } from '@/components/products/late-job-panel';
import { OpenProblemNotice } from '@/components/products/open-problem-notice';
import { ProblemResolutionForm } from '@/components/products/problem-resolution-form';
import { ShipmentForm } from '@/components/products/shipment-form';
import { ShippingAddressCard } from '@/components/products/shipping-address-card';
import { TrackingDetails } from '@/components/products/tracking-details';
import { Button } from '@/components/ui/button';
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
        if (
            !confirm(
                'Accept this content? This completes the product job and cannot be undone.',
            )
        ) {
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
                <div className="flex gap-2">
                    <Button onClick={approve} className="gap-1.5">
                        <Check className="size-4" />
                        Approve & send product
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
        return <EndedJobNotice fulfillment={f} audience="brand" />;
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
                    />
                </div>
            )}

            {f.content_approved_at && (
                <p className="flex items-center gap-2 rounded-lg bg-emerald-500/10 p-3 text-sm text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                    <CheckCircle2 className="size-4 shrink-0" />
                    You accepted this content. The product job is complete.
                </p>
            )}

            {f.shipment_status === 'awaiting_address' && (
                <Waiting>
                    Waiting for the creator to confirm a delivery address.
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
                                Ship by {formatShortDate(f.ship_due_at)}.
                            </span>
                        )}
                    </p>
                    <ShipmentForm campaignId={campaignId} fulfillment={f} />
                </div>
            )}

            {f.shipped_at && <TrackingDetails fulfillment={f} />}

            {f.shipment_status === 'shipped' && (
                <>
                    <Waiting>
                        In transit. The creator will confirm when it arrives.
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
