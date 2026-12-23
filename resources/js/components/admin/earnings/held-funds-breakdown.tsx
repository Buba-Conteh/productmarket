import { formatUsd } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { StripeBalanceSnapshot } from '@/types/admin-earnings';

type Props = {
    balance: StripeBalanceSnapshot;
};

/** Splits the Stripe balance into money held for others and the platform's own share. */
export function HeldFundsBreakdown({ balance }: Props) {
    const short = balance.platform_share < 0;

    return (
        <div className="rounded-xl border border-border p-4">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                Whose money is it?
            </p>

            <dl className="mt-3 space-y-2 text-sm tabular-nums">
                <div className="flex justify-between gap-4">
                    <dt className="text-muted-foreground">
                        Held in campaign escrow
                    </dt>
                    <dd>{formatUsd(balance.escrow_held)}</dd>
                </div>
                {balance.product_funding_held > 0 && (
                    <div className="flex justify-between gap-4">
                        <dt className="text-muted-foreground">
                            Held in product funding
                        </dt>
                        <dd>{formatUsd(balance.product_funding_held)}</dd>
                    </div>
                )}
                {balance.referral_bonuses_owed > 0 && (
                    <div className="flex justify-between gap-4">
                        <dt className="text-muted-foreground">
                            Referral bonuses owed
                        </dt>
                        <dd>{formatUsd(balance.referral_bonuses_owed)}</dd>
                    </div>
                )}
                <div className="flex justify-between gap-4 border-t border-border pt-2 font-semibold">
                    <dt>Platform&apos;s own share (estimate)</dt>
                    <dd
                        className={cn(
                            short
                                ? 'text-rose-600 dark:text-rose-400'
                                : 'text-emerald-700 dark:text-emerald-400',
                        )}
                    >
                        {short
                            ? `-${formatUsd(Math.abs(balance.platform_share))}`
                            : formatUsd(balance.platform_share)}
                    </dd>
                </div>
            </dl>

            <p className="mt-3 text-xs text-muted-foreground">
                Escrow belongs to creators (including payouts owed but not yet
                sent) or goes back to brands, so it isn&apos;t platform money.
                Escrow on cancelled campaigns still counts while creators are
                owed from it.
                {short &&
                    ' The balance is below what is held: some escrow is not covered by money in Stripe.'}
            </p>
        </div>
    );
}
