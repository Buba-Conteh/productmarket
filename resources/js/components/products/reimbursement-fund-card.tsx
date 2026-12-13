import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    Plus,
    Receipt,
    ShieldCheck,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { formatUsd } from '@/lib/format';
import type { ProductFundingSummary } from '@/types';

type Props = {
    campaignId: string;
    summary: ProductFundingSummary;
    /** False once the campaign is closed, completed or cancelled. */
    canFund?: boolean;
};

/**
 * Brand reimbursement budget card on the campaign products page.
 * Keeps product reimbursement funding clearly separate from campaign escrow
 * and lets the brand top up funds before approving creator purchases.
 */
export function ReimbursementFundCard({
    campaignId,
    summary,
    canFund = true,
}: Props) {
    const cap = Number(summary.max_per_creator ?? 0);
    const defaultTopUp = cap > 0 ? String((cap * 5).toFixed(2)) : '250.00';

    const [amount, setAmount] = useState(defaultTopUp);
    const [adding, setAdding] = useState(false);
    const [showTopUp, setShowTopUp] = useState(
        summary.funded_slots_remaining === 0,
    );
    const [error, setError] = useState<string | null>(null);

    const needsFunds = canFund && cap > 0 && Number(summary.available) < cap;

    const presets =
        cap > 0
            ? [
                  { label: `1 creator (${formatUsd(cap)})`, value: cap },
                  {
                      label: `5 creators (${formatUsd(cap * 5)})`,
                      value: cap * 5,
                  },
                  {
                      label: `10 creators (${formatUsd(cap * 10)})`,
                      value: cap * 10,
                  },
              ]
            : [];

    function submitFunding(e: React.FormEvent) {
        e.preventDefault();
        setAdding(true);
        setError(null);

        router.post(
            `/campaigns/${campaignId}/products/fund`,
            { amount },
            {
                preserveScroll: true,
                onSuccess: () => setShowTopUp(false),
                onError: (errors) =>
                    setError(errors.amount ?? 'Could not add funds.'),
                onFinish: () => setAdding(false),
            },
        );
    }

    return (
        <Card className="overflow-hidden border-emerald-500/25 bg-card shadow-xs">
            <CardContent className="space-y-4 p-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex items-start gap-3">
                        <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                            <Wallet className="size-5" />
                        </span>
                        <div className="space-y-0.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-base font-semibold">
                                    Purchase reimbursement fund
                                </h2>
                                <Badge
                                    variant="secondary"
                                    className="gap-1 rounded-full text-xs"
                                >
                                    <ShieldCheck className="size-3 text-emerald-600" />
                                    Separate from campaign escrow
                                </Badge>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {cap > 0
                                    ? `Up to ${formatUsd(cap)} per creator · ${summary.funded_slots_remaining} funded slot${summary.funded_slots_remaining === 1 ? '' : 's'} ready to approve`
                                    : 'Dedicated USD fund for reimbursing approved creator purchases.'}
                            </p>
                        </div>
                    </div>

                    {canFund && (
                        <Button
                            size="sm"
                            variant={needsFunds ? 'default' : 'outline'}
                            className="gap-1.5"
                            onClick={() => setShowTopUp((prev) => !prev)}
                        >
                            <Plus className="size-3.5" />
                            {showTopUp ? 'Hide top-up' : 'Add funds'}
                        </Button>
                    )}
                </div>

                {/* Balance metrics */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-lg border bg-emerald-500/5 px-3.5 py-2.5">
                        <p className="text-[11px] font-medium text-muted-foreground">
                            Available
                        </p>
                        <p className="mt-0.5 text-lg font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                            {formatUsd(summary.available)}
                        </p>
                    </div>
                    <div className="rounded-lg border bg-muted/30 px-3.5 py-2.5">
                        <p className="text-[11px] font-medium text-muted-foreground">
                            Reserved
                        </p>
                        <p className="mt-0.5 text-lg font-semibold tabular-nums">
                            {formatUsd(summary.total_reserved)}
                        </p>
                    </div>
                    <div className="rounded-lg border bg-muted/30 px-3.5 py-2.5">
                        <p className="text-[11px] font-medium text-muted-foreground">
                            Reimbursed
                        </p>
                        <p className="mt-0.5 text-lg font-semibold tabular-nums">
                            {formatUsd(summary.total_released)}
                        </p>
                    </div>
                    <div className="rounded-lg border bg-muted/30 px-3.5 py-2.5">
                        <p className="text-[11px] font-medium text-muted-foreground">
                            Total funded
                        </p>
                        <p className="mt-0.5 text-lg font-semibold tabular-nums">
                            {formatUsd(summary.total_funded)}
                        </p>
                    </div>
                </div>

                {needsFunds && (
                    <div className="flex items-start gap-2.5 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3.5 py-2.5 text-xs text-amber-800 dark:text-amber-300">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        <p className="leading-relaxed">
                            Add at least{' '}
                            <span className="font-semibold">
                                {formatUsd(cap)}
                            </span>{' '}
                            to authorize creator purchases. Each approval
                            reserves the cap until the creator&apos;s actual
                            receipt is approved (unused allowance returns to
                            Available automatically).
                        </p>
                    </div>
                )}

                {!canFund && (
                    <p className="rounded-lg bg-muted px-3.5 py-2.5 text-xs text-muted-foreground">
                        This campaign is no longer live, so the fund can&apos;t
                        be topped up.
                        {Number(summary.total_refunded) > 0 &&
                            ` ${formatUsd(summary.total_refunded)} has been refunded to you.`}
                    </p>
                )}

                {canFund && showTopUp && (
                    <form
                        onSubmit={submitFunding}
                        className="space-y-3 rounded-xl border bg-muted/25 p-4"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="flex items-center gap-1.5 text-xs font-medium">
                                <Receipt className="size-3.5 text-emerald-600" />
                                Top up reimbursement fund (USD)
                            </p>
                            {presets.length > 0 && (
                                <div className="flex flex-wrap gap-1.5">
                                    {presets.map((preset) => (
                                        <button
                                            key={preset.label}
                                            type="button"
                                            onClick={() =>
                                                setAmount(
                                                    preset.value.toFixed(2),
                                                )
                                            }
                                            className="rounded-full border bg-background px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground transition-colors hover:border-primary/40 hover:text-foreground"
                                        >
                                            {preset.label}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <div className="relative flex-1">
                                <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground">
                                    $
                                </span>
                                <Input
                                    type="number"
                                    min="1"
                                    step="0.01"
                                    value={amount}
                                    onChange={(e) => setAmount(e.target.value)}
                                    className="pl-7"
                                    placeholder="250.00"
                                    required
                                />
                            </div>
                            <Button type="submit" disabled={adding}>
                                {adding
                                    ? 'Funding...'
                                    : `Fund ${formatUsd(amount || 0)}`}
                            </Button>
                        </div>

                        {error && (
                            <p className="text-xs text-destructive">{error}</p>
                        )}
                    </form>
                )}
            </CardContent>
        </Card>
    );
}
