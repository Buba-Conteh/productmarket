# Referrals on/off switch

**Status:** 🟢 Complete
**Branch:** `feature/referrals-toggle`

## Overview

The referral programme (10.1 creators, 10.2 brands) can be switched off per
environment with `FEATURE_REFERRALS`. It defaults to `true`, so nothing changes
until an environment sets it to `false`.

## What `FEATURE_REFERRALS=false` does

| Area | Behaviour |
|---|---|
| Sidebar | The "Growth → Referrals" section is hidden for brands and creators |
| `/referrals` page | Returns 404 |
| `?ref=` links | Ignored: the code isn't saved to the session |
| New signups | Not linked to a referrer (email, Google/LinkedIn, phone) |
| Bonuses and credits | None given. A referral made earlier stays `pending` |
| Past data | Kept. Past referral bonuses still show in earnings and admin pages |

**Note:** a referred user who hits their trigger (first entry for creators,
first published campaign for brands) while referrals are off is not rewarded
later when they're switched back on. The trigger only fires once.

## Implementation

- `config/features.php`: `referrals` reads `FEATURE_REFERRALS` (default `true`).
- `ReferralService::enabled()`: the single check. `attachReferral()` and
  `qualify()` return early when it's off.
- `CaptureReferralCode` middleware skips saving `?ref=` when off.
- `ReferralController::index()` aborts with 404 when off.
- `HandleInertiaRequests` shares `features.referrals` with every page.
- `app-sidebar.tsx` drops the "Growth" section when `features.referrals` is false.
- Tests in `tests/Feature/Growth/ReferralTest.php`: page 404 and shared flag,
  `?ref=` ignored and no referral linked, no bonus paid and referral left pending.

## Setup

```env
FEATURE_REFERRALS=false
```

Then run `php artisan config:clear`.
