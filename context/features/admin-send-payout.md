# Admin — Send a payout manually

**Status:** 🟡 Implemented — awaiting staging verification
**Branch:** `feature/admin-send-payout`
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

It only sends payouts that already exist. It can't create a payment for an
arbitrary amount.

## Tests

`tests/Feature/Payout/CreatorPayoutAccountTest.php` → "admin sends a pending payout".
