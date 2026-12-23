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
- **Net Earnings** — `Total Earned - Referral Bonuses Paid Out`.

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
