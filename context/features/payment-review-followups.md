# Payment Review Follow-ups

**Status:** 🟢 Implemented on `fix/payment-review-followups` (from `staging`, not yet merged)
**Date:** 2026-12-13
**Source:** two code reviews of the system flow defect fixes (`context/features/system-flow-defect-fixes.md`). Only the findings confirmed as valid are in scope.

---

## Overview

The reviews found cases where money could still go wrong when two things happen at once, or when Stripe fails partway:

- a held payout whose transfer failed could stay stuck forever;
- cancelling recorded a refund even when Stripe refused it;
- cancelling could race with a second cancel, an approval, a milestone payout, a winner pick, the prize split or the deadline job;
- republishing a part-refunded campaign charged the full budget again;
- a contest prize could be paid twice;
- a Pitch bid could be larger than the whole campaign budget.

All of these are fixed. There are no migrations, and no request field was added or renamed.

The fixes follow one rule: **every action that commits or refunds campaign money takes the campaign's terms lock first, then reads the campaign status fresh.** That covers approvals, milestone payouts, winner picks, the prize split, the deadline job and cancelling. The terms lock is the `campaign_ripple_details`, `campaign_pitch_details` or `campaign_contest_details` row. A request that loaded the campaign before a cancel committed sees the cancel and stops.

---

## Fixes

| Finding | Fix |
|---|---|
| **Held payout stranded after a failed transfer.** A payout held below the minimum payout is released when another payout takes the balance over the minimum. If its transfer failed, the 15-minute retry ran after the other payout was paid. By then the balance was below the minimum again, so the retry held it again. It was then never released, because releases skip payouts waiting for a retry. | `PayoutService::executeTransfer()`: an automatic retry (`retry_count > 0`) is never held by the minimum payout. A payout sent below the minimum (such a retry) does not release the creator's other held payouts. |
| **Cancel recorded a refund Stripe refused**, and called Stripe inside the database transaction. | `CampaignService::cancel()` now works in two steps. **1.** Under the terms lock, it re-reads the status, records the refund on the latest deposit (`EscrowService::recordCancelRefund()`) and marks the campaign `cancelled`. **2.** After the transaction, it asks Stripe for the refund. If Stripe refuses (or the Stripe key is missing), it takes both back (`undoCancelRefund()`, previous status restored), logs the error, and shows the brand: *"We couldn't refund the campaign budget, so the campaign has not been cancelled. Please try again in a few minutes."* (422). The refund ID is stored only when Stripe returns one. |
| **Cancel took no locks.** A double click could refund twice (as long as the second refund still fitted inside the original charge). Stale requests could approve or pay against money being refunded. | Cancel locks the terms row, then the campaign row, then the deposits in id order (the same order as `EscrowService::release()`). It re-reads the status and refuses a second cancel with *"This campaign cannot be cancelled."* |
| **Stale campaign status in approvals and view sync.** These read the status from a campaign loaded before the lock (or, in view sync, before the platform API calls). | `EntryService::approveRipple()` / `approvePitch()` check that the campaign is running inside the transaction, after locking the terms, from a fresh read. `ViewSyncService::detectAndQueueMilestones()` locks the Ripple terms first, then reads the status fresh. |
| **Republish after a partial cancel charged the full budget.** | `CampaignService::republish()` charges `budget − (Σ held − Σ refunded)` over the campaign's deposits (`EscrowService::netDeposited()`). Money already spent, or still owed to creators, stays in the earlier deposits and still counts against the budget. It charges nothing, and creates no new deposit, when the earlier deposits already cover the budget. |
| **Winner pick had no claim and no lock**, so two picks at once could pay the prize twice. | `selectContestWinner()` locks the contest terms and re-reads the status. It refuses if a winner was already picked or the prize split, with *"Campaign must be active or closed to select a winner."* It claims the entry with one conditional update (`claimStatus()`). |
| **Prize split and deadline job on a stale campaign.** | `ContestWinnerWindowService::splitPrize()` re-reads the status under its lock and pays nothing on a cancelled contest. `process()` closes the contest only while it is still active (conditional update), so a cancel is never overwritten. `ResolveContestDeadlineJob` returns at once unless the contest is active or closed. When nobody posted, it closes the contest only while it is still active. When ranking, it locks the contest terms and pays only if the contest is still running and undecided. |
| **Pitch bid not checked against the budget cap.** | `StoreEntryRequest`: when the campaign has a budget cap, a bid above it is refused with *"Your bid can't be more than $1,000.00, the campaign's total budget."* (an accepted bid could never exceed it anyway). |
| **Older tests called live Stripe.** | `BrandOnboardingTest` and `CreatorGrowthQuickWinsTest` install `FakeStripe`. Price lookups return "No such price", so the pages use the configured prices, as they do when Stripe is unreachable. |

---

## Decisions

- **One lock per campaign for money: the terms row.** It is always taken before the campaign row and the deposits, so every path takes locks in the same order and none can deadlock another.
- **Refund after the transaction.** A Stripe call never runs while database locks are held. The refund is recorded first, so nothing else can count that money as available while Stripe is called. If Stripe refuses, the refund is taken back.
- **Republish amount = budget minus net deposited.** See the table above.
- **Upfront fee check on edit left unchanged.** One review said `UpdateCampaignRequest`'s `lte:total_budget` fails when the edit form leaves the budget out. The form leaves a field out only when the brand cleared it, and saving a draft stores a cleared budget as $0 (`syncTypeDetails()`). Refusing the fee is therefore correct. Comparing against the saved budget instead would let a draft save with a fee larger than its new $0 budget.

---

## Behaviour changes to know about

**Brands**
- If Stripe refuses the refund when cancelling, the campaign stays live and the brand sees an error asking them to try again. Previously the campaign was cancelled and the escrow showed a refund that never happened.
- A second click on "Cancel" is refused with *"This campaign cannot be cancelled."*
- Republishing a campaign that was cancelled with money still owed to creators charges only the missing part of the budget.

**Creators**
- A Pitch bid can't be more than the campaign's total budget.
- A payout released at the minimum payout, whose first transfer failed, is sent on its automatic retry.

**Operations**
- A refused cancel refund is logged as "Stripe escrow refund failed" with the escrow and campaign IDs.
- A contest that was cancelled after its deadline job was queued now stays cancelled (it used to be set to `closed`).

---

## Not fixed here

- **Product decisions** in `KnownDefectsTest.php` (GAP-01, 02, 03, 06).
- **Two review points that turned out not to be valid:** the refund ID being overwritten with null (it can't happen) and the escrow check on Pitch payments (the example can't happen).
- **Known, smaller races left as they are:**
  - two republish requests at the same moment could each charge the shortfall;
  - `close()` still uses an unconditional status update.

---

## Files

**Changed**
- `app/Services/PayoutService.php`: retry not held by the minimum; no release of held payouts below the minimum.
- `app/Services/EscrowService.php`: `netDeposited()`, `recordCancelRefund()`, `undoCancelRefund()`.
- `app/Services/CampaignService.php`: two-step cancel under the terms lock (`claimCancellation()`, `refundCancellation()`, `lockTerms()`), republish shortfall (`republishEscrowAmount()`).
- `app/Services/EntryService.php`: approvals check the status under the lock; winner pick locks, re-checks and claims.
- `app/Services/Social/ViewSyncService.php`: lock, then a fresh status read, before paying milestones.
- `app/Services/ContestWinnerWindowService.php`: conditional close; split re-checks the status.
- `app/Jobs/ResolveContestDeadlineJob.php`: only active or closed contests; conditional close; locked, re-checked ranking.
- `app/Http/Requests/Entry/StoreEntryRequest.php`: bid ≤ budget cap.
- `tests/Feature/Onboarding/BrandOnboardingTest.php`, `tests/Feature/Billing/CreatorGrowthQuickWinsTest.php`: `FakeStripe`.

---

## Tests

| Fix | Test file | Test |
|---|---|---|
| Held payout retry | `PayoutFlowTest.php` | sends a released payout on its automatic retry, even once the balance is back below the minimum |
| Refund refused | `CampaignLifecycleTest.php` | keeps the campaign live and its escrow untouched when Stripe refuses the cancel refund; the second try succeeds |
| Double cancel | `CampaignLifecycleTest.php` | refunds a campaign once when a second cancel loaded it before the first one finished |
| Republish shortfall | `CampaignLifecycleTest.php` | charges only what earlier deposits no longer cover ($1,000 then $600) |
| Stale approval and milestone | `RippleFlowTest.php`, `PitchFlowTest.php` | refuses an approval or a milestone (Ripple), or a bid acceptance (Pitch), that loaded the campaign before it was cancelled |
| Winner pick once | `ContestFlowTest.php` | refuses a second winner pick that loaded the contest before the first pick completed it |
| Prize split and deadline job | `ContestFlowTest.php` | never closes or splits the prize of a contest cancelled after it was loaded; a contest cancelled before its deadline job ran stays cancelled |
| Bid vs budget cap | `PitchFlowTest.php` | keeps a bid inside the budget cap when the campaign sets no maximum bid |

The stale-model tests call the services with models loaded before the competing action. SQLite runs tests on one connection, so two requests can't truly overlap there.

To confirm each test catches its bug, the 10 new tests were also run against the code before these fixes: all 10 failed.

**Results (2026-12-13):** full suite 404 passed (394 before + 10 new). Pint clean on the changed files; `npm run build` succeeds. No frontend files changed.
