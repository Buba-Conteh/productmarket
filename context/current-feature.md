# Current Feature — Product Purchase Reimbursement (Slice 2)

**Status:** 🟡 Implemented — awaiting migration, review & staging verification (see context/features/product-shipping-and-reimbursement.md)
**Branch:** `feature/product-purchase-reimbursement`

## Goals

1. Support `creator_purchases` and `either` fulfillment methods on campaigns with configurable USD reimbursement cap, tax allowance guidance, delivery-cost coverage, and store instructions.
2. Fund product reimbursements through a separate `product_fundings` pool with atomic cap reservations on creator approval (releasing unused allowance when actual approved expense is lower).
3. Support private receipt uploads (`local` disk), brand expense review (approve / request corrections / reject), and exact-once zero-commission `product_reimbursement` Stripe Connect payouts triggered only once BOTH receipt and content are approved (never touching ordinary campaign escrow or video-rights transfer).
4. Expose separate Content Earnings vs. Product Reimbursements breakdowns in the creator Wallet.

## History

- Creator Default Highlights (TikTok video picker) — merged into `staging`, see context/features/creator-default-highlights.md
- Shipping Application & Brand Review UX Overhaul — merged into `staging`, see context/features/shipping-apply-review-ux.md
- Campaign Flow UI/UX Overhaul — merged into `staging`, see context/features/campaign-flow-ui-ux.md
- Brand-shipped product samples & platform deadline rules — implemented on `staging`, see context/features/product-shipping-samples.md and context/features/deadlines-and-time-limits.md
- Brand video ownership & content library — implemented on `feature/brand-video-ownership`, see context/features/brand-video-ownership.md
- Creator growth quick wins — implemented on `feature/creator-growth-quick-wins`, see context/features/creator-growth-quick-wins.md
- Email verification by code — implemented on `feature/email-verification-code`, see context/features/email-verification-code.md
- Guided product tour — implemented on `feature/guided-tour`, see context/features/guided-product-tour.md
