# Full System Flow Test Report — Campaign Creation → Bidding → Awarding → Posting → Payout

**Date:** 2026-12-12
**Updated:** 2026-12-13: all 20 defects (BUG-01 to BUG-20) are fixed on `fix/system-flow-defects`. See §10 and `context/features/system-flow-defect-fixes.md`.
**Branch:** `staging` at `cd760b9` (working tree, including the uncommitted local edits present at the time)
**Stack under test:** Laravel 13.33, PHP 8.5.5, Pest 4.4.4, Cashier 16.5.1
**Test files:** `tests/Feature/SystemFlow/` (6 files) + helpers in `tests/Support/`

---

## 1. Summary

| | Result |
|---|---|
| Existing suite before this work | ✅ 280 passed (1,397 assertions) |
| New system-flow suite | ✅ **111 passed** (1,638 assertions) |
| Full suite afterwards | ✅ **391 passed** (3,035 assertions), nothing broken |
| Happy paths (Contest, Pitch, Ripple) | ✅ All three work end to end with the right fees, transfers and escrow figures |
| Defects found | **20** (4 Critical, 5 High, 7 Medium, 4 Low) — see §5 |
| Defects fixed (2026-12-13) | ✅ **All 20** — see §10 |
| Design gaps (need a product decision) | **6**, still open — see §6 |

**Headline:** every normal flow works, but several edge cases pay creators **more than once or more than the escrowed budget**: BUG-01, BUG-03, BUG-04, BUG-05, BUG-07 and BUG-08. These should be fixed before real money moves through Pitch and Ripple campaigns. **Update:** all 20 defects are now fixed (§10).

The defect tests were first written as characterisation tests: they reproduced each bug and asserted what the app did, so CI stayed green. With the fixes, each one was rewritten to assert the expected behaviour and moved into the matching flow test file. `KnownDefectsTest.php` now holds only the open design gaps.

---

## 2. How the tests work

- **The whole stack, through HTTP.** Every step is a real request: routes, middleware, role checks, form requests, controllers, services, models and jobs. The browser is the only thing skipped; the Inertia page props are asserted instead.
- **Database:** in-memory SQLite from `phpunit.xml`, rebuilt for every test. `database/database.sqlite` and the app's data are never touched.
- **Stripe:** `tests/Support/FakeStripe.php` replaces the Stripe SDK's HTTP client and records every call. That covers Cashier charges, PaymentIntents, refunds and Connect transfers. The test secret overrides the `.env` key, so nothing reaches Stripe. Tests assert the exact amounts, destinations and idempotency keys sent.
- **Escrow:** stub mode by default. Selected tests switch to **real mode** (off-session card charge plus refund) against the fake.
- **TikTok and YouTube view counts:** `Http::fake()` returns scripted API replies, including outages. Provider stub mode is turned off so the real request and parsing code runs. `Http::preventStrayRequests()` blocks any other outbound call.
- **Queues:** sync, so payout, retry and view-sync jobs run inline. Notifications are faked and asserted.
- **Builders:** `tests/Support/SystemFlow.php` has one-line steps (`launch`, `apply`, `placeBid`, `acceptBid`, `selectWinner`, `markLive`, …). Each step posts exactly what the UI posts.

### How to run

```bash
./vendor/bin/pest tests/Feature/SystemFlow          # the whole system-flow suite (~50 s)
./vendor/bin/pest --group=known-defects              # only the open design gaps (GAP-01, 02, 03, 06)
./vendor/bin/pest --exclude-group=known-defects      # everything except them
```

(On Windows, run these from PowerShell as `.\vendor\bin\pest …`.)

---

## 3. Flows covered

```
Brand: create draft → publish (escrow held) → [edit content] → close / reopen / cancel (refund)

CONTEST  creator submits privately → brand rejects / requests edits / picks winner
         → prize + runner-up paid (15% fee) → winner marks live
PITCH    creator applies → brand approves application → creator submits content + bid
         → brand accepts bid (optionally at another price) → creator marks live → paid
RIPPLE   creator submits → brand approves (upfront fee paid) → creator marks live
         → view syncs pay a milestone per N views → creator cap / budget cap → unspent budget refunded
PAYOUTS  fee snapshot · held until Connect account · minimum payout · retry → failed → admin retry · idempotency
```

---

## 4. Every test run

✅ = passes. Tests marked † reproduce a defect and pass because they assert the current, wrong behaviour.

> The counts and tables in this section are from the original run (2026-12-12). The tests added with the fixes are listed in §10.

### 4.1 Campaign lifecycle — `CampaignLifecycleTest.php` (36 tests)

| # | Test | What it checks | Result |
|---|---|---|---|
| 1–3 | Creates a draft of each type (contest, ripple, pitch) | Draft status, 15% fee snapshot, platforms, content types, requirements, hashtags and the type-specific terms saved. No escrow yet. | ✅ ×3 |
| 4–17 | Rejects incomplete or inconsistent terms (14 cases) | Contest without a prize or with a prize under $1; negative runner-up; Ripple without a budget, RPM 0, milestone under 1,000 views; Pitch without a product, max bid below min bid, bad product URL; no platform, unknown platform, past deadline, missing brief, unknown type. Each gives a field error and nothing is created. | ✅ ×14 |
| 18 | Brand without a subscription | Redirected to billing with the subscription message; nothing created | ✅ |
| 19 | Plan limit on create | Starter brand with 3 live campaigns is sent to billing with the limit message | ✅ |
| 20–22 | Publish holds the full budget in escrow | Contest $1,250 (prize + runner-up), Ripple $1,000, Pitch $1,000; status `active`, escrow `held`, no Stripe call in stub mode | ✅ ×3 |
| 23 | Refuses to publish when not ready or already live | Pitch with no budget → 422 "Campaign budget must be greater than zero."; no platforms → 422; already live → 403 | ✅ |
| 24 | Real-mode escrow charge and refund | Off-session PaymentIntent for 125000 cents on the default card with campaign metadata; cancel refunds the same PaymentIntent in full and stores the refund ID | ✅ |
| 25 | Card declined (real mode) | 422 "Escrow payment failed…"; campaign stays a draft; no escrow row | ✅ |
| 26 | No Stripe customer / no card (real mode) | 422 "Brand user missing Stripe ID." / "Add a billing payment method…"; no charge attempted | ✅ |
| 27 | Ownership | Another brand gets 403 on show, edit, update, publish, close, cancel and entry review; creators get 403 on brand routes | ✅ |
| 28 | Edit a draft's money terms | New prize is saved and the publish deposit follows it ($1,800) | ✅ |
| 29 | Edit a live campaign | Content changes saved; prize, runner-up and escrow locked | ✅ |
| 30 | Close a live campaign | Entrants get CampaignClosed (drafters don't); campaign hidden from discovery (404); new creators get 403; an existing draft can still be submitted | ✅ |
| 31 | Reopen a closed campaign | Back to active with no second deposit | ✅ |
| 32 | Cancel a live campaign | Escrow `refunded` $1,250; entrants get CampaignCancelled; cannot close or cancel again; hidden from creators | ✅ |
| 33 | Republish a cancelled campaign | Takes a fresh deposit (old row `refunded`, new row `held`); can't republish an active campaign | ✅ |
| 34 | Cancel a draft | Cancelled with no escrow movement | ✅ |
| 35 | Discovery | Creators see only live campaigns (not draft, closed or cancelled); type filter works | ✅ |
| 36 | Escrow privacy | Creator sees escrow status `held` but not the amount or the PaymentIntent ID | ✅ |

### 4.2 Contest — `ContestFlowTest.php` (17 tests)

| # | Test | What it checks | Result |
|---|---|---|---|
| 1 | **End to end** | 3 private entries (brand notified ×3, review queue shows 3) → brand picks Ava → campaign `completed`, others `not_selected` → prize $1,000 → $150 fee / $850 net and runner-up $250 → $37.50 / $212.50, both paid. Transfers 85000 and 21250 cents go to the right Connect accounts with transfer group and idempotency key. Escrow released $1,250; earnings updated; EntryWon, PayoutProcessed and EntryNotSelected sent. Winner marks live (URL stored, brand notified, no extra payout); the wallet shows $850. | ✅ |
| 2 | No runner-up prize | Only the prize is paid | ✅ |
| 3 | Winner after closing | A closed contest can still be awarded | ✅ |
| 4 | Only one winner | Second pick → 403; one prize | ✅ |
| 5 | Reject with reason | Reason required; status `rejected`; creator notified; can't reject twice, crown or go live | ✅ |
| 6 | Edit request → resubmit | Notes required; entry back to draft and out of the queue; resubmission replaces the video (old file deleted); request `addressed`; can still win; no edit request after winning; no resubmit once won (404) | ✅ |
| 7 | Ownership | Other brand → 403; entry from another campaign → 404; another creator → 403 on view and mark live; role checks both ways | ✅ |
| 8 | Going live | Pending / not-selected entries can't go live; winner can, once | ✅ |
| 9 | Posted links | Invalid URL → field error; a link for a platform the entry doesn't use is ignored | ✅ |
| 10 | Wizard validation | Missing video, wrong file type, no platform, unknown platform, missing acknowledgement, unknown content type; unticked requirements → 422. Nothing created, brand not notified. | ✅ |
| 11 | Drafts | Draft is private; wizard reopens on it; submitting reuses its video; then the wizard redirects to the entry | ✅ |
| 12–14 | Entry on a non-live campaign (draft, cancelled, completed) | 403 "This campaign is not accepting entries." | ✅ ×3 |
| 15 | `max_creators` | Full campaign → 403; a rejection frees the slot | ✅ |
| 16 | Deadline | Flag off (default): late entries accepted; flag on: 403 "The deadline for this campaign has passed." | ✅ |
| 17 | Deadline job | Closes the contest without a winner and without paying; safe to run again; brand can still award afterwards | ✅ |

### 4.3 Pitch — `PitchFlowTest.php` (8 tests)

| # | Test | What it checks | Result |
|---|---|---|---|
| 1 | **End to end** | Apply (brand notified; application in brand list) → approve (creator notified) → entry with $300 bid → brand accepts (nothing paid yet) → creator marks live → $300 → $45 fee / $255 net paid; transfer 25500 cents; escrow released $300; creator total $255 | ✅ |
| 2 | Accept at another price | Accepted bid must be ≥ 1 and numeric; $400 bid accepted at $350 → paid $350 gross / $297.50 net | ✅ |
| 3 | Application rules | Rate below min / above max / not a number → error; pitch over 2,000 chars → error; rate optional; duplicate → 409; non-Pitch campaign → 403; closed campaign → 403 | ✅ |
| 4 | Approved application required | No application, pending, or rejected → 403 on entry | ✅ |
| 5 | Bid required | Missing bid or bid 0 → field error | ✅ |
| 6 | Ownership | Other brand can't approve or list applications (403), or approve via its own campaign URL (404) | ✅ |
| 7 | Step guards | Confirm before live → 403; Ripple approval or winner pick on a pitch → 403; accept twice → 403; Ripple entry can't take a bid | ✅ |
| 8 | Reject / edit for a better offer | Rejected pitch can't be accepted; edit request → resubmitted with new bid $250 → accepted → paid $250 | ✅ |

### 4.4 Ripple — `RippleFlowTest.php` (7 tests)

Terms used: $50 upfront fee, $2 RPM, a milestone every 100,000 views ($200), $500 cap per creator, $1,000 budget.

| # | Test | What it checks | Result |
|---|---|---|---|
| 1 | **End to end** | Approval pays $50 → $7.50 / $42.50 (budget spent $50; earning row `initial_fee`). Creator marks live; 3 scheduled syncs: 250k views → 2 × $200; 260k → nothing; 1M → only $50 left under the cap, then it stops. Milestone rows at 100k / 200k / 300k; views and comments stored; sync log ×3; TikTok called with the video ID and the creator's token. Totals: $500 gross / $425 net; escrow released $500; 4 transfers. Cancel refunds the unspent $500. | ✅ |
| 2 | Budget runs out | Two creators; first milestone uses the last $200; second creator gets nothing | ✅ |
| 3 | Last milestone trimmed | $330 budget → $50 fee + $200 + $80 | ✅ |
| 4 | YouTube views | 150k YouTube views → one $200 milestone; YouTube API called with the video ID | ✅ |
| 5 | No connected account | Sync logged as failed with a reason; nothing paid; no API call | ✅ |
| 6 | Not posted / not approved | Approved-but-not-posted and pending entries aren't synced | ✅ |
| 7 | Approval guards | Approve twice → 403; contest entry → 403; rejected entry → 403; one fee | ✅ |

### 4.5 Payouts — `PayoutFlowTest.php` (13 tests)

| # | Test | What it checks | Result |
|---|---|---|---|
| 1 | Fee snapshot | Admin changes the fee 15% → 20% through the settings page; the old campaign still pays at 15% ($850 net), the new one at 20% ($800) | ✅ |
| 2 | Held until a payout account exists | Prize stays `pending` with "Awaiting creator payout account."; wallet shows $850 awaiting; the hourly job leaves it; after Stripe onboarding it's released and paid once | ✅ |
| 3 | Minimum payout | With a $100 minimum, a $42.50 payout is held and a $850 prize is paid at once | ✅ |
| 4 | Failure → retry → failed → admin retry | Two Stripe errors: retried once, then `failed` with the reason, attempts 2, pending balance cleared, admins alerted, creator not told "paid". Idempotency keys `…_1`, `…_2`. Admin retry pays it (`…_3`); earnings and escrow updated; a second retry is refused; non-admins get 403. | ✅ |
| 5 | Never twice | Re-running the job, the transfer and the release on a paid payout makes no second transfer | ✅ |
| 6–13 | Fee arithmetic (8 amounts) | 1000, 250, 300, 200, 50, 333.33, 19.99, 0.01 → fee + net = gross to the cent | ✅ ×8 |

### 4.6 Known defects — `KnownDefectsTest.php` (30 tests, group `known-defects`)

One test per defect in §5 and per tested gap in §6. All 30 pass because they assert today's behaviour (†): BUG-01 to BUG-20 (BUG-05 has 4 cases, BUG-16 has 4 amounts) and GAP-01, 02, 03, 06.

**Since the fixes:** the 26 BUG tests were replaced by expected-behaviour tests in the flow test files (§10). The file now holds the 4 GAP tests.

---

## 5. Defects found

Severity: **Critical**: pays out money that is not owed and is easy to trigger. **High**: wrong money movement in realistic situations. **Medium**: wrong behaviour or lost revenue, no direct overpayment. **Low**: cosmetic or bookkeeping.

Line numbers in "Where" refer to the code as it was at `cd760b9`, before the fixes.

| ID | Severity | Defect | Where | Status |
|---|---|---|---|---|
| BUG-01 | **Critical** | Pitch paid again on every "Confirm post & pay" click | `EntryService.php:225-246`, `:274-282`; `entries/brand/show.tsx:364-377` | ✅ Fixed |
| BUG-02 | High | Pitch money released on the creator's own "Mark as live", no link required | `EntryService.php:274-282`; `CreatorEntryController.php:200-203` | ✅ Fixed |
| BUG-03 | **Critical** | Re-posting the entry form resets an approved/live entry → paid twice | `EntryService.php:41-56`; `CreatorEntryController.php:146-175` | ✅ Fixed |
| BUG-04 | **Critical** | Platform API outage saved as 0 views → next sync re-pays every milestone | `TikTokProvider.php:154-156`; `YouTubeProvider.php:210-212`; `ViewSyncService.php:105-131` | ✅ Fixed |
| BUG-05 | High | Cancel ignores money still owed, and payouts continue after cancel | `CampaignService.php:246-263`; `EntryService.php:135-138, 189-192, 252-258`; `SyncAllLiveEntriesJob.php:20-23` | ✅ Fixed |
| BUG-06 | High (latent) | Second deposit never refunded after cancel → republish → cancel (PostgreSQL) | `Campaign.php:110-113` | ✅ Fixed |
| BUG-07 | High | Ripple upfront fees not checked against the budget | `StoreCampaignRequest.php:71-75`; `EntryService.php:151-167` | ✅ Fixed |
| BUG-08 | **Critical** | Pitch bid not limited to min/max or budget cap → paid beyond escrow | `StoreEntryRequest.php:50`; `BrandEntryController.php:121-123`; `EntryService.php:194-211` | ✅ Fixed |
| BUG-09 | Medium | $0 upfront fee → $0 payout and a Stripe transfer with no amount | `EntryService.php:151-154`; `PayoutService.php:237-250` | ✅ Fixed |
| BUG-10 | High | Milestones counted per platform, not on total views | `ViewSyncService.php:105-130, 146-165` | ✅ Fixed |
| BUG-11 | Medium | Plan limit and subscription not checked on publish/republish | `routes/campaign.php:45-47, 55-57`; `BillingService.php:158-160` | ✅ Fixed |
| BUG-12 | Medium | Unused runner-up prize stuck in escrow forever | `EntryService.php:341-353`; `CampaignService.php:199-203, 239-243` | ✅ Fixed |
| BUG-13 | Medium | "You won" email says "Prize: $0" | `Notifications/EntryWon.php:31` | ✅ Fixed |
| BUG-14 | Medium | Entry platform and content type not limited to the campaign's | `StoreEntryRequest.php:38-40` | ✅ Fixed |
| BUG-15 | Medium | Minimum-payout threshold strands earlier held payouts | `PayoutService.php:211-218`; `ReleaseHeldPayoutsJob.php:31-36` | ✅ Fixed |
| BUG-16 | Low | Fee + net = gross + $0.01 when the fee lands on a half cent | `PayoutService.php:48-59` | ✅ Fixed |
| BUG-17 | Low | Escrow status never leaves `held` | `PayoutService.php:306-311` | ✅ Fixed |
| BUG-18 | Low | "Save draft" on a resubmission marks the edit request addressed | `CreatorEntryController.php:231-245` | ✅ Fixed |
| BUG-19 | Medium | Discovery search uses `ilike` → crashes on SQLite (local + CI) | `CampaignService.php:466-471` | ✅ Fixed |
| BUG-20 | Low | Uploaded video kept when a submission is refused | `CreatorEntryController.php:151-156` | ✅ Fixed |

### BUG-01 — Pitch paid again on every "Confirm post & pay" click (Critical)

- **Reproduce:** accept a pitch bid → creator marks live (the $300 payout fires automatically) → brand clicks **Confirm post & pay**, which every live Pitch entry shows → another $300 is paid. Each further click pays again.
- **Test result:** 3 payouts and 3 transfers; escrow released $900 for a $300 deal.
- **Expected:** one payment per deal. Pick one trigger: either the brand's confirmation (see BUG-02) or automatic payment on posting, not both. Make `confirmPitchLive()` idempotent (skip if a `pitch_payment` already exists for the entry) and hide the button once paid.

### BUG-02 — Pitch money released on the creator's word (High)

- **Reproduce:** after the bid is accepted, the creator posts to `entries/{id}/live` with no `platform_urls`. The entry goes `live` and $255 is transferred. No posted link exists anywhere.
- **Expected (spec 4.8 / 6.6):** "creator posts → brand confirms → payout fires". Require at least one posted URL to mark live, and pay only on the brand's confirmation, with an automatic fallback after N days if that's wanted.

### BUG-03 — Re-posting the entry form resets an approved entry (Critical)

- **Reproduce:** Ripple entry approved (fee paid) → the creator sends the entry form again to `POST discover/{campaign}/entry`. The UI page redirects away, but a direct POST works. `saveDraft()`'s `updateOrCreate` sets the entry back to `draft`, `submit()` makes it `pending_review`, and the brand gets "new entry" again. Approving again pays the fee again.
- **Test result:** 2 upfront fees, budget spent $100, creator earned $85 for one entry. The same works on live and rejected entries, and on Pitch.
- **Expected:** `store()` refuses (or redirects) when the creator already has a non-draft entry, mirroring `create()` (`CreatorEntryController.php:117-120`). `saveDraft()` should never downgrade a non-draft entry.

### BUG-04 — API outage re-pays milestones (Critical)

- **Reproduce:** sync at 250k views pays milestones 1–2 → the TikTok API returns HTTP 500 → the provider returns `0`, which is stored as the view count and logged as a **successful** sync → the next good sync (250k) sees 0 → 250k and pays milestones 1–2 again.
- **Test result:** 4 milestone payouts for 250k views (should be 2); milestone numbers `[1, 2, 1, 2]`. A YouTube error, or an unrecognised video URL (also returns 0), does the same.
- **Expected:** providers throw on API errors (the service already catches and logs failures). Never overwrite a stored count with a lower one. Add a unique index on `entry_ripple_earnings (entry_id, type, milestone_number)` as a backstop.

### BUG-05 — Cancel ignores money still owed; payouts continue after cancel (High)

`cancel()` refunds `total_held − total_released`. Nothing stops approvals, posting or view syncs on a cancelled campaign. Four reproductions:

| Case | What happens | Escrow after |
|---|---|---|
| a. Fee held (creator has no payout account) → cancel → creator connects | Brand refunded $1,000 **and** creator paid $50 | held 1,000 · refunded 1,000 · released 50 |
| b. Bid accepted → cancel → creator marks live | Brand refunded $1,000 **and** creator paid $300 | refunded 1,000 · released 300 |
| c. Ripple live → cancel → next sync | 2 milestones ($400) paid after the refund | refunded 950 · released 450 |
| d. Ripple entry pending → cancel → brand approves | $50 fee paid after the refund | refunded 1,000 · released 50 |

- **Expected:** refund `total_held − total_released − pending/held payouts`, or cancel those payouts explicitly. Block `approveRipple`, `approvePitch`, `markLive` and view-sync payouts unless the campaign is `active`/`closed`. Decide what happens to already-accepted Pitch deals when a brand cancels.

### BUG-06 — Second deposit never refunded after cancel → republish → cancel (High, latent on PostgreSQL)

- `Campaign::escrowTransaction()` is a plain `hasOne` with no order, but a republished campaign has two deposit rows. Which row `cancel()` refunds, and which row each payout's `total_released` goes to, depends on the database's query plan.
- On SQLite the `(campaign_id, status)` index happens to return `held` before `refunded`, so the normal flow works locally (CampaignLifecycleTest #33). With a table scan, which PostgreSQL uses on small tables, the second cancel finds the first, already-refunded row. In the test, dropping the index reproduces this: 2 card charges, 1 refund, and the second deposit stays `held` on a cancelled campaign.
- **Expected:** `hasOne(EscrowTransaction::class)->latestOfMany()` (or `ofMany` on `held_at`). Better still, reuse one escrow row per campaign.

### BUG-07 — Ripple upfront fees not checked against the budget (High)

- **Reproduce:** a $100-budget campaign with a $60 fee approves 2 creators → $120 paid; budget spent $120 against $100 held. A $500 fee on a $100 budget is accepted at creation.
- **Expected:** validate `initial_fee ≤ total_budget` (and `max_payout_per_creator ≥ initial_fee`). `approveRipple()` should refuse, or warn the brand, when the remaining budget can't cover another fee.

### BUG-08 — Pitch bid not limited to range or budget (Critical)

- **Reproduce:** brand range $100–$500, cap $1,000. The application ($300) is checked, but the entry's `proposed_bid` of **$5,000** is not. The brand accepts as-is, the creator posts, and **$5,000 is paid from a $1,000 escrow**. `accepted_bid` has no upper bound either, and the total of accepted bids is never compared with `budget_cap`.
- **Worse with deadline enforcement on:** `EnforceDeadlinesJob::autoApproveEntries()` accepts unreviewed pitches **at the proposed bid**, so this needs no brand click.
- **Expected:** validate `proposed_bid` and `accepted_bid` against `min_bid`/`max_bid`. Reject an acceptance that would exceed the remaining `budget_cap` (accepted plus already-paid pitches).

### BUG-09 — $0 upfront fee creates a $0 payout and a broken transfer (Medium)

- **Reproduce:** a Ripple campaign with `initial_fee = 0` (allowed) → approval creates a $0 payout → `executeTransfer()` builds the request with `array_filter()`, which drops `amount => 0`, so Stripe receives a transfer **with no amount**. Real Stripe rejects it, so the payout fails twice and every admin gets a failure alert, for each approval.
- **Expected:** skip payouts of $0, as `markLive()` already does for Pitch. Don't `array_filter` the top-level transfer params.

### BUG-10 — Milestones per platform instead of total views (High)

- **Reproduce:** an entry posted on TikTok and YouTube. 60k + 60k = 120k total views → **no milestone** (should be 1). Then 150k + 150k = 300k → 2 payouts, both numbered milestone **1** (should be 3 milestones in total).
- **Expected:** compare the entry's summed verified views before and after the sync. The variables are already named `$previousTotalViews` / `$newTotalViews`.

### BUG-11 — Plan limit and subscription not checked on publish (Medium)

- **Reproduce:** a Starter brand (3 active campaigns) creates 4 drafts (drafts don't count) and publishes all 4 → 4 active. A brand whose subscription has ended can still publish existing drafts.
- **Expected:** add `brand.subscribed` and `brand.campaign_limit` to the publish and republish routes, as the middleware's own docblock says ("create or publish").

### BUG-12 — Unused runner-up prize stuck in escrow (Medium)

- **Reproduce:** a contest with $1,000 + $250 runner-up and only one entry → the winner is paid $1,000 → the campaign is `completed`. The $250 is still held, and a completed campaign can be neither cancelled nor republished.
- **Expected:** when the contest completes, refund whatever was not awarded (here $250).

### BUG-13 — "You won" email says "Prize: $0" (Medium)

- `EntryWon::toMail()` reads `$campaign->contestDetail` (singular; the relation is `contestDetails`), so the email always says "Prize: $0 will be transferred to your account."
- **Expected:** use `contestDetails`, ideally showing the net amount the creator will receive.

### BUG-14 — Entries not limited to the campaign's platforms and content types (Medium)

- **Reproduce:** a TikTok/Instagram GRWM campaign accepts an entry targeting **YouTube** as an **unboxing**.
- **Expected:** `platform_ids.*` must be in the campaign's platforms and `content_type_id` in its content types (when it has any).

### BUG-15 — Minimum payout strands earlier held payouts (Medium)

- **Reproduce:** with a $100 minimum, the $42.50 fee is held → a $170 milestone takes the balance to $212.50 → **only the milestone** is sent → the balance is $42.50 again → the hourly `ReleaseHeldPayoutsJob` skips the fee because $42.50 < $100. It stays pending until the creator earns another $57.50 in one go, which may never happen.
- **Expected:** when the balance reaches the minimum, release every held payout for that creator, not just the current one.

### BUG-16 — Fee + net = gross + $0.01 (Low)

- Fee and net are rounded separately. When the 15% fee lands exactly on a half cent, both round up. That happens for every amount whose cents are .10, .30, .50, .70 or .90 (e.g. $0.10, $1.10, $12.30, $99.90, or a $250.50 prize), and the two add up to a cent more than the gross. In a scan of $0.01–$50.00, 250 of the 5,000 amounts were affected. Whole-dollar amounts are fine.
- **Expected:** round the fee, then `net = gross − fee`.

### BUG-17 — Escrow status never leaves `held` (Low)

- Escrow stays `held` with no `fully_released_at` even after every cent is paid out. `partially_released` and `fully_released` are never set anywhere in the app.
- **Expected:** update the status and timestamps in `executeTransfer()` when `total_released` changes.

### BUG-18 — "Save draft" on a resubmission marks the edit request addressed (Low)

- `resubmit()` marks the pending edit request `addressed` before checking `save_draft`. The entry stays a draft the brand can't see, while the request shows as dealt with. The flash message also says "Entry resubmitted for review."
- **Expected:** address the request only on a real resubmission.

### BUG-19 — Discovery search crashes on SQLite (Medium)

- `discoveryCampaigns()` uses `where(..., 'ilike', ...)`, which only PostgreSQL supports. On SQLite, which local dev and CI use (`phpunit.xml`), any search throws a `QueryException`, so the search can't be covered by tests.
- **Expected:** `whereLike(..., caseSensitive: false)` (Laravel 11+), which uses `ilike` on PostgreSQL and `like` elsewhere.

### BUG-20 — Uploaded video kept when a submission is refused (Low)

- `store()` saves the upload before `submit()` runs its checks, so every refused attempt leaves an orphaned file in storage. Refusals include unticked requirements, a closed or full campaign, and a missing approved application.
- **Expected:** validate before storing, or delete the new file when the submission is refused.

---

## 6. Design gaps (need a product decision)

| ID | Gap | Today | Covered by |
|---|---|---|---|
| GAP-01 | Brand can accept a pitch at a lower price without the creator agreeing | $400 bid accepted at $1 → creator paid $0.85 on posting; the creator is only told "approved". Since BUG-08 was fixed the accepted price must sit inside the bid range, so the lowest is now the range minimum (test: $400 → $100, creator paid $85). | KnownDefects GAP-01, Pitch #2 |
| GAP-02 | Runner-up chosen automatically | Earliest remaining entry gets the runner-up prize, not one the brand picks; that creator is also sent "not selected" | KnownDefects GAP-02 |
| GAP-03 | Contest with no winner pick (deadline enforcement off, the default) | Late entries still accepted; the deadline job only closes the contest; a closed contest can't be cancelled → prize held indefinitely. The ranking branch in `ResolveContestDeadlineJob` can never run, because contest entries only go live after winning. With enforcement on, the winner window and prize split handle this. | KnownDefects GAP-03, Contest #16–17 |
| GAP-04 | Pitch `budget_cap` optional at creation, required to publish | Draft saves fine, publish fails with 422 | Lifecycle #23 |
| GAP-05 | Developer message shown to brands | "Brand user missing Stripe ID." when publishing without a Stripe customer | Lifecycle #26 |
| GAP-06 | Ripple campaigns never end on their own | No deadline handling: milestones keep being paid after the deadline and after close; a closed campaign can't be cancelled to recover the unspent budget (must republish, then cancel) | KnownDefects GAP-06 |

---

## 7. Other observations

- **Existing tests make real Stripe calls (not caused by this work).** I ran each existing test file on its own. Two open a real connection to the Stripe API with the `STRIPE_SECRET` from `.env` (a test-mode key): `tests/Feature/Onboarding/BrandOnboardingTest.php` (brand billing step) and `tests/Feature/Billing/CreatorGrowthQuickWinsTest.php` (creator billing page). Both pages call `BillingService::plansWithLivePrices()`, which fetches live prices. Those tests need network access and depend on the Stripe account's state. Faking Stripe there would make them hermetic; `tests/Support/FakeStripe.php` can be reused.
- **Deprecation noise:** on PHP 8.5 stripe-php prints `curl_close() is deprecated` (`CurlClient.php:761`) at the end of the run. It's harmless and goes away with a stripe-php upgrade.
- **Retry timing:** the sync queue runs the 15-minute payout retry immediately, so tests see both attempts at once. In production the retry waits 15 minutes (SQS maximum delay).

---

## 8. Not covered by this run

- The browser UI itself (React pages were checked through Inertia props, not clicked).
- Real Stripe (test mode) and Stripe webhooks (`account.updated`, charge disputes).
- PostgreSQL. Production runs on PostgreSQL and these tests on SQLite; BUG-06 and BUG-19 depend on the database.
- Instagram view sync and TikTok direct posting (`PublishToTikTokJob`).
- Free-product / purchase-reimbursement campaigns (feature flag off; they have their own tests), co-brand campaigns, agencies, referrals, messaging and analytics.
- Concurrency (two people clicking at once) beyond the payout's atomic claim, and load.

---

## 9. Recommended fix order

> **Done (2026-12-13):** all of these are fixed; see §10.

1. **BUG-01 + BUG-02:** decide the single Pitch payment trigger; make it idempotent.
2. **BUG-03:** refuse re-submission of non-draft entries.
3. **BUG-04:** treat API errors as failures, never lower stored counts, add the unique milestone index.
4. **BUG-08 + BUG-07:** validate bids and fees against ranges and the remaining budget (before switching on deadline enforcement).
5. **BUG-05 + BUG-06:** make cancel account for money owed, stop payouts on cancelled campaigns, `latestOfMany()` on escrow.
6. **BUG-10, BUG-12, BUG-15, BUG-09:** correctness of milestone, runner-up and threshold money.
7. **BUG-11, BUG-13, BUG-14, BUG-19,** then the Low items and the product decisions in §6.

Each fix has a ready-made test: flip the matching `KnownDefectsTest` case to assert the expected behaviour described in its docblock.

---

## 10. Fix status (2026-12-13)

All 20 defects are fixed on branch `fix/system-flow-defects`. What changed and why is in `context/features/system-flow-defect-fixes.md`. Each reproduction in `KnownDefectsTest.php` was replaced by a test of the expected behaviour:

| ID | Test that now proves it fixed |
|---|---|
| BUG-01 | `PitchFlowTest`: *pays a pitch exactly once: confirming the post after posting paid it is refused*; *lets the brand pay a live pitch that has no payment yet, once* |
| BUG-02 | `PitchFlowTest`: *needs the link to the live post before a pitch is marked live and paid* |
| BUG-03 | `RippleFlowTest`: *never takes a second submission of an entry that was already submitted* |
| BUG-04 | `RippleFlowTest`: *logs a failed or lower view reading without lowering the count, so milestones are never paid twice* |
| BUG-05 | a: `RippleFlowTest` *keeps a payout still owed to a creator in escrow when the campaign is cancelled* · b: `PitchFlowTest` *keeps an accepted bid in escrow when the campaign is cancelled, so the creator is still paid for posting* and *refuses to pay a deal whose escrow was already refunded in full* · c, d: `RippleFlowTest` *stops approving entries and paying milestones once the campaign is cancelled* |
| BUG-06 | `CampaignLifecycleTest`: *refunds the latest deposit on cancel → republish → cancel, whatever order the database returns them in* |
| BUG-07 | `RippleFlowTest`: *keeps upfront fees inside the campaign budget* |
| BUG-08 | `PitchFlowTest`: *keeps bids inside the brand's bid range and accepted bids inside the budget cap* |
| BUG-09 | `RippleFlowTest`: *approves an entry with a $0 upfront fee without creating a payout* · `PayoutFlowTest`: *settles a $0 payout without a Stripe transfer, and always sends Stripe the amount* |
| BUG-10 | `RippleFlowTest`: *counts milestones on the entry's total verified views across its platforms*; *pays only the milestones still due on an entry synced before views were totalled* |
| BUG-11 | `CampaignLifecycleTest`: *enforces the plan's active campaign limit and an active subscription when publishing* |
| BUG-12 | `ContestFlowTest`: *refunds an unused runner-up prize to the brand when the contest completes* |
| BUG-13 | `ContestFlowTest`: *tells the winner by email what they won, before and after the platform fee* |
| BUG-14 | `ContestFlowTest`: *takes entries only on the platforms and content types the campaign asks for* |
| BUG-15 | `PayoutFlowTest`: *sends every held payout once the creator's balance reaches the minimum payout* |
| BUG-16 | `PayoutFlowTest`: *splits gross into platform fee and creator net to the cent* (amounts 0.10, 1.10, 12.30 and 99.90 added) |
| BUG-17 | `PayoutFlowTest`: *moves escrow on to partially and then fully released as payouts go out* |
| BUG-18 | `ContestFlowTest`: *keeps the brand's edit request open while the creator only saves a draft* |
| BUG-19 | `CampaignLifecycleTest`: *lets creators search live campaigns by title or brief, in any letter case* |
| BUG-20 | `ContestFlowTest`: *stores no upload when a submission is refused* |

**Results:** system flow suite 114 passed; full suite 394 passed (including the 4 GAP tests). The GAP-01 test now accepts the $400 bid at $100, the range minimum, because an accepted price must sit inside the bid range.
