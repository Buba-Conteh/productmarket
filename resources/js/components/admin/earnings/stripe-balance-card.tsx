import { router } from '@inertiajs/react';
import { AlertCircle, Landmark, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { HeldFundsBreakdown } from '@/components/admin/earnings/held-funds-breakdown';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatUsd } from '@/lib/format';
import { refresh as refreshEarnings } from '@/routes/admin/earnings';
import type { StripeBalanceSnapshot } from '@/types/admin-earnings';

type Props = {
    balance: StripeBalanceSnapshot;
};

function formatCurrencyAmount(amount: number, currency: string): string {
    if (currency === 'USD') {
        return formatUsd(amount);
    }

    try {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency,
        }).format(amount);
    } catch {
        return `${currency} ${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }
}

export function StripeBalanceCard({ balance }: Props) {
    const [refreshing, setRefreshing] = useState(false);

    const extraCurrencies = balance.balances.filter(
        (entry) =>
            entry.currency !== 'USD' &&
            (entry.available !== 0 || entry.pending !== 0),
    );

    const handleRefresh = () => {
        setRefreshing(true);
        router.post(
            refreshEarnings.url(),
            {},
            {
                preserveScroll: true,
                onFinish: () => setRefreshing(false),
            },
        );
    };

    return (
        <Card>
            <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="space-y-1">
                    <div className="flex items-center gap-2">
                        <Landmark className="size-4 text-muted-foreground" />
                        <CardTitle>Stripe Platform Balance</CardTitle>
                        {balance.available && (
                            <Badge variant="outline" className="text-xs">
                                Live
                            </Badge>
                        )}
                    </div>
                    <CardDescription>
                        Everything in the platform Stripe account. Most of it is
                        escrow held for creators and brands, not platform
                        earnings.
                    </CardDescription>
                </div>

                <div className="flex items-center gap-3">
                    {balance.fetched_at && (
                        <span className="text-xs text-muted-foreground">
                            Synced{' '}
                            {new Date(balance.fetched_at).toLocaleTimeString(
                                [],
                                {
                                    hour: 'numeric',
                                    minute: '2-digit',
                                },
                            )}
                        </span>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={refreshing}
                        onClick={handleRefresh}
                    >
                        <RefreshCw
                            className={`mr-1.5 size-3.5 ${refreshing ? 'animate-spin' : ''}`}
                        />
                        {refreshing ? 'Refreshing…' : 'Refresh Stripe'}
                    </Button>
                </div>
            </CardHeader>

            <CardContent className="space-y-4">
                {!balance.available ? (
                    <Alert>
                        <AlertCircle className="size-4" />
                        <AlertDescription>
                            {balance.error ??
                                'Live Stripe balance is currently unavailable.'}
                        </AlertDescription>
                    </Alert>
                ) : (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="rounded-xl border border-emerald-500/25 bg-emerald-500/5 p-4">
                                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    Available
                                </p>
                                <p className="mt-1 text-2xl font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                    {formatUsd(balance.usd_available)}
                                </p>
                            </div>

                            <div className="rounded-xl border border-border bg-muted/30 p-4">
                                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    Pending Settlement
                                </p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">
                                    {formatUsd(balance.usd_pending)}
                                </p>
                            </div>
                        </div>

                        <HeldFundsBreakdown balance={balance} />

                        {extraCurrencies.length > 0 && (
                            <div className="flex flex-wrap gap-2 text-xs text-muted-foreground">
                                {extraCurrencies.map((entry) => (
                                    <span
                                        key={entry.currency}
                                        className="rounded-md border border-border bg-muted/40 px-2.5 py-1 tabular-nums"
                                    >
                                        {entry.currency}:{' '}
                                        {formatCurrencyAmount(
                                            entry.available,
                                            entry.currency,
                                        )}{' '}
                                        available ·{' '}
                                        {formatCurrencyAmount(
                                            entry.pending,
                                            entry.currency,
                                        )}{' '}
                                        pending
                                    </span>
                                ))}
                            </div>
                        )}
                    </>
                )}
            </CardContent>
        </Card>
    );
}
