# Admin — Send a payout manually

**Status:** 🟡 Implemented — awaiting staging verification
**Branch:** `feature/admin-send-payout`, then `feature/payout-send-code` (emailed code), then `fix/payout-security-gaps`
**Related roadmap items:** 6.7 Payout retry logic, 6.10 Minimum payout threshold

## Overview

Payouts are sent automatically. Admins can now also send a **pending** payout
themselves from `/admin/payouts` with **Send now**, for example when it is held
below the minimum payout or its queued job never ran.

## How it works

- The button shows on pending payouts whose creator has an active payout account,
  and asks for confirmation with the amount and creator name.
- `POST /admin/payouts/{payout}/send` (`AdminPayoutController::send`, admin only)
  calls `PayoutService::executeTransfer()` with `ignoreMinimum: true`. It runs in
  the request, so the admin sees the result from Stripe.
- The existing atomic claim (`pending → processing`) stops a payout being sent
  twice, by two admins or by the queue at the same time.
- If Stripe refuses, the reason is shown and the usual retry rules apply: one
  automatic retry after 15 minutes, then `failed` (use **Retry**).
- Each manual send is logged with the admin's ID.

### Emailed code

`PayoutSendCodeService` + `payout_send_codes` table (additive migration).

- Clicking **Send now** emails the admin a 6-digit code
  (`POST /admin/payouts/{payout}/send-code`). The payout is only sent once they
  enter it.
- A code works once, for 10 minutes, for the admin who asked and that payout only.
- Codes are stored hashed. A new code cancels the admin's earlier ones.
- 5 wrong guesses kill a code; 5 codes per 10 minutes per admin.
- The email is sent in the request, not queued, and names the amount and creator.
- A code is used up even if Stripe then refuses the payout; trying again needs a new one.
- **Retry** on a failed payout asks for a code in the same way. Automatic payouts don't.
- **Admin email changes need the current password** (`ProfileUpdateRequest`), so a
  hijacked admin session can't redirect the codes. Other users aren't asked, because
  Google, TikTok and phone signups have a random password they never saw. An admin
  who signed up that way sets one with "Forgot password" first.

It only sends payouts that already exist. It can't create a payment for an
arbitrary amount.

## Tests

`tests/Feature/Payout/CreatorPayoutAccountTest.php` → "admin sends a
pending payout" and "admin retries a failed payout"; `tests/Feature/Settings/ProfileUpdateTest.php`
for the email change.
