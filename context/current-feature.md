# Current Feature — Ripple Closing Refund

**Status:** 🟡 On `staging`, awaiting verification (see context/features/ripple-closing-refund.md)
**Branch:** `feature/ripple-closing-refund` (from `staging`)

## Goals

1. Closing a Ripple campaign starts a 14-day earning period (admin setting), then ends it and refunds the unused budget.
2. Newly published Ripple campaigns close at their deadline.
3. Entries still in review when the campaign ends are marked not selected; the brand is reminded 3 days before.
4. Off by default, and campaigns that already exist are untouched.
5. "End & refund" can't take money creators are waiting for: refused for ended contests with entries in review and for Ripple campaigns in their earning period. Not behind the switch.

## Progress

- [x] Migration, service, hourly job, notifications
- [x] Brand, creator and admin screens, Terms section 5
- [x] Tests
- [x] Merge into `staging`
- [ ] Test on `staging`, then merge to `main`
- [ ] Switch on `FEATURE_RIPPLE_CLOSING_REFUND`

## History

- Admin Platform Earnings — on `staging`, awaiting verification, see context/features/platform-earnings.md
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
