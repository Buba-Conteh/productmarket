# System Flow Defect Fixes (BUG-01 – BUG-20)

**Status:** 🟢 Merged into `staging`. Follow-ups from two code reviews: `context/features/payment-review-followups.md`
**Date:** 2026-12-13
**Source:** the 20 defects found by the full system flow run, see `context/full-system-flow-test-report.md` §5. The six design gaps in §6 need product decisions and are not part of this work.

---

## Overview

The system flow run found edge cases where a creator could be paid **more than once or more than the brand put into escrow**: Pitch deals paid on every click, resubmitted entries paid twice, milestones re-paid after an API outage, bids and fees outside the budget, and payouts continuing after a cancellation. It also found smaller bookkeeping and validation faults. All 20 are fixed.

The fixes follow three rules:

1. **Every money action happens once.** Status changes that release money use a single conditional update (`EntryService::claimStatus()`), and the campaign's terms row is locked while budget is spent, so double clicks and overlapping jobs can't pay twice.
2. **Nothing is paid beyond escrow.** Bids, accepted bids and upfront fees are checked against the campaign's range and remaining budget. A cancelled campaign keeps only the money already owed to creators, and nothing new is approved or paid on it.
3. **Escrow bookkeeping lives in one place.** The new `App\Services\EscrowService` works out what is owed, what is refundable, and which deposit a payout comes from, and moves the escrow status on.

No migrations. No request field was added or renamed; existing fields only got stricter validation.

---

## Fixes

### Pitch deals

| Bug | Fix |
|---|---|
| **BUG-01** Pitch paid on every "Confirm post & pay" click | `confirmPitchLive()` locks the entry, refuses with *"This deal has already been paid."* if a `pitch_payment` exists, and refuses a $0 price. `markLive()` only pays a deal with no payment yet. The brand page hides the button once the deal is paid. |
| **BUG-02** Paid on the creator's word, no link | Pitch payment stays automatic on posting (commit `3f1629d` removed the brand confirmation on purpose), but `markLive()` now requires the link to the live post: a validation error on `platform_urls`, *"Add the link to your live post before marking it as live."*, shown on the creator's entry page. "Confirm post & pay" is now only a once-only fallback for live deals without a payment. |
| **BUG-08** Bids not limited to the range or budget | `StoreEntryRequest` checks `proposed_bid` against `min_bid`/`max_bid`. `approvePitch()` locks the Pitch terms and checks the accepted bid (`ensureBidFitsTerms()`): above 0, inside the bid range, and together with the other accepted bids within `budget_cap`. Errors go on `accepted_bid`, shown under the brand's accept-amount input. |

### Entries

| Bug | Fix |
|---|---|
| **BUG-03** Re-posting the entry form resets a submitted entry | `CreatorEntryController::store()` sends a creator who already has a non-draft entry back to it with *"You already have an entry for this campaign."* `EntryService::saveDraft()` refuses to touch a non-draft entry (403). Approvals claim the status atomically. |
| **BUG-14** Any platform or content type accepted | `StoreEntryRequest` limits `platform_ids` to the campaign's platforms and `content_type_id` to its content types (when it names any). |
| **BUG-18** "Save draft" closes the brand's edit request | `resubmit()` addresses the edit request only on a real resubmission; a draft save redirects with "Draft saved." Also, `EntryService::submit()` now marks open edit requests addressed, because the entry wizard resubmits through the store route, not the resubmit route. |
| **BUG-20** Upload kept when a submission is refused | `store()` and `resubmit()` run `validateCanSubmit()` and the requirements check before storing the upload. |

### Ripple and view sync

| Bug | Fix |
|---|---|
| **BUG-04** API outage stored as 0 views → milestones re-paid | The TikTok, YouTube and Instagram providers throw `PlatformConnectionException::syncFailed()` on API errors, missing videos and links with no video ID, instead of returning 0. The sync logs it as a failed sync. A stored view count never goes down: a lower reading is logged but not stored. Long API error messages are trimmed to fit `view_sync_logs.error_message`. |
| **BUG-10** Milestones counted per platform | Milestones are paid once all of an entry's platforms are synced (`ViewSyncService::payDueMilestones()`), on the entry's **total** verified views, for every milestone reached beyond the milestones already paid. The terms row is locked while paying. |
| **BUG-07** Upfront fees not checked against the budget | `initial_fee` must be ≤ `total_budget` on create and update (error shown on the brand edit page), and on publish for older drafts. `approveRipple()` refuses with *"There is not enough budget left in this campaign to pay another upfront fee."* when the rest of the budget can't cover it. |
| **BUG-09** $0 upfront fee → broken $0 transfer | A $0 fee creates no payout. `PayoutService` settles any $0 payout without a Stripe transfer, and always sends Stripe the amount (no top-level `array_filter`). |

### Cancellation and escrow

| Bug | Fix |
|---|---|
| **BUG-05** Cancel ignores money owed; payouts continue after cancel | Cancel refunds `EscrowService::refundableOnCancel()`: what is left in the deposit minus the money owed to creators. Money owed means payouts not yet transferred (pending, processing or failed) plus accepted Pitch bids not yet paid. Ripple and Pitch approvals refuse with *"This campaign is no longer running."* unless the campaign is active or closed, and milestones are only paid for active or closed campaigns. A creator with an accepted bid can still post and be paid; a deal whose escrow was refunded in full (cancelled before this fix) is refused. |
| **BUG-06** Second deposit never refunded (PostgreSQL) | `Campaign::escrowTransaction()` is `hasOne()->latestOfMany()`, so cancel always refunds the current deposit. Eager loads that select columns now qualify them (`escrow_transactions.id`, …) because the relation joins a subquery. Payouts are released from the oldest deposit still holding money. |
| **BUG-12** Unused runner-up prize stuck in escrow | `EscrowService::refundUnawardedPrize()` refunds what the contest did not award. It runs after the brand picks a winner, after the deadline job ranks one, and after a prize split. A Stripe failure is logged and nothing is recorded, so choosing the winner never fails because of it. |
| **BUG-17** Escrow status never leaves `held` | Every release or refund moves the deposit to `partially_released` or `fully_released` (with `fully_released_at`). A cancelled campaign's deposit stays `refunded`. |

### Payouts

| Bug | Fix |
|---|---|
| **BUG-15** Minimum payout strands earlier held payouts | When a payout is sent because the balance reached the minimum, the creator's other held payouts are sent too (`executeTransfer(..., ignoreMinimum: true)`). Payouts waiting for an automatic retry keep their schedule. |
| **BUG-16** Fee + net = gross + $0.01 | The fee is rounded half up to the cent and the creator gets the rest, so fee + net always equals gross. |

### Smaller fixes

| Bug | Fix |
|---|---|
| **BUG-11** Plan limit and subscription not checked on publish | The publish and republish routes now use `brand.subscribed` and `brand.campaign_limit`, as campaign creation does. |
| **BUG-13** "You won" email says $0 | The email shows the prize from the winner's payout, before and after the fee: *"Your prize of $1,000.00 ($850.00 after the platform fee) will be transferred to your account."* |
| **BUG-19** Discovery search crashes on SQLite | `whereLike()` / `orWhereLike()`: case-insensitive on every database. |

---

## Decisions

- **Pitch payment stays automatic on posting**, now with a required link (see BUG-02). The brand's confirmation step was removed on purpose in `3f1629d`.
- **An accepted Pitch bid is locked in escrow** (database-schema.md: "Accepted bid locks in escrow"). Cancelling keeps accepted, unpaid bids and owed payouts reserved.
- **No unique index on `entry_ripple_earnings`.** Code guards and locks prevent duplicates instead. Production rows written before this fix can already repeat milestone numbers, which a unique index would reject. For the same reason the milestones already paid are **counted**, not read from the highest `milestone_number`: an entry paid `[1, 1]` under per-platform counting has had two milestones.
- **Fee rounding:** half up on the fee, creator gets the remainder.
- **Not added:** the report's suggested `max_payout_per_creator ≥ initial_fee` rule. The campaign wizard has no error slot for that field, and a low cap never causes an overpayment.

---

## Behaviour changes to know about

**Creators**
- A Pitch bid must sit inside the brand's bid range.
- A Pitch entry needs the link to the live post before it can be marked live (TikTok direct posting passes the link automatically).
- An entry can only use the campaign's platforms and content types.
- Sending the entry form again after submitting goes to the existing entry instead.

**Brands**
- An accepted bid must be inside the bid range and the remaining budget; the error shows under the amount.
- "Confirm post & pay" disappears once a deal is paid.
- A Ripple upfront fee can't exceed the total budget, and approvals stop when the budget can't cover another fee.
- Publishing and republishing need an active subscription and respect the plan's campaign limit.
- An unawarded contest prize is refunded automatically when the contest completes.
- Cancelling refunds less when money is still owed to creators.

**Operations**
- With deadline enforcement on, `EnforceDeadlinesJob` auto-approves pending entries through the same checks. A Pitch whose bid no longer fits, or a Ripple fee the budget can't cover, is logged ("Deadline enforcement failed") and left for the brand.
- Escrow status now moves to `partially_released` / `fully_released`.
- A failed platform API call now shows as a failed sync in `view_sync_logs`, not as a successful sync with 0 views.

---

## Files

**New**
- `app/Services/EscrowService.php`: owed/refundable/unspent amounts, `release()`, `refundUnawardedPrize()`, `refundToBrand()`, status settlement.

**Changed**
- `app/Services/EntryService.php`: atomic status claims, bid/budget checks, campaign-running checks, Pitch payment once, link required for Pitch, draft never downgrades a submitted entry, `submit()` addresses edit requests, unawarded prize refund.
- `app/Services/PayoutService.php`: fee rounding, $0 payouts, always-sent amount, release held payouts at the minimum, escrow release via `EscrowService`.
- `app/Services/CampaignService.php`: cancel refunds only what is not owed, ripple fee check on publish, `whereLike` search, qualified escrow columns.
- `app/Services/Social/ViewSyncService.php`: count never goes down, milestones on total views after all platforms sync, only for running campaigns, trimmed error messages.
- `app/Services/Social/Providers/{TikTok,YouTube,Instagram}Provider.php`: throw on failure instead of returning 0.
- `app/Services/ContestWinnerWindowService.php`, `app/Jobs/ResolveContestDeadlineJob.php`: refund unawarded prize.
- `app/Models/Campaign.php`: `escrowTransaction()` → `latestOfMany()`.
- `app/Http/Controllers/Entry/CreatorEntryController.php`: no second submission, checks before storing the upload, edit request only addressed on resubmission.
- `app/Http/Requests/Entry/StoreEntryRequest.php`: campaign platforms and content types, bid range.
- `app/Http/Requests/Campaign/{Store,Update}CampaignRequest.php`: `initial_fee ≤ total_budget`.
- `app/Notifications/EntryWon.php`: prize line.
- `routes/campaign.php`: subscription and plan limit on publish/republish.
- `resources/js/pages/entries/brand/show.tsx`: hide "Confirm post & pay" once paid; accepted-bid error.
- `resources/js/pages/entries/creator/show.tsx`: posted-link error.
- `resources/js/pages/campaigns/brand/edit.tsx`: upfront fee error.

---

## Tests

Each defect's reproduction in `tests/Feature/SystemFlow/KnownDefectsTest.php` was replaced by a test of the expected behaviour in the matching flow test file. `KnownDefectsTest.php` now holds only the four open design gaps (GAP-01, 02, 03, 06).

| Bugs | Test file | Tests |
|---|---|---|
| 01, 02, 05b, 08 | `PitchFlowTest.php` | pays a pitch exactly once; fallback confirm pays once; link needed to go live; accepted bid kept in escrow on cancel; refuses to pay when escrow was refunded in full; bids inside range and budget cap |
| 03, 04, 05a/c/d, 07, 09, 10 | `RippleFlowTest.php` | no second submission; failed or lower reading never re-pays; total views across platforms; legacy entries pay only what is still due; fees inside the budget; $0 fee; owed payout kept on cancel; no approvals or milestones after cancel |
| 09, 15, 16, 17 | `PayoutFlowTest.php` | every held payout sent at the minimum; $0 payout settled without a transfer; escrow partially → fully released; fee + net = gross for .10/.30/.90 amounts |
| 12, 13, 14, 18, 20 | `ContestFlowTest.php` | unused runner-up prize refunded; prize in the "You won" email; campaign platforms and content types; edit request kept open on draft save; no upload kept when refused |
| 06, 11, 19 | `CampaignLifecycleTest.php` | latest deposit refunded on cancel → republish → cancel (index dropped); plan limit and subscription on publish; case-insensitive search by title or brief |

**Results (2026-12-13):** system flow suite 114 passed; full suite 394 passed. Pint, ESLint, Prettier and `tsc` clean on the changed files.
