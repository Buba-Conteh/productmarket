# Current Feature — Admin Platform Earnings

**Status:** 🟡 On `staging`, awaiting verification (see context/features/platform-earnings.md)
**Branch:** `feature/platform-earnings` (from `staging`)

## Goals

1. Add a **Platform Earnings** page (`/admin/earnings`) in the admin sidebar.
2. Show summary cards: total earned, commission (paid / still owed), subscription revenue actually collected from Stripe invoices, referral bonuses paid out (platform cost), and net earnings.
3. Show **Earnings by Month** chart comparing commission and collected subscriptions.
4. Show a filterable, paginated **Payout Fee Ledger** listing campaign, creator, gross amount, platform fee, status, and date.
5. Show the live **Stripe Balance** (available and pending) of the platform account, cached briefly with a manual refresh action and graceful fallback when Stripe is unavailable.
6. Fix existing `/admin/analytics`: add it to the admin sidebar, wrap it in `AdminLayout`, replace PostgreSQL-only `DATE_TRUNC` so it runs on SQLite, exclude `product_reimbursement` from monthly GMV, and add commission still owed.

## Progress

- [x] Feature plan & branch (`feature/platform-earnings`)
- [x] `PlatformEarningsService` + `StripePlatformAccountService` (cached balance & paid subscription invoices)
- [x] `AdminEarningsController` + routes (`/admin/earnings`, `/admin/earnings/refresh`)
- [x] Frontend Platform Earnings page + components + admin sidebar links
- [x] Fix `/admin/analytics` (layout, sidebar link, SQLite compatibility, fees still owed)
- [x] Feature tests (`AdminEarningsTest`, `AdminAnalyticsTest`), Pint, ESLint, Prettier, TypeScript, Vite build
- [ ] Test on `staging`, then merge to `main`

## History

- Emailed Code for Manual Payouts — merged into `main`, see context/features/admin-send-payout.md
- Payment Review Follow-ups — merged into `staging`, see context/features/payment-review-followups.md
- System Flow Defect Fixes (BUG-01 – BUG-20) — merged into `staging`, see context/features/system-flow-defect-fixes.md
- Product Purchase Reimbursement (Slice 2) — merged into `staging`, see context/features/product-shipping-and-reimbursement.md
- Creator Default Highlights (TikTok video picker) — merged into `staging`, see context/features/creator-default-highlights.md
- Shipping Application & Brand Review UX Overhaul — merged into `staging`, see context/features/shipping-apply-review-ux.md
- Campaign Flow UI/UX Overhaul — merged into `staging`, see context/features/campaign-flow-ui-ux.md
- Brand-shipped product samples & platform deadline rules — implemented on `staging`, see context/features/product-shipping-samples.md and context/features/deadlines-and-time-limits.md
- Brand video ownership & content library — implemented on `feature/brand-video-ownership`, see context/features/brand-video-ownership.md
- Creator growth quick wins — implemented on `feature/creator-growth-quick-wins`, see context/features/creator-growth-quick-wins.md
- Email verification by code — implemented on `feature/email-verification-code`, see context/features/email-verification-code.md
- Guided product tour — implemented on `feature/guided-tour`, see context/features/guided-product-tour.md
