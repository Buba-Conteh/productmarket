# Shipping Application & Brand Review UX Overhaul

**Status:** 🟡 Implemented — awaiting review & staging verification  
**Branch:** `feature/shipping-apply-review-ux`

## Overview

Aligns Trendnko's creator application and product shipping review experience with modern UGC order systems (JoinBrands, Billo, Trybe):
- Brands see rich **creator proof** (avatar, country, verified social reach, niches, completed video count, profile/media-kit links, and playable inline 9:16 sample video reels) before approving a Pitch applicant or shipping a physical product.
- Creators get **upfront country eligibility checks**, structured **proposed rate** (with live net take-home) & **variant preference** inputs, and a **unified 1-step approval** on Pitch + Shipping campaigns.

## What Changed

### Additive Migration & Backend
- `database/migrations/2026_12_12_100000_add_structured_application_fields.php` — Adds nullable `proposed_rate` and `variant_preference` to `campaign_applications`, and `variant_preference` to `product_fulfillments`.
- `app/Services/Creators/CreatorProofPresenter.php` — Batched presenter using `FeaturedVideoService` to assemble creator proof (avatar, country, bio, niches, connected social handles & follower totals, completed entry count, and up to 4 playable featured videos) for brand review views.
- `app/Services/ProductFulfillmentService.php` — Upfront creator country check in `request()`, persists `variant_preference`, and adds `createApprovedForPitch()` for atomic 1-step Pitch + Shipping approval (locking policy row and enforcing `max_units`).
- `app/Http/Controllers/Campaign/CampaignApplicationController.php` — Accepts `proposed_rate` & `variant_preference`, checks upfront shipping country eligibility, enriches `index()` with `CreatorProofPresenter` + status filter counts, and auto-reserves an approved `ProductFulfillment` on `approve()` when the campaign includes a product.
- `app/Http/Controllers/Product/BrandProductFulfillmentController.php` & `app/Http/Resources/ProductFulfillmentResource.php` — Exposes `variant_preference` and attaches batched `CreatorProofPresenter` data on index & detail views (keeping delivery addresses strictly private on detail views).
- `app/Http/Controllers/Campaign/CreatorCampaignController.php` & `CreatorProductFulfillmentController.php` — Passes `creatorCountry` to the campaign detail page and forwards `variant_preference` on product request.

### Frontend & UI/UX
- `resources/js/components/creators/creator-proof-panel.tsx` — Reusable creator proof card with avatar, country chip, follower/video counts, social handles, niches, Profile & Media Kit links, and playable inline 9:16 sample video modal.
- `resources/js/components/products/product-offer-card.tsx` — Upfront country eligibility alert, structured variant preference input, clearer step microcopy, and unified Pitch guidance.
- `resources/js/pages/campaigns/creator/show.tsx` — Unified Pitch + Shipping apply form with proposed rate + live net take-home preview, variant preference, and country eligibility check.
- `resources/js/pages/campaigns/brand/applications.tsx` — Studio-grade applicant review queue with KPI strip, status tabs, `CreatorProofPanel`, proposed rate & variant chips, 1-step shipping approval banner, and styled `CampaignConfirmDialog`.
- `resources/js/pages/products/brand/index.tsx`, `brand/show.tsx`, and `creator/show.tsx` — Stage-filtered fulfillment queue with unit allocation bar, inline `CreatorProofPanel` with reels on pending requests, variant preference badges, tracking bar, and refined 12-column detail layouts.

## Follow-up fixes (`fix/shipping-apply-review-followups`)

Same flow (one-step Pitch + product approval), with these corrections:

- **Terms acceptance is real.** The apply form on product campaigns now requires the product-terms checkbox (`accept_terms`). The time is stored on `campaign_applications.product_terms_accepted_at` (additive migration `2026_12_12_130000_...`) and copied to the fulfillment on approval. Before, `terms_accepted_at` was set to the brand's approval time. Applications made before this change fall back to the old behaviour.
- **Proposed rate respects the bid range.** Validated against the campaign's `min_bid` / `max_bid` when set.
- **Readable refusals.** "Product doesn't ship to your country" is a form error (`country`), not a 422 error page, on both apply and product request. "All units allocated" on approval is a flash error and leaves the application pending (`App\Exceptions\ProductAllocationException`).
- **Ended requests no longer strand creators.** If the creator had an earlier request that ended before anything shipped (rejected, expired, withdrawn, cancelled), approval reopens it. If a product was already shipped, approval is refused with a message.
- **One notification.** Approval sends only the application notice, which on product campaigns now says to add a delivery address.
- **Presenter fix.** `CreatorProofPresenter` uses an Eloquent collection (`loadMissing()` crashed the brand shipments list).
- **Apply form errors** are now shown to the creator (they were silently dropped).
- New shared component `components/products/product-terms-consent.tsx`.
- 10 new tests in `tests/Feature/Product/ProductFulfillmentTest.php`.
