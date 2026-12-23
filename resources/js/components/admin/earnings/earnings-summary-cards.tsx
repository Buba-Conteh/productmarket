import {
    CreditCard,
    DollarSign,
    Gift,
    Percent,
    TrendingUp,
} from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatUsd } from '@/lib/format';
import { cn } from '@/lib/utils';
import type {
    PlatformEarningsSummary,
    StripeSubscriptionsMeta,
} from '@/types/admin-earnings';

type Props = {
    summary: PlatformEarningsSummary;
    stripeSubscriptions: StripeSubscriptionsMeta;
};

export function EarningsSummaryCards({ summary, stripeSubscriptions }: Props) {
    const netIsNegative = summary.net_earnings < 0;

    return (
        <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <Card className="border-primary/30 bg-gradient-to-br from-primary/10 via-card to-card">
                <CardHeader className="flex flex-row items-center justify-between pb-2">
                    <CardTitle className="text-sm font-medium text-muted-foreground">
                        Total Earned
                    </CardTitle>
                    <span className="flex size-8 items-center justify-center rounded-lg bg-primary/15 text-primary">
                        <DollarSign className="size-4" />
                    </span>
                </CardHeader>
                <CardContent>
                    <p className="text-2xl font-semibold tracking-tight tabular-nums">
                        {formatUsd(summary.total_earned)}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Paid commissions + collected subscriptions
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader className="flex flex-row items-center justify-between pb-2">
                    <CardTitle className="text-sm font-medium text-muted-foreground">
                        Commission
                    </CardTitle>
                    <span className="flex size-8 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                        <Percent className="size-4" />
                    </span>
                </CardHeader>
                <CardContent>
                    <p className="text-2xl font-semibold tracking-tight tabular-nums">
                        {formatUsd(summary.commission_paid)}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                        Paid ·{' '}
                        <span className="font-medium text-amber-600 dark:text-amber-400">
                            {formatUsd(summary.commission_owed)} still owed
                        </span>
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader className="flex flex-row items-center justify-between pb-2">
                    <CardTitle className="text-sm font-medium text-muted-foreground">
                        Subscription Revenue
                    </CardTitle>
                    <span className="flex size-8 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                        <CreditCard className="size-4" />
                    </span>
                </CardHeader>
                <CardContent>
                    <p className="text-2xl font-semibold tracking-tight tabular-nums">
                        {summary.subscriptions_available
                            ? formatUsd(summary.subscription_revenue)
                            : '—'}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {summary.subscriptions_available
                            ? `${summary.subscription_invoice_count.toLocaleString()} paid ${summary.subscription_invoice_count === 1 ? 'invoice' : 'invoices'}${stripeSubscriptions.truncated ? ' (capped)' : ''}`
                            : (stripeSubscriptions.error ??
                              'Stripe unavailable')}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader className="flex flex-row items-center justify-between pb-2">
                    <CardTitle className="text-sm font-medium text-muted-foreground">
                        Referral Bonuses Paid
                    </CardTitle>
                    <span className="flex size-8 items-center justify-center rounded-lg bg-rose-500/10 text-rose-600 dark:text-rose-400">
                        <Gift className="size-4" />
                    </span>
                </CardHeader>
                <CardContent>
                    <p className="text-2xl font-semibold tracking-tight text-rose-600 tabular-nums dark:text-rose-400">
                        {summary.referral_bonuses_paid > 0
                            ? `-${formatUsd(summary.referral_bonuses_paid)}`
                            : formatUsd(0)}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                        Platform cost
                        {summary.referral_bonuses_pending > 0
                            ? ` · ${formatUsd(summary.referral_bonuses_pending)} pending`
                            : ''}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader className="flex flex-row items-center justify-between pb-2">
                    <CardTitle className="text-sm font-medium text-muted-foreground">
                        Net Earnings
                    </CardTitle>
                    <span
                        className={cn(
                            'flex size-8 items-center justify-center rounded-lg',
                            netIsNegative
                                ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400'
                                : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
                        )}
                    >
                        <TrendingUp className="size-4" />
                    </span>
                </CardHeader>
                <CardContent>
                    <p
                        className={cn(
                            'text-2xl font-semibold tracking-tight tabular-nums',
                            netIsNegative
                                ? 'text-rose-600 dark:text-rose-400'
                                : 'text-emerald-600 dark:text-emerald-400',
                        )}
                    >
                        {netIsNegative
                            ? `-${formatUsd(Math.abs(summary.net_earnings))}`
                            : formatUsd(summary.net_earnings)}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                        {summary.stripe_fees_available
                            ? `After referral bonuses and ${formatUsd(summary.stripe_fees)} Stripe fees${summary.stripe_fees_truncated ? ' (capped)' : ''}`
                            : 'After referral bonuses, before Stripe fees (couldn’t load them)'}
                    </p>
                </CardContent>
            </Card>
        </section>
    );
}
