# Current Feature — Payment Review Follow-ups

**Status:** 🟢 Implemented, awaiting commit approval (see context/features/payment-review-followups.md)
**Branch:** `fix/payment-review-followups` (from `staging`)
**Source:** two code reviews of the system flow defect fixes (context/features/system-flow-defect-fixes.md). Only the findings confirmed as valid are in scope.

## Goals

1. **A failed transfer never strands a held payout:** a payout released when the balance reached the minimum payout is sent on its automatic retry, whatever the balance is by then.
2. **Cancelling never records a refund Stripe refused:** if Stripe refuses the refund, the campaign stays as it was and the brand can try again. The Stripe call runs after the database transaction, not inside it.
3. **Cancelling can't race:** cancel locks the campaign's terms row. A second cancel, an approval, a milestone payout, a winner pick, the prize split and the deadline job wait for it and re-read the campaign status, so nothing is approved or paid against money being refunded.
4. **Republishing a cancelled campaign charges only what is missing:** the budget, less what the brand still has in earlier deposits net of refunds.
5. **A contest prize is paid once:** picking a winner claims the entry under the contest terms lock, which the prize split and the deadline job also take.
6. **Form checks:** a Pitch bid can't be more than the campaign's total budget. (The upfront-fee check on edit stays as it was: the form leaves the budget out only when the brand cleared it, and a draft then saves the budget as $0, so refusing the fee is right. See the feature doc.)
7. **Tests don't call Stripe:** the brand onboarding and creator billing tests use `FakeStripe`.

Not in scope: the product decisions in `KnownDefectsTest.php` (GAP-01, 02, 03, 06), and the two review points found not to be valid (a refund ID overwritten with null; the escrow check on Pitch payments).

## Decisions

- **One lock per campaign for money:** the terms row (`campaign_ripple_details`, `campaign_pitch_details` or `campaign_contest_details`), always taken before the campaign row and the deposits, so locks are taken in the same order everywhere.
- **Refund after the transaction:** the cancellation and its refund are recorded under the lock, then Stripe is called. If Stripe refuses, both are taken back and the brand sees an error, as a failed escrow charge on publish does.
- **Republish amount:** the budget minus what the campaign's deposits still count (held minus refunded). Money already spent or still owed to creators stays in the earlier deposits, so only the difference is charged; nothing at all when the deposits already cover the budget.

## Progress

- [x] Held payout retry
- [x] Cancel: refund failure, refund outside the transaction, locks
- [x] Approvals, milestones, winner pick, prize split and deadline job re-check the status under the lock
- [x] Republish charges only what is missing
- [x] Form checks (bid vs budget; upfront fee check kept)
- [x] Tests for each fix (each fails on the old code); older Stripe tests use `FakeStripe`
- [x] Full suite (404 passed), Pint, build
- [x] Docs
- [ ] Commit (awaiting approval), then test on `staging` before `main`

## History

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
