import { Head } from '@inertiajs/react';
import { EarningsByMonthChart } from '@/components/admin/earnings/earnings-by-month-chart';
import { EarningsSummaryCards } from '@/components/admin/earnings/earnings-summary-cards';
import { PayoutFeeLedger } from '@/components/admin/earnings/payout-fee-ledger';
import { StripeBalanceCard } from '@/components/admin/earnings/stripe-balance-card';
import Heading from '@/components/heading';
import { FlashAlert } from '@/components/shared/flash-alert';
import AdminLayout from '@/layouts/admin-layout';
import type {
    EarningsFilters,
    MonthlyEarningPoint,
    PayoutFeeLedgerPaginator,
    PlatformEarningsSummary,
    StripeBalanceSnapshot,
    StripeSubscriptionsMeta,
} from '@/types/admin-earnings';

type Props = {
    summary: PlatformEarningsSummary;
    earnings_by_month: MonthlyEarningPoint[];
    ledger: PayoutFeeLedgerPaginator;
    stripe_balance: StripeBalanceSnapshot;
    stripe_subscriptions: StripeSubscriptionsMeta;
    filters: EarningsFilters;
};

export default function AdminEarningsIndex({
    summary,
    earnings_by_month,
    ledger,
    stripe_balance,
    stripe_subscriptions,
    filters,
}: Props) {
    return (
        <>
            <Head title="Platform Earnings — Admin" />

            <div className="space-y-6 p-6">
                <Heading
                    title="Platform Earnings"
                    description="Collected platform commissions, Stripe subscription revenue, referral bonus costs, and live Stripe account balance."
                />

                <FlashAlert className="space-y-2" />

                <EarningsSummaryCards
                    summary={summary}
                    stripeSubscriptions={stripe_subscriptions}
                />

                <StripeBalanceCard balance={stripe_balance} />

                <EarningsByMonthChart
                    data={earnings_by_month}
                    subscriptionsAvailable={summary.subscriptions_available}
                />

                <PayoutFeeLedger ledger={ledger} filters={filters} />
            </div>
        </>
    );
}

AdminEarningsIndex.layout = (page: React.ReactNode) => (
    <AdminLayout
        breadcrumbs={[
            { title: 'Admin Dashboard', href: '/admin' },
            { title: 'Platform Earnings', href: '/admin/earnings' },
        ]}
    >
        {page}
    </AdminLayout>
);
