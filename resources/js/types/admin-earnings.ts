export type EarningsStatusFilter = 'all' | 'paid' | 'owed';

export type EarningsRangeFilter = 'all' | '30d' | '90d' | 'ytd';

export interface PlatformEarningsSummary {
    total_earned: number;
    commission_paid: number;
    commission_owed: number;
    commission_total: number;
    subscription_revenue: number;
    subscription_invoice_count: number;
    subscriptions_available: boolean;
    referral_bonuses_paid: number;
    referral_bonuses_pending: number;
    stripe_fees: number;
    stripe_fees_available: boolean;
    stripe_fees_truncated: boolean;
    net_earnings: number;
}

export interface MonthlyEarningPoint {
    month_key: string;
    month: string;
    commission: number;
    subscriptions: number;
    total: number;
}

export interface PayoutFeeLedgerRow {
    id: string;
    campaign_id: string | null;
    campaign_title: string;
    campaign_type: string | null;
    creator_name: string;
    creator_email: string | null;
    payout_type: string;
    gross_amount: string;
    platform_fee: string;
    status: 'pending' | 'processing' | 'paid' | 'failed';
    date: string;
    is_paid: boolean;
}

export interface PayoutFeeLedgerPaginator {
    data: PayoutFeeLedgerRow[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}

export interface StripeCurrencyBalance {
    currency: string;
    available: number;
    pending: number;
}

export interface StripeBalanceSnapshot {
    available: boolean;
    usd_available: number;
    usd_pending: number;
    balances: StripeCurrencyBalance[];
    fetched_at: string | null;
    error: string | null;
    /** Campaign escrow not yet paid out or refunded (includes owed creator payouts). */
    escrow_held: number;
    /** Product funding not yet paid out or refunded. */
    product_funding_held: number;
    held_for_others: number;
    /** Platform-funded referral bonuses owed but not yet sent. */
    referral_bonuses_owed: number;
    /** USD available + pending, minus what is held for others and owed referral bonuses. An estimate. */
    platform_share: number;
}

export interface StripeSubscriptionsMeta {
    available: boolean;
    fetched_at: string | null;
    truncated: boolean;
    error: string | null;
}

export interface EarningsFilters {
    status: EarningsStatusFilter;
    range: EarningsRangeFilter;
    search: string;
}
