# Current Feature — System Flow Defect Fixes

**Status:** 🟢 Committed, not yet pushed or merged (see context/features/system-flow-defect-fixes.md)
**Branch:** `fix/system-flow-defects` (from `test/full-system-flow`, which adds the system flow suite on top of `staging`)
**Source:** the 20 defects in context/full-system-flow-test-report.md (§5). The design gaps in §6 need product decisions and are not part of this fix.

## Goals

Fix every defect so that no flow pays a creator more than once, or more than the brand put into escrow, and the remaining wrong behaviour is corrected. Each fix is proven by turning its reproduction in `tests/Feature/SystemFlow/KnownDefectsTest.php` into a test of the correct behaviour.

1. **Pitch payment once, and only for a real post** (BUG-01, BUG-02): "Confirm post & pay" can never pay a deal twice and is hidden once paid; marking a Pitch entry live requires the posted link.
2. **No resubmitting a submitted entry** (BUG-03): the entry form refuses creators who already submitted; a draft save never downgrades a submitted entry.
3. **View sync never re-pays milestones** (BUG-04, BUG-10): platform API errors are logged as failed syncs; stored view counts never go down; milestones are counted on the entry's total views across platforms against the milestones already paid.
4. **Bids and fees stay inside the budget** (BUG-07, BUG-08, BUG-09): Pitch bids must sit in the brand's range and accepted bids within the budget cap; Ripple fees can't exceed the budget and approvals stop when the budget can't cover another fee; $0 fees create no payout.
5. **Cancelling keeps money owed to creators** (BUG-05, BUG-06): cancel refunds only what is not owed; nothing new is approved or paid on a cancelled campaign; the latest deposit is the one refunded.
6. **Escrow and payout bookkeeping** (BUG-12, BUG-15, BUG-16, BUG-17): unawarded contest prize money is refunded when the contest completes; reaching the minimum payout releases every held payout; fee + net always equals gross; escrow status follows releases.
7. **Smaller fixes** (BUG-11, BUG-13, BUG-14, BUG-18, BUG-19, BUG-20): plan limit and subscription checked on publish; correct prize in the "You won" email; entries limited to the campaign's platforms and content types; draft saves don't close edit requests; discovery search works on every database; refused submissions leave no uploaded file.

## Decisions

- **Pitch payment stays automatic on posting.** Commit `3f1629d` deliberately removed the brand confirmation step, so BUG-01/BUG-02 are fixed within that design: the old confirm action is kept only as a once-only fallback, and a posted link is now required to go live.
- **An accepted Pitch bid is locked in escrow** (database-schema.md: "Accepted bid locks in escrow"; `approvePitch()`: "accept the bid, lock escrow"). Cancelling a campaign therefore keeps accepted, unpaid bids reserved and the creator can still post and be paid. Payouts not yet transferred are reserved the same way.
- **No unique index on `entry_ripple_earnings`.** Code guards and locks prevent duplicate milestones instead; rows written before the fix can already repeat milestone numbers. Milestones already paid are counted, not read from the highest number.
- **Fee rounding:** the fee is rounded half up to the cent and the creator gets the rest.
- **Not added:** a `max_payout_per_creator ≥ initial_fee` rule (no error slot for that field in the wizard, and a low cap never overpays).
- **Extra fix found on the way:** `EntryService::submit()` now marks open edit requests addressed, because the entry wizard resubmits through the store route.

## Progress

- [x] All 20 defects fixed; reproductions replaced by expected-behaviour tests in the flow test files
- [x] `KnownDefectsTest.php` trimmed to the open design gaps (GAP-01, 02, 03, 06)
- [x] System flow suite and full suite green; Pint, ESLint, Prettier and `tsc` clean on changed files
- [x] Docs: feature doc, test report §10, view-tracking and milestone docs updated
- [x] Committed on `fix/system-flow-defects`
- [ ] Push and test on `staging`, then merge to `main` (each step needs approval)

## History

- Product Purchase Reimbursement (Slice 2) — merged into `staging`, see context/features/product-shipping-and-reimbursement.md
- Creator Default Highlights (TikTok video picker) — merged into `staging`, see context/features/creator-default-highlights.md
- Shipping Application & Brand Review UX Overhaul — merged into `staging`, see context/features/shipping-apply-review-ux.md
- Campaign Flow UI/UX Overhaul — merged into `staging`, see context/features/campaign-flow-ui-ux.md
- Brand-shipped product samples & platform deadline rules — implemented on `staging`, see context/features/product-shipping-samples.md and context/features/deadlines-and-time-limits.md
- Brand video ownership & content library — implemented on `feature/brand-video-ownership`, see context/features/brand-video-ownership.md
- Creator growth quick wins — implemented on `feature/creator-growth-quick-wins`, see context/features/creator-growth-quick-wins.md
- Email verification by code — implemented on `feature/email-verification-code`, see context/features/email-verification-code.md
- Guided product tour — implemented on `feature/guided-tour`, see context/features/guided-product-tour.md
