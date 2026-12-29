# Ripple Closing Refund

**Status:** 🟡 Built, off by default (`FEATURE_RIPPLE_CLOSING_REFUND=false`)
**Branch:** `feature/ripple-closing-refund` (from `staging`)

## Overview

The landing page and Terms promise that unused Ripple budget is returned, but closing a campaign refunded nothing (GAP-06). Refunding at the moment of closing would take money from creators, because their live posts keep earning milestones after a close. So closing now starts an earning period, and the refund follows it.

## How it works

1. **Close.** `CampaignService::close()` sets `earning_ends_at` (14 days, `ripple_earning_days` in admin Platform Settings). No new creators can join; live posts keep earning. Creators are told the date.
2. **Reminder.** Three days before the end, the brand is told once if entries are still waiting for review.
3. **End.** `RippleClosingService::finish()` checks views one last time (which pays any milestone reached), marks unreviewed entries `not_selected`, completes the campaign and fixes the refund amount: what is left in escrow minus money owed to creators.
4. **Refund.** The amount is sent to the brand's card, then unused product reimbursement money is returned too.

`ProcessRippleClosingsJob` runs hourly and does all of this.

## Rules

- **Deadlines:** Ripple campaigns published while the feature is on close at their deadline (`auto_close_at_deadline`). Campaigns published before keep running past it. Reopening one past its deadline needs a new deadline first.
- **Reopening** during the earning period cancels the countdown. An ended campaign can't be reopened.
- **Failed refund:** the campaign stays completed and the same amount is sent every hour with the same Stripe idempotency key until it is accepted. It is recorded only once.
- **Failed last view check:** the end waits up to 2 days for a reading, then uses the last verified views.
- **Product jobs:** a hired creator whose content is not accepted yet holds up the end.
- **Between the end date and the refund** the campaign is still closed. `CampaignService::rippleClosingStage()` tells the page whether posts still earn, a product job is open, or the final check is running, so it never promises earnings until a past date.
- **Locks:** `end()` locks the terms, the campaign, then the deposits in ID order (as `EscrowService::release()` and cancelling do), so a payout being marked paid can't also be refunded.
- **Switching it off** only affects campaigns closed or published afterwards. A promised refund is still paid.
- **Campaigns closed before the feature** have no `earning_ends_at` and are never touched by the job. The brand can end them with **End & refund**.

## End & refund

Brands can end a campaign themselves and get the unused money back at once (`CampaignService::cancel()`). `cancelBlockedReason()` decides when that is refused; the campaign page hides the button and shows the reason.

| Campaign                              | End & refund                                                                   |
| ------------------------------------- | ------------------------------------------------------------------------------ |
| Pitch, active or closed               | Allowed. Accepted bids stay in escrow.                                         |
| Contest, before its deadline          | Allowed                                                                        |
| Contest, closed or past its deadline  | Refused while entries are in review. The brand picks a winner or rejects them. |
| Ripple, active                        | Allowed                                                                        |
| Ripple, closed with an earning period | Refused. It ends by itself.                                                    |
| Ripple, closed without one            | Allowed                                                                        |

Ending a Ripple campaign this way checks its live posts first, so milestones reached since the last 6-hour sync are paid and not refunded. The check stops starting new posts after 15 seconds; a post it can't read keeps its last verified views.

## Files

- `app/Services/RippleClosingService.php`, `app/Jobs/ProcessRippleClosingsJob.php`, `app/Jobs/FinishRippleCampaignJob.php`, `app/Notifications/RippleClosingUpdate.php`
- `CampaignService` (publish, close, republish, cancel), `EscrowService` (`recordRefund`, idempotency key), `ProductFundingService`
- Migration `2026_12_28_100000_add_ripple_closing_refund` (adds columns only)
- `ripple-closing-notice.tsx`, brand campaign page, creator entry sidebar, admin settings card, Terms section 5
- Tests: `tests/Feature/SystemFlow/RippleClosingTest.php`, `EndAndRefundTest.php`, `KnownDefectsTest.php` (GAP-03, GAP-06)

## Going live

1. Run the migration.
2. Give existing users the 14 days' notice Terms section 14 promises for material changes, if there are any.
3. Set `FEATURE_RIPPLE_CLOSING_REFUND=true`. The scheduler and a queue worker must be running.
4. Tell brands with Ripple campaigns closed before this to use **End & refund**; the job does not pick those up.
