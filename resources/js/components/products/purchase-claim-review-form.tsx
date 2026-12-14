import { router } from '@inertiajs/react';
import { AlertTriangle, Check, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatUsd } from '@/lib/format';
import type { ProductPurchaseClaim } from '@/types';

type Props = {
    campaignId: string;
    fulfillmentId: string;
    claim: ProductPurchaseClaim;
    maxCap: string | null;
    reservedAmount?: string;
    /**
     * False once the job has ended (cancelled after purchase): the creator can
     * no longer resubmit, so the brand settles the receipt — approve or reject.
     */
    jobActive?: boolean;
};

type Mode = 'approve' | 'corrections' | 'reject';

/**
 * Brand expense review actions for a creator's submitted purchase receipt:
 * approve eligible amount (releasing unused cap reserve automatically),
 * request corrections, or reject.
 */
export function PurchaseClaimReviewForm({
    campaignId,
    fulfillmentId,
    claim,
    maxCap,
    reservedAmount,
    jobActive = true,
}: Props) {
    const capNum = Number(maxCap ?? reservedAmount ?? claim.claimed_total);
    const claimedNum = Number(claim.claimed_total);
    const maxEligible = Math.min(capNum, claimedNum);

    const [mode, setMode] = useState<Mode>('approve');
    const [approvedAmount, setApprovedAmount] = useState(
        maxEligible.toFixed(2),
    );
    const [reviewerNote, setReviewerNote] = useState('');
    const [reason, setReason] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const base = `/campaigns/${campaignId}/products/${fulfillmentId}/claim`;
    const reservedNum = Number(reservedAmount ?? capNum);
    const approveNum = Number(approvedAmount) || 0;
    const unusedReserve = Math.max(0, reservedNum - approveNum);

    function submitApprove(e: React.FormEvent) {
        e.preventDefault();
        setSubmitting(true);
        setErrors({});
        router.post(
            `${base}/approve`,
            {
                approved_amount: approvedAmount,
                reviewer_note: reviewerNote.trim() || null,
            },
            {
                preserveScroll: true,
                onError: (errs) => setErrors(errs),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    function submitReason(target: 'request-corrections' | 'reject') {
        if (!reason.trim()) {
            setErrors({
                reason: 'Please explain why so the creator knows what to fix.',
            });

            return;
        }

        setSubmitting(true);
        setErrors({});
        router.post(
            `${base}/${target}`,
            { reason: reason.trim() },
            {
                preserveScroll: true,
                onError: (errs) => setErrors(errs),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <div className="space-y-3.5 rounded-xl border bg-card p-4">
            <div className="flex flex-wrap items-center gap-1.5">
                <Button
                    type="button"
                    size="sm"
                    variant={mode === 'approve' ? 'default' : 'outline'}
                    className="gap-1.5 text-xs"
                    onClick={() => {
                        setMode('approve');
                        setErrors({});
                    }}
                >
                    <Check className="size-3.5" />
                    Approve expense
                </Button>
                {jobActive && (
                    <Button
                        type="button"
                        size="sm"
                        variant={mode === 'corrections' ? 'default' : 'outline'}
                        className="gap-1.5 text-xs"
                        onClick={() => {
                            setMode('corrections');
                            setErrors({});
                        }}
                    >
                        <AlertTriangle className="size-3.5" />
                        Request corrections
                    </Button>
                )}
                <Button
                    type="button"
                    size="sm"
                    variant={mode === 'reject' ? 'destructive' : 'outline'}
                    className="gap-1.5 text-xs"
                    onClick={() => {
                        setMode('reject');
                        setErrors({});
                    }}
                >
                    <X className="size-3.5" />
                    Reject receipt
                </Button>
            </div>

            {mode === 'approve' && (
                <form onSubmit={submitApprove} className="space-y-3">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label
                                htmlFor="approved_amount"
                                className="text-xs"
                            >
                                Approved reimbursement (USD)
                            </Label>
                            <Input
                                id="approved_amount"
                                type="number"
                                min="0.01"
                                max={maxEligible.toFixed(2)}
                                step="0.01"
                                value={approvedAmount}
                                onChange={(e) =>
                                    setApprovedAmount(e.target.value)
                                }
                                required
                            />
                            <p className="text-[11px] text-muted-foreground">
                                Max eligible: {formatUsd(maxEligible)} (0%
                                platform fee).
                                {unusedReserve > 0 && (
                                    <>
                                        {' '}
                                        {formatUsd(unusedReserve)} unused
                                        reserve returns to your fund.
                                    </>
                                )}
                            </p>
                            {errors.approved_amount && (
                                <p className="text-xs text-destructive">
                                    {errors.approved_amount}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="reviewer_note" className="text-xs">
                                Note (optional)
                            </Label>
                            <Input
                                id="reviewer_note"
                                value={reviewerNote}
                                onChange={(e) =>
                                    setReviewerNote(e.target.value)
                                }
                                placeholder="e.g. Adjusted for ineligible expedited shipping"
                            />
                        </div>
                    </div>

                    <p className="text-xs text-muted-foreground">
                        {jobActive
                            ? 'Approving the receipt alone does not pay out early — reimbursement releases automatically once both receipt and content are approved.'
                            : 'This job was cancelled after the creator bought the product. Approving repays them now; rejecting returns the reserve to your fund.'}
                    </p>

                    <Button type="submit" disabled={submitting} size="sm">
                        {submitting
                            ? 'Approving...'
                            : `Approve ${formatUsd(approveNum)} reimbursement`}
                    </Button>
                </form>
            )}

            {(mode === 'corrections' || mode === 'reject') && (
                <div className="space-y-3">
                    <div className="space-y-1.5">
                        <Label htmlFor="claim_reason" className="text-xs">
                            {mode === 'corrections'
                                ? 'What needs to be fixed?'
                                : 'Reason for rejecting this receipt'}
                        </Label>
                        <Textarea
                            id="claim_reason"
                            rows={2}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            placeholder={
                                mode === 'corrections'
                                    ? 'e.g. Receipt photo is cropped — please upload the full itemized receipt showing tax.'
                                    : 'e.g. Wrong product variant purchased.'
                            }
                        />
                        {errors.reason && (
                            <p className="text-xs text-destructive">
                                {errors.reason}
                            </p>
                        )}
                    </div>

                    <Button
                        type="button"
                        size="sm"
                        variant={mode === 'reject' ? 'destructive' : 'default'}
                        disabled={submitting}
                        onClick={() =>
                            submitReason(
                                mode === 'corrections'
                                    ? 'request-corrections'
                                    : 'reject',
                            )
                        }
                    >
                        {submitting
                            ? 'Saving...'
                            : mode === 'corrections'
                              ? 'Send correction request'
                              : 'Reject receipt'}
                    </Button>
                </div>
            )}
        </div>
    );
}
