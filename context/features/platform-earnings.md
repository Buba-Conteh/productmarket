# Admin — Platform Earnings

**Status:** 🟡 Implemented — awaiting staging verification
**Branch:** `feature/platform-earnings`

## Overview

Gives admins a dedicated financial reconciliation view at `/admin/earnings` separate from growth analytics (`/admin/analytics`). It combines local payout commission & referral-cost records with live Stripe data (paid subscription invoices and platform Stripe balance).

## What It Includes

### 1. Summary Cards
- **Total Earned** — Paid payout commissions plus actual subscription revenue collected from paid Stripe invoices.
- **Commission** — Paid platform fees from `payouts` (`status = 'paid'`), alongside **still owed** fees from unpaid payouts (`pending`, `processing`, `failed`).
- **Subscription Revenue** — Actual cash collected (`amount_paid` minus post-payment credit notes) from paid Stripe subscription invoices (USD).
- **Referral Bonuses Paid Out** — Total `referral_bonus` payouts with `status = 'paid'` (platform-funded cost), plus pending referral cost if any.
- **Net Earnings** — `Total Earned - Referral Bonuses Paid Out - Stripe Fees` (see the follow-up section below; shown before Stripe fees when they can't be loaded).

### 2. Live Stripe Platform Balance
- Displays live **Available** and **Pending** balances from Stripe (`$stripe->balance->retrieve()`), grouped by currency (USD primary, plus any additional non-zero currencies).
- Cached for 5 minutes to avoid slow page loads and Stripe rate-limit pressure, with a **Refresh Stripe** button (`POST /admin/earnings/refresh`) to bust cache on demand.
- Degrades gracefully when `STRIPE_SECRET` is not configured or Stripe returns an error, showing a non-sensitive warning banner without breaking local DB figures.

### 3. Earnings by Month Chart
- 12-month stacked bar chart comparing monthly **Commission** (paid payout fees) and **Subscriptions** (collected Stripe subscription invoices), with continuous month labels.
- Database-driver agnostic (works on PostgreSQL, SQLite, and MySQL).

### 4. Payout Fee Ledger
- Paginated (25/page) table of all payouts carrying a platform fee (`platform_fee > 0`), showing:
  - Campaign (title + campaign type)
  - Creator (name + email)
  - Gross amount
  - Platform fee & status (`paid`, `pending`, `processing`, `failed`)
  - Date (`paid_at` when paid, `created_at` otherwise)
- Filterable by status (`all`, `paid`, `owed`), date range (`all`, `30d`, `90d`, `ytd`), and search query (campaign title or creator name/email).

### 5. Existing `/admin/analytics` Fixes
- Added **Platform Earnings** and **Analytics** links to `AdminSidebar`.
- Wrapped `/admin/analytics` in `AdminLayout` (`resources/js/pages/analytics/admin.tsx` + `resources/js/app.tsx`).
- Replaced PostgreSQL-only `DATE_TRUNC` calls with driver-aware month grouping so it runs cleanly on SQLite and PostgreSQL.
- Excluded `product_reimbursement` from monthly GMV (matching total GMV).
- Added **Commission Still Owed** to the summary KPIs.

## Key Files

- `app/Services/StripePlatformAccountService.php` — Encapsulates Stripe balance and paid subscription invoice retrieval with caching and graceful error handling.
- `app/Services/PlatformEarningsService.php` — Aggregates summary totals, monthly series, and the filtered payout fee ledger.
- `app/Http/Controllers/Admin/AdminEarningsController.php` — Thin admin controller (`index`, `refresh`).
- `app/Http/Controllers/Analytics/AdminAnalyticsController.php` — SQLite-safe queries, `commission_owed`, reimbursement exclusion in monthly GMV.
- `resources/js/pages/admin/earnings/index.tsx` & `resources/js/components/admin/earnings/*` — Modular React UI components.
- `resources/js/pages/analytics/admin.tsx` — Wrapped in `AdminLayout`, displays commission still owed.
- `resources/js/components/admin-sidebar.tsx` — Adds **Platform Earnings** and **Analytics** links.
- `tests/Feature/Admin/AdminEarningsTest.php` & `tests/Feature/Admin/AdminAnalyticsTest.php` — Pest test coverage.

## Follow-up: net after Stripe fees, and whose money the balance is

Branch: `fix/platform-earnings-net-and-balance`

### Net earnings now subtract Stripe fees
- `StripePlatformAccountService::stripeFees()` reads the platform's Stripe balance
  transactions (cached 5 min, up to 5,000) and adds up the Stripe fees paid:
  the `fee` on every transaction (escrow deposits, product funding, subscriptions)
  plus the amount of Stripe's own fee entries (`stripe_fee`, `stripe_fx_fee`,
  `tax_fee`: Connect account and payout fees, billing fees). USD only.
- Net earnings = paid commission + collected subscriptions − referral bonuses paid
  − Stripe fees. If Stripe fees can't be loaded, net is shown before Stripe fees
  and the card says so (`summary.stripe_fees_available = false`).

### Stripe balance split into held money and the platform's share
- `PlatformEarningsService::withHeldFunds()` adds to `stripe_balance`:
  - `escrow_held`: campaign escrow not yet paid out or refunded. Escrow is only
    released when a payout is paid, so owed creator payouts are included.
  - `product_funding_held`: product funding not yet paid out or refunded.
  - `platform_share`: USD available + pending − held money. An estimate; negative
    means escrow isn't fully covered by money in Stripe.
- Stub-mode deposits (`pending_…` IDs, `is_stub` product funding) hold no real
  money and are left out.
- UI: the balance card no longer says "Ready to Pay Out", and a new
  `held-funds-breakdown.tsx` shows the split.

### Tests
- `AdminEarningsTest` covers Stripe fees (charge fee, Connect fee, EUR ignored),
  net after fees, escrow held (stub deposit ignored), the platform share, and net
  before fees when Stripe is down.
- `FakeStripe` now matches stubbed paths at a path boundary, so `/v1/balance`
  no longer answers `/v1/balance_transactions`.

## Follow-up 2: review fixes

Branch: `fix/earnings-held-funds-review`

- `escrow_held` counts every deposit whatever its status, like
  `EscrowService::unspentAmount()`. A cancelled campaign's deposit is marked
  `refunded` but still holds what it owes creators (unpaid payouts, accepted
  Pitch bids); filtering on status dropped that money and inflated the
  platform's share. Each row counts only its own positive remainder, so an
  over-released deposit can't offset another. Product funding is counted the same way.
- `platform_share` also subtracts `referral_bonuses_owed` (platform-funded
  referral bonuses owed but not yet sent), shown in the breakdown when above zero.

### Known limit (not fixed here)
Stripe fees and subscription revenue are read from Stripe during the page
request on a cache miss (up to 50 balance-transaction pages and 20 invoice
pages). That gets slow as volume grows, and fees past 5,000 transactions are
dropped. Before volume grows, sync these into a local table with a scheduled job.
