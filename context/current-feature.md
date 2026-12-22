# Current Feature — Emailed Code for Manual Payouts

**Status:** 🟡 On `staging`, awaiting verification (see context/features/admin-send-payout.md)
**Branch:** `feature/payout-send-code`, then `fix/payout-security-gaps` (from `staging`)

## Goals

1. Clicking **Send now** on `/admin/payouts` emails the admin a 6-digit code.
2. The payout is only sent once the admin enters that code.
3. A code works once, expires, and is tied to one admin and one payout.
4. **Retry** on a failed payout needs a code too.
5. An admin must enter their password to change their email.

## Progress

- [x] Code service, table, email, routes
- [x] Code entry in the confirmation dialog
- [x] Tests and docs
- [x] Full suite (424 passed), Pint, build
- [ ] Test on `staging`, then merge to `main`

## History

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
