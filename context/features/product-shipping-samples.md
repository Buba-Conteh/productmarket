# Product Shipping — Slice 1: Brand-Shipped Samples

**Status:** 🟡 Implemented — awaiting browser and staging verification
**Branch:** `feature/product-shipping-samples` (from `staging` at `79b0a9a`)
**Updated:** 2026-12-11
**Parent spec:** `context/features/product-shipping-and-reimbursement.md` (slices 2–3 still planned)

## Overview

Brands can offer a free physical product on a Contest, Ripple or Pitch campaign. Creators request it, the brand approves and ships it, and the creator makes content once it arrives. The brand then accepts the content, which completes the product job.

**No money moves in this slice.** Payout timing, escrow and the brand-video-ownership rights transfer are untouched. Purchase reimbursement and payment-trigger changes are slices 2 and 3.

## Flow

```
Brand turns on "Send creators a free product" (draft campaigns only)
  → Creator sees "Free product" badge/filter → requests it, ticking the terms
      (Pitch: application must be approved first)
  → Brand approves (blocked once max_units are allocated) or declines
  → Creator enters a private delivery address (country must be eligible)
  → Brand ships, enters carrier + tracking (can correct tracking later)
  → Creator confirms receipt → content_due_at = received_at + N days (set once)
  → Creator submits an entry (gated until the product is received)
  → Brand clicks "Accept content" → product job complete
Problems (delayed / lost / damaged / wrong item) are reported by the creator and
resolved by the brand with a written note: re-ship (resets shipping + deadline)
or extend the deadline by N days.
```

## Feature Flag

`config('features.product_fulfillment')` ← `FEATURE_PRODUCT_FULFILLMENT` (default `false`).

- Off: the option is hidden on campaign create/edit and `product_policy` input is ignored by validation.
- Campaigns that already have a policy keep working when the flag is turned off (shown read-only on edit), so no creator is stranded mid-shipment.

## Data Model (additive migration `2026_12_11_100000_create_product_fulfillment_tables`)

| Table | Purpose |
|---|---|
| `campaign_product_policies` | One optional offer per campaign: method (`brand_ships`), product name/description/URL/value, variant notes, eligible countries (null = anywhere), `max_units`, `content_days_after_receipt`. |
| `product_fulfillments` | One arrangement per creator per campaign (unique). Independent `status` (requested/approved/rejected/cancelled) and `shipment_status` (awaiting_address/ready_to_ship/shipped/received). Snapshotted `terms` + `terms_accepted_at`, approval, tracking, `received_at`, `content_due_at`, open problem fields, content acceptance (`content_approved_at`, approver, accepted submission timestamp), nullable unique `entry_id`. |
| `product_shipping_addresses` | Encrypted (`encrypted` cast) recipient, phone, address lines, city, region, postal code; plain ISO country. One per arrangement. |
| `product_fulfillment_events` | Append-only audit log (actor, event, meta). Never contains the address. |

## Key Rules Implemented

- **Terms snapshot:** accepted terms are stored on the arrangement; later policy edits cannot change them. The policy itself can only change while the campaign is a draft.
- **Unit cap:** approval locks the policy row (`lockForUpdate`) and counts approved arrangements, so two approvals cannot hand out the last unit.
- **Deadline:** set once at receipt; repeat confirmations are no-ops. Only a recorded brand resolution can extend or reset it. Overdue deadlines are shown, not enforced.
- **Entry gating:** `EntryService::validateCanSubmit()` calls `ProductFulfillmentService::assertCanSubmit()` — campaigns with a policy require an approved, received arrangement. A hired creator may still submit after the campaign closes and is exempt from `max_creators`. Campaigns without a policy are unchanged (tested).
- **Content acceptance:** separate from entry status and from payouts — no payout row is created (tested). Refused before a submission exists and refused twice.
- **Privacy:** addresses are encrypted at rest, only on the detail pages for the owning creator and the campaign's brand, never in list views (tested), notifications or the event log.
- **Authorization:** creators can only act on their own arrangements; brands only on arrangements of campaigns they own (tested).

## Backend

| File | Role |
|---|---|
| `app/Services/ProductFulfillmentService.php` | All workflow logic: policy sync, request, approve/reject, address, ship, receipt, problems, accept content, entry gating/linking, event log, notifications |
| `app/Models/{CampaignProductPolicy,ProductFulfillment,ProductShippingAddress,ProductFulfillmentEvent}.php` | Models |
| `app/Http/Controllers/Product/{Creator,Brand}ProductFulfillmentController.php` | Thin controllers |
| `app/Http/Requests/Product/*` | Form requests (address country checked against the policy) |
| `app/Http/Requests/Campaign/Concerns/ValidatesProductPolicy.php` | Shared campaign create/update rules (flag-gated) |
| `app/Http/Resources/ProductFulfillmentResource.php` | Serialization; address/events opt-in via `withPrivateDetails()` |
| `app/Notifications/ProductFulfillmentUpdated.php` | One notification, per-event message; preference type `product_fulfillment` |
| `routes/product.php` | `/discover/{campaign}/product`, `/products/{fulfillment}/…`, `/campaigns/{campaign}/products/…` |
| `config/features.php` | Feature flag |

Touched: `CampaignService` (policy sync, discovery `free_product` filter, eager loads), `EntryService` (gating + entry link), `CreatorCampaignController` (fulfillment summary prop), `BrandCampaignController` (flag prop), `NotificationPreferenceController` (new type).

## Frontend

- Brand: `ProductFulfillmentSettings` (+ `CountryMultiSelect`) on campaign create/edit via `useProductPolicyForm`; "Product shipments" button on the campaign page; `pages/products/brand/index.tsx` (stats + table) and `show.tsx` (`BrandFulfillmentActions`).
- Creator: `FreeProductBadge` on campaign cards, "Free product" filter toggle on discovery, `ProductOfferCard` on the campaign page (terms + request), entry CTA hidden until the product is received, `pages/products/creator/show.tsx` (`CreatorFulfillmentActions`).
- Shared: `FulfillmentProgress`, `FulfillmentStageBadge`, `FulfillmentTimeline`, `ShippingAddressForm/Card`, `ShipmentForm`, `TrackingDetails`, `ProblemReportForm`, `ProblemResolutionForm`, `ContentDeadlineNotice`, `OpenProblemNotice`; helpers in `lib/product-fulfillment.ts`; types in `types/product.ts`.

## Verification

- [x] `tests/Feature/Product/ProductFulfillmentTest.php` — 19 tests (policy save/flag/lock, discovery filter, terms snapshot, Pitch prerequisite, unit cap, cross-account access, encryption + country eligibility, list vs detail address exposure, deadline stability, receipt-before-ship, re-ship and extension resolutions, entry gating, no-policy regression, entry link + content acceptance without payouts, post-closure delivery)
- [x] Full Pest suite: 235 passed
- [x] `npm run types:check`, ESLint, Prettier (changed files), Pint (changed files), `npm run build`
- [x] Migration applied locally (additive)
- [ ] Browser walkthrough — brand and creator flows (set `FEATURE_PRODUCT_FULFILLMENT=true`)
- [ ] Staging verification

## Not in This Slice

- Creator purchase + reimbursement, product funding, receipts, `product_reimbursement` payouts (slice 2).
- Approval-based Pitch service payment, Contest non-winner reimbursement, cancellation/refund reservations (slice 3).
- Creator withdrawing a pending request; admin views of arrangements; a link from the entry review page back to the arrangement (the arrangement links to the entry).
- Automatic carrier tracking, address validation services.
