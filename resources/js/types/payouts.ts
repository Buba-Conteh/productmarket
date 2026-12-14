export type PayoutAccountStatus = 'pending' | 'active' | 'restricted';

/** Wallet figures computed server-side from the creator's payout rows. */
export type WalletSummary = {
    total_earned: string;
    pending_earnings: string;
    awaiting_account: string;
    failed_amount: string;
    paid_count: number;
    pending_count: number;
    content_earned?: string;
    content_pending?: string;
    reimbursements_paid?: string;
    reimbursements_pending?: string;
};
