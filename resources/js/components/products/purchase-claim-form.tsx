import { router } from '@inertiajs/react';
import { AlertTriangle, Receipt, Store, Upload } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatUsd } from '@/lib/format';
import type { ProductPurchaseClaim } from '@/types';

type Props = {
    fulfillmentId: string;
    maxCap: string | null;
    coversDelivery: boolean;
    existing?: ProductPurchaseClaim | null;
    onDone?: () => void;
};

/**
 * Creator itemized receipt upload & correction form for reimbursed purchases.
 * Local in-store purchases never require an order ID or tracking number.
 */
export function PurchaseClaimForm({
    fulfillmentId,
    maxCap,
    coversDelivery,
    existing = null,
    onDone,
}: Props) {
    const today = new Date().toISOString().slice(0, 10);

    const [purchaseChannel, setPurchaseChannel] = useState(
        existing?.purchase_channel ?? '',
    );
    const [isLocal, setIsLocal] = useState(
        existing?.is_local_purchase ?? false,
    );
    const [orderId, setOrderId] = useState(existing?.order_id ?? '');
    const [purchasedAt, setPurchasedAt] = useState(
        existing?.purchased_at ?? today,
    );
    const [subtotal, setSubtotal] = useState(existing?.product_subtotal ?? '');
    const [taxAmount, setTaxAmount] = useState(existing?.tax_amount ?? '0.00');
    const [deliveryAmount, setDeliveryAmount] = useState(
        existing?.delivery_amount ?? '0.00',
    );
    const [trackingCarrier, setTrackingCarrier] = useState(
        existing?.tracking_carrier ?? '',
    );
    const [trackingNumber, setTrackingNumber] = useState(
        existing?.tracking_number ?? '',
    );
    const [creatorNote, setCreatorNote] = useState(
        existing?.creator_note ?? '',
    );
    const [receiptFile, setReceiptFile] = useState<File | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const subNum = Number(subtotal) || 0;
    const taxNum = Number(taxAmount) || 0;
    const delNum = Number(deliveryAmount) || 0;
    const eligibleTotal = subNum + taxNum + (coversDelivery ? delNum : 0);
    const capNum = maxCap ? Number(maxCap) : null;
    const overCap = capNum !== null && capNum > 0 && eligibleTotal > capNum;

    function submit(e: React.FormEvent) {
        e.preventDefault();
        setSubmitting(true);
        setErrors({});

        const formData = new FormData();
        formData.append('purchase_channel', purchaseChannel.trim());
        formData.append('is_local_purchase', isLocal ? '1' : '0');

        if (orderId.trim()) {
            formData.append('order_id', orderId.trim());
        }

        formData.append('purchased_at', purchasedAt);
        formData.append('currency', 'USD');
        formData.append('product_subtotal', subtotal);
        formData.append('tax_amount', taxAmount || '0');
        formData.append('delivery_amount', deliveryAmount || '0');

        if (!isLocal && trackingCarrier.trim()) {
            formData.append('tracking_carrier', trackingCarrier.trim());
        }

        if (!isLocal && trackingNumber.trim()) {
            formData.append('tracking_number', trackingNumber.trim());
        }

        if (creatorNote.trim()) {
            formData.append('creator_note', creatorNote.trim());
        }

        if (receiptFile) {
            formData.append('receipt', receiptFile);
        }

        router.post(`/products/${fulfillmentId}/claim`, formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onDone?.(),
            onError: (errs) => setErrors(errs),
            onFinish: () => setSubmitting(false),
        });
    }

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-xl border bg-muted/15 p-4"
        >
            <div className="space-y-0.5">
                <p className="flex items-center gap-1.5 text-sm font-medium">
                    <Receipt className="size-4 text-primary" />
                    {existing
                        ? 'Update & resubmit purchase receipt'
                        : 'Upload your purchase receipt'}
                </p>
                <p className="text-xs text-muted-foreground">
                    Enter the itemized USD amounts from your receipt. Your
                    receipt is stored privately and only visible to you and the
                    brand.
                </p>
            </div>

            <div className="grid gap-3.5 sm:grid-cols-2">
                <div className="space-y-1.5">
                    <Label htmlFor="claim_channel" className="text-xs">
                        Store or marketplace
                    </Label>
                    <div className="relative">
                        <Store className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            id="claim_channel"
                            value={purchaseChannel}
                            onChange={(e) => setPurchaseChannel(e.target.value)}
                            placeholder="e.g. Amazon, Target, Brand website"
                            className="pl-8"
                            required
                        />
                    </div>
                    {errors.purchase_channel && (
                        <p className="text-xs text-destructive">
                            {errors.purchase_channel}
                        </p>
                    )}
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="claim_date" className="text-xs">
                        Purchase date
                    </Label>
                    <Input
                        id="claim_date"
                        type="date"
                        max={today}
                        value={purchasedAt}
                        onChange={(e) => setPurchasedAt(e.target.value)}
                        required
                    />
                    {errors.purchased_at && (
                        <p className="text-xs text-destructive">
                            {errors.purchased_at}
                        </p>
                    )}
                </div>

                <div className="flex items-center gap-2 sm:col-span-2">
                    <Checkbox
                        id="claim_is_local"
                        checked={isLocal}
                        onCheckedChange={(v) => setIsLocal(v === true)}
                    />
                    <Label
                        htmlFor="claim_is_local"
                        className="text-xs font-normal"
                    >
                        I bought this in a local physical store (no online
                        tracking needed)
                    </Label>
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="claim_order_id" className="text-xs">
                        Order / receipt ID{' '}
                        <span className="font-normal text-muted-foreground">
                            ({isLocal ? 'optional' : 'recommended'})
                        </span>
                    </Label>
                    <Input
                        id="claim_order_id"
                        value={orderId}
                        onChange={(e) => setOrderId(e.target.value)}
                        placeholder="e.g. 113-4829104-8392014"
                    />
                    {errors.order_id && (
                        <p className="text-xs text-destructive">
                            {errors.order_id}
                        </p>
                    )}
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="claim_subtotal" className="text-xs">
                        Product subtotal (USD)
                    </Label>
                    <Input
                        id="claim_subtotal"
                        type="number"
                        min="0.01"
                        step="0.01"
                        value={subtotal}
                        onChange={(e) => setSubtotal(e.target.value)}
                        placeholder="29.99"
                        required
                    />
                    {errors.product_subtotal && (
                        <p className="text-xs text-destructive">
                            {errors.product_subtotal}
                        </p>
                    )}
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="claim_tax" className="text-xs">
                        Sales tax (USD)
                    </Label>
                    <Input
                        id="claim_tax"
                        type="number"
                        min="0"
                        step="0.01"
                        value={taxAmount}
                        onChange={(e) => setTaxAmount(e.target.value)}
                        placeholder="2.40"
                    />
                    {errors.tax_amount && (
                        <p className="text-xs text-destructive">
                            {errors.tax_amount}
                        </p>
                    )}
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="claim_delivery" className="text-xs">
                        Delivery / shipping fee (USD){' '}
                        <span className="font-normal text-muted-foreground">
                            ({coversDelivery ? 'covered' : 'not covered'})
                        </span>
                    </Label>
                    <Input
                        id="claim_delivery"
                        type="number"
                        min="0"
                        step="0.01"
                        value={deliveryAmount}
                        onChange={(e) => setDeliveryAmount(e.target.value)}
                        placeholder="0.00"
                    />
                    {errors.delivery_amount && (
                        <p className="text-xs text-destructive">
                            {errors.delivery_amount}
                        </p>
                    )}
                </div>

                {!isLocal && (
                    <>
                        <div className="space-y-1.5">
                            <Label htmlFor="claim_carrier" className="text-xs">
                                Carrier (optional)
                            </Label>
                            <Input
                                id="claim_carrier"
                                value={trackingCarrier}
                                onChange={(e) =>
                                    setTrackingCarrier(e.target.value)
                                }
                                placeholder="UPS, USPS, Amazon Logistics..."
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="claim_tracking" className="text-xs">
                                Tracking number (optional)
                            </Label>
                            <Input
                                id="claim_tracking"
                                value={trackingNumber}
                                onChange={(e) =>
                                    setTrackingNumber(e.target.value)
                                }
                                placeholder="Tracking #"
                            />
                        </div>
                    </>
                )}

                <div className="space-y-1.5 sm:col-span-2">
                    <Label htmlFor="claim_receipt" className="text-xs">
                        Itemized receipt (JPG, PNG, WebP, or PDF — max 10MB)
                        {existing && (
                            <span className="font-normal text-muted-foreground">
                                {' '}
                                — leave blank to keep current file
                            </span>
                        )}
                    </Label>
                    <div className="flex items-center gap-2">
                        <Input
                            id="claim_receipt"
                            type="file"
                            accept=".jpg,.jpeg,.png,.webp,.pdf"
                            onChange={(e) =>
                                setReceiptFile(e.target.files?.[0] ?? null)
                            }
                            required={!existing}
                        />
                    </div>
                    {errors.receipt && (
                        <p className="text-xs text-destructive">
                            {errors.receipt}
                        </p>
                    )}
                </div>

                <div className="space-y-1.5 sm:col-span-2">
                    <Label htmlFor="claim_note" className="text-xs">
                        Note for the brand (optional)
                    </Label>
                    <Textarea
                        id="claim_note"
                        rows={2}
                        value={creatorNote}
                        onChange={(e) => setCreatorNote(e.target.value)}
                        placeholder="Any details about the item variant or receipt..."
                    />
                </div>
            </div>

            {/* Live eligible total & cap check */}
            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-background px-3.5 py-2.5 text-xs">
                <span className="text-muted-foreground">
                    Eligible claim total (USD)
                </span>
                <span className="text-sm font-semibold tabular-nums">
                    {formatUsd(eligibleTotal)}
                    {capNum !== null && capNum > 0 && (
                        <span className="ml-1.5 font-normal text-muted-foreground">
                            / {formatUsd(capNum)} cap
                        </span>
                    )}
                </span>
            </div>

            {overCap && (
                <p className="flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-800 dark:text-amber-300">
                    <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                    <span>
                        Your eligible total ({formatUsd(eligibleTotal)}) exceeds
                        the authorized cap ({formatUsd(capNum ?? 0)}). The brand
                        can reimburse at most {formatUsd(capNum ?? 0)}; you
                        cover the remaining{' '}
                        {formatUsd(eligibleTotal - (capNum ?? 0))}.
                    </span>
                </p>
            )}

            <div className="flex items-center gap-2">
                <Button type="submit" disabled={submitting} className="gap-1.5">
                    <Upload className="size-3.5" />
                    {submitting
                        ? 'Submitting receipt...'
                        : existing
                          ? 'Resubmit receipt'
                          : 'Submit receipt for review'}
                </Button>
                {onDone && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={onDone}
                    >
                        Cancel
                    </Button>
                )}
            </div>
        </form>
    );
}
