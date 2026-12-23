# Staging: skip the emailed code on admin payouts

**Status:** 🟢 Complete
**Branch:** `feature/staging-payout-code-bypass`

## Overview

Admins must enter a 6-digit emailed code before sending or retrying a creator
payout by hand. On staging that slows down testing of the Stripe sandbox money
flow, so the code can now be turned off with an env flag.

## How it works

| Setting | Result |
|---|---|
| `PAYOUT_REQUIRE_SEND_CODE=true` (default) | Code required, as before |
| `PAYOUT_REQUIRE_SEND_CODE=false` and `APP_ENV` is not `production` | No code: the dialog just confirms, and the payout is sent or retried |
| `APP_ENV=production` | Code **always** required, whatever the flag says |

Every payout confirmed without a code is logged as a warning, with the payout
and admin IDs.

## Implementation

- `config/payouts.php`: `require_send_code` reads `PAYOUT_REQUIRE_SEND_CODE`.
- `PayoutSendCodeService::required()`: true in production or when the flag is on.
- `AdminPayoutController`: `send` and `retry` skip code validation and
  verification when the code is not required; `index` passes `code_required`
  to the page.
- `use-send-payout.ts` / `send-payout-dialog.tsx`: when `codeRequired` is false,
  no code is emailed, the code input is hidden, and the submit button is enabled.
- Tests in `tests/Feature/SystemFlow/PayoutFlowTest.php`: retry without a code
  when it's off, rejected without a code when it's on, and production always
  requires it.

## Staging setup

```env
PAYOUT_REQUIRE_SEND_CODE=false
```

Then run `php artisan config:clear`. Staging's `APP_ENV` must not be `production`.
