# Creator Growth Quick Wins

**Status:** 🟡 Implemented — awaiting staging verification
**Branch:** `feature/creator-growth-quick-wins`
**Source:** Step 1 + Step 2 of `context/ugc-creator-growth-recommendations.md`

## Overview

Removes the friction that drives small UGC creators away and makes the platform's
trust advantages (escrow, transparent fees) visible on the creator side. Also
stabilises CI so `composer ci:check` passes end-to-end.

## What changed

### 1. CI stabilised
- 13 failing Pest tests fixed — all were stale, not app bugs:
  - 12 tests acted as a user with no role; `EnsureOnboardingComplete` now sends
    those users to `/auth/select-role`. Added an `onboardedUser()` helper in
    `tests/Pest.php` (verified brand + onboarded `BrandProfile`) and used it in
    the Settings tests. `DashboardTest` now asserts the role-select redirect and
    adds a separate "onboarded user sees dashboard" test.
  - 1 password reset test used `password`, which fails the strong password rules.
- Pre-existing lint (21 ESLint errors in `analytics/admin.tsx` +
  `entries/creator/submit.tsx`), Prettier (`app.css`, `submit.tsx`) and Pint
  (`CheckEntries`, `ResetFalselyPostedEntries`) issues fixed — formatting only.

### 2. Free creator entry cap removed
- `config/billing.php` → `creator_plans.free.entry_limit = null` (unlimited).
- `EnsureCreatorEntryLimit` is kept (backward compatible) — it is now a no-op
  unless someone sets a cap in config again.
- Free plan features: browse, unlimited entries, media kit, public profile.
- Pro features: everything in Free + priority discovery, verified badge,
  advanced earnings dashboard.
- Updated copy on: billing page, onboarding payout step, welcome pricing, terms.

### 3. `CREATOR_SUBSCRIPTIONS_ENABLED` env switch
- `config('billing.creator_subscriptions_enabled')`, default `true`.
- When `false`:
  - `BillingService::creatorHasProAccess()` is true for every creator, and
    `creatorMonthlyEntryLimit()` returns the Pro limit (unlimited).
  - `POST /billing/creator/checkout` redirects back with a "Pro is free" message
    (no Stripe call).
  - Shared `auth.billing` prop reports `plan: 'pro'` for creators.
  - Billing page shows "Creator Pro — free for every creator right now" and
    hides the upgrade card; onboarding hides plan comparison; welcome page shows
    a single free Creator plan.
  - Existing paid Stripe subscriptions are **not** cancelled automatically.

### 4. Escrow badge + net pay for creators
- `CampaignService::discoveryCampaigns()` now eager-loads contest/ripple/pitch
  details (fixes the blank prize/budget line on discovery cards) and
  `escrowTransaction:id,campaign_id,status` (status only).
- `CreatorCampaignController::show()` limits the escrow payload to
  `id, campaign_id, status` — Stripe payment intent / refund IDs and totals are
  no longer sent to creators.
- New frontend pieces:
  - `lib/creator-pay.ts` — `isEscrowFunded`, `netAmount`, `takeHomeHeadline`
    (mirrors `PayoutService::calculateAmounts()` using the campaign's
    snapshotted `platform_fee_pct`).
  - `components/campaigns/escrow-funded-badge.tsx`
  - `components/campaigns/creator-take-home-card.tsx` — sidebar card on the
    creator campaign page with net amounts per payout type.
- Discovery card shows the escrow badge and a "You keep $X…" line.

## Tests
`tests/Feature/Billing/CreatorGrowthQuickWinsTest.php` — unlimited free entries,
switch on/off behaviour, checkout blocked when off, billing page props, escrow
status exposed without Stripe IDs (feed + detail page).

## Known gaps / follow-ups
- Pro perks "priority discovery", "verified badge", "advanced earnings
  dashboard" are listed but not actually gated or implemented in code.
- (Fixed) Admins are now sent to `/admin` from `/dashboard` and from the role
  picker; shared pages like settings stay reachable.
