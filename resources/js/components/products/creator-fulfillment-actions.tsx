import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Clock, PackageCheck } from 'lucide-react';
import { useState } from 'react';
import { ContentDeadlineNotice } from '@/components/products/content-deadline-notice';
import { EndedJobNotice } from '@/components/products/ended-job-notice';
import { LateJobPanel } from '@/components/products/late-job-panel';
import { OpenProblemNotice } from '@/components/products/open-problem-notice';
import { ProblemReportForm } from '@/components/products/problem-report-form';
import { ShippingAddressCard } from '@/components/products/shipping-address-card';
import { ShippingAddressForm } from '@/components/products/shipping-address-form';
import { TrackingDetails } from '@/components/products/tracking-details';
import { Button } from '@/components/ui/button';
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
    const [reporting, setReporting] = useState(false);
    const [confirming, setConfirming] = useState(false);

    function confirmReceipt() {
        if (
            !confirm(
                'Confirm the product has arrived? Your content deadline starts now.',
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
                <Waiting>Waiting for the brand to review your request.</Waiting>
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
        f.shipped_at !== null && !f.problem_type && !f.content_approved_at;
    const canEditAddress = ['awaiting_address', 'ready_to_ship'].includes(
        f.shipment_status,
    );

    return (
        <div className="space-y-4">
            <LateJobPanel fulfillment={f} audience="creator" />

            <OpenProblemNotice fulfillment={f} audience="creator" />

            {f.content_approved_at && (
                <p className="flex items-center gap-2 rounded-lg bg-emerald-500/10 p-3 text-sm text-emerald-700 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                    <CheckCircle2 className="size-4 shrink-0" />
                    The brand accepted your content. This product job is
                    complete.
                </p>
            )}

            {/* Address */}
            {f.shipment_status === 'awaiting_address' || editingAddress ? (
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

            {f.shipment_status === 'ready_to_ship' && !editingAddress && (
                <Waiting>
                    Address confirmed. Waiting for the brand to ship your
                    product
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
                    <PackageCheck className="size-4" />I received the product
                </Button>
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
                        Something wrong with the delivery?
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
