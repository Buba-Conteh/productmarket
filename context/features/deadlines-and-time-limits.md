# Deadlines & Time Limits

**Status:** 🟡 Implemented, awaiting browser and staging checks
**Branch:** `feature/product-shipping-samples` (built on top of product shipping slice 1)
**Flag:** `FEATURE_DEADLINE_ENFORCEMENT` (`config('features.deadline_enforcement')`, default off)

## Overview

Before this change, nothing on the platform enforced how long anyone took. Brands could leave product requests and entries unreviewed forever. Creators had a content deadline but nothing happened when they missed it. Contest brands could leave a contest without a winner for as long as they liked.

Every timer is now a **platform rule**:

- Admins set the timers in **Admin → Platform Settings → Deadlines & Time Limits**. Brands cannot change them.
- The defaults follow JoinBrands' published numbers.
- One exception is the brand's review of a product request: JoinBrands publishes no number for it, so we chose 5 days.

| Setting | Default | What happens when it runs out |
|---|---|---|
| `product_request_review_days` | 5 | The unreviewed product request **expires** (`status = expired`) |
| `product_ship_business_days` | 3 (business days) | The job is flagged **late (shipping)** |
| `product_transit_days` | 8 | The job is flagged **late (delivery)** |
| `content_delivery_days` | 10 | The job is flagged **late (content)** (it is also the snapshotted `content_days_after_receipt`) |
| `content_review_days` | 10 | Submitted content is **approved automatically**: product content, plus Ripple and Pitch entries |
| `max_campaign_days` | 90 | A deadline later than publish + 90 days is rejected |
| `winner_selection_days` | 7 | The brand account **locks** and admins are alerted |
| `winner_fallback_days` | 14 | The prize is **split** between the entries the brand did not reject, and the lock lifts |

## Behaviour

### Product jobs

- **Shipping clock.** Starts when the creator first confirms an address: `ship_due_at = now + N weekdays`. A reship after a problem resets it.
- **Transit clock.** Starts on the first shipment: `delivery_due_at = now + N days`.
- **Content clock.** Starts at receipt, as before. The length now comes from the admin setting, not the brand. The brand's "days to post" field has been removed.
- **Late.** A missed clock sets `late_at` and `late_reason` (shipping, delivery or content), unless a problem is open. Shipping, receipt or acceptance clears it for the matching stage.
- **When a job is late:**
  - Either side may **cancel**, giving a reason (`POST /products/{f}/cancel` or `/campaigns/{c}/products/{f}/cancel`).
  - The brand may **extend** by 1–30 days (`.../extend`). This moves the overdue due date to now + days and clears the late flag.
- **Withdrawing.** A creator may withdraw a request that hasn't been reviewed yet. Accepted content is final.
- **Automatic acceptance.** Logged as `content_auto_accepted`, with `content_approved_by_user_id = null`. Both sides are notified.

### Entries

- Ripple and Pitch entries left in `pending_review` past the review window are approved through the normal `approveRipple` / `approvePitch` paths. That pays the Ripple initial fee; Pitch is approved at the proposed bid.
- After a campaign's deadline, **new** entries are refused. These can still be submitted:
  - existing entries (for example, a resubmission after an edit request);
  - entries from creators hired for a product.

### Contest winner window (`ContestWinnerWindowService`)

1. **When the window starts.** The first hourly run after the deadline that finds the contest undecided with pending entries sets `winner_window_started_at`. That run also closes the campaign.
   - The window starts when the platform first sees the ended contest, not at the deadline itself. Contests that ended before the flag was switched on therefore still get the full window.
2. **Reminders.** Sent on days 0, ⌊N/2⌋ and N−1 (0, 3 and 6 by default). The `winner_reminders_sent` counter prevents duplicates.
3. **Lock (day N).** The run sets `account_locked_at` and notifies the brand and every admin. The `brand.winner_selected` middleware then redirects these routes to the contest's entries page:
   - campaign create, store, publish and republish;
   - creator invites.

   Reviewing entries, paying creators, messaging and product shipping are never blocked.
4. **Banner.** A banner appears on every app page from the start of the window: amber at first, red once the account is locked. It comes from the shared Inertia prop `pendingWinnerSelection`.
5. **Prize split (day M).** The pool is prize + runner-up prize.
   - It is split equally with bcmath; any leftover cent goes to the earliest entry.
   - Each pending entry gets a `contest_prize` payout and becomes `won`.
   - Rejected entries get nothing.
   - The campaign is set to `completed` and `prize_split_at` is set.
   - Creators receive `ContestPrizeShared`; the brand receives the "split" notice.
6. **Unlock.** Picking a winner at any point (`selectContestWinner`) ends the window and lifts the lock.

### Campaign rules (flag on)

- New contests must have a deadline.
- Every campaign deadline must be no later than (published_at ?? created_at ?? now) + `max_campaign_days`.

### Scheduler

- `EnforceDeadlinesJob` runs hourly at :15, and is only scheduled while the flag is on. Each item runs in its own try/catch, with logging.
- **Bug fix:** the contest-deadline dispatcher was only scheduled when social sync was enabled. It now also runs when deadline enforcement is on, and `ResolveContestDeadlineJob` skips view syncing when sync is off.

## Files

**New**
- `database/migrations/2026_12_11_120000_add_deadline_rules.php` (additive only)
- `app/Jobs/EnforceDeadlinesJob.php`
- `app/Services/ContestWinnerWindowService.php`
- `app/Http/Middleware/EnsureContestWinnerSelected.php`, with the alias `brand.winner_selected`
- `app/Http/Requests/Campaign/Concerns/ValidatesCampaignDeadline.php`
- `app/Http/Requests/Product/CancelProductRequest.php` and `ExtendDeadlineRequest.php`
- `app/Notifications/WinnerSelectionReminder.php` (account-critical, so it ignores preferences) and `ContestPrizeShared.php`
- `resources/js/components/admin/deadline-settings-card.tsx`
- `resources/js/components/campaigns/winner-selection-banner.tsx`
- `resources/js/components/products/late-job-panel.tsx` and `ended-job-notice.tsx`
- `tests/Feature/Deadline/DeadlineEnforcementTest.php` (15 tests)

**Changed**
- **Models:**
  - `PlatformSetting`: `DEADLINE_FIELDS`, `DEADLINE_DEFAULTS` and `days()`.
  - `ProductFulfillment`: `expired` status, late constants and new fields.
  - `CampaignContestDetail`: window fields and `isUndecided()`.
  - `CampaignProductPolicy`: `content_delivery_days` appended from settings.
- `ProductFulfillmentService`: due dates, `markLate`, `expireRequest`, `cancel`, `extendDeadline`, and automatic `acceptContent`.
- `EntryService`: the deadline cutoff for new entries.
- `AdminSettingsController` (the new fields use `sometimes`, so older payloads still validate) and `admin/settings.tsx`.
- `HandleInertiaRequests`: the `pendingWinnerSelection` prop.
- Routes: `campaign.php`, `profiles.php`, `product.php` and `console.php`.
- Product UI:
  - stage labels for late and expired jobs;
  - ship-by dates;
  - cancel, extend and withdraw actions;
  - the brand's "days to post" field removed.

## Rollout

1. Run the migration. It is additive, and the defaults keep existing rows valid.
2. Optionally adjust the timers in admin settings.
3. Set `FEATURE_DEADLINE_ENFORCEMENT=true` on staging and check:
   - the banner and lock, using a contest with a past deadline;
   - the product late and extend flow.
4. Turn the flag on in production. Contests that have already ended get a fresh window from that moment.

## Not covered (follow-ups)

- Resolving disputes over late or cancelled jobs (admin tooling).
- Agency members acting for a locked brand: the lock is checked against the user's own brand profile.
- A pre-existing typo in `EntryWon` (`contestDetail` relation), left untouched.
