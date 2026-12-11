# Current Feature — Product shipping, slice 1 (brand-shipped samples)

**Status:** 🟡 Implemented — awaiting browser + staging verification (see context/features/product-shipping-samples.md)
**Branch:** `feature/product-shipping-samples`

## Goals

1. Brands can offer a free product on any campaign type (behind `FEATURE_PRODUCT_FULFILLMENT`).
2. Creators request it, accepting snapshotted terms; the brand approves within a unit cap.
3. Private encrypted address → manual tracking → creator confirms receipt → content deadline starts.
4. Entries on product campaigns require a received product; brand accepts the content separately.
5. "Free product" badge + filter in creator discovery. No money moves in this slice.

## Add-on — Deadlines & time limits (same branch)

Behind `FEATURE_DEADLINE_ENFORCEMENT`, the platform now enforces every timer. Admins set the timers; brands can't change them. The defaults follow JoinBrands' numbers:

- **Product requests:** expire if not reviewed.
- **Product jobs:** go Late on missed shipping, delivery or content deadlines; then either side can cancel or the brand can extend.
- **Unreviewed content:** auto-approved.
- **Contests:** the brand gets reminders, then the account locks at day 7, then the prize is split at day 14.

See context/features/deadlines-and-time-limits.md.

## History

- Brand video ownership & content library — implemented on `feature/brand-video-ownership`, see context/features/brand-video-ownership.md
- Creator growth quick wins — implemented on `feature/creator-growth-quick-wins`, see context/features/creator-growth-quick-wins.md
- Email verification by code — implemented on `feature/email-verification-code`, see context/features/email-verification-code.md
- Guided product tour — implemented on `feature/guided-tour`, see context/features/guided-product-tour.md
