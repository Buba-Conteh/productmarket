# Brand Video Ownership & Content Library

**Status:** 🟡 Implemented — awaiting staging verification
**Branch:** `feature/brand-video-ownership` (branched from `feature/creator-growth-quick-wins`)

## Overview

Brands can own the videos creators make for them. When a brand turns on
**"Own the videos (ad usage rights)"** on a campaign, creators must accept that
before entering. Once the deal completes — the creator's payout for the entry is
created — ownership passes to the brand, who can download the original file and
post it on their own social accounts or run it as a paid ad.

**License:** full ownership — perpetual, worldwide, any channel, including paid
ads, with the right to edit.

## Flow

1. **Brand** toggles *Own the videos* on the campaign create/edit form
   (`campaigns.ad_usage_rights`). Can be changed any time; it only affects
   entries submitted while it is on.
2. **Creator** sees a "Brand owns the video" notice on the campaign page and
   must tick the ad usage rights checkbox on wizard step 1. Consent is stored
   once in `entries.usage_rights_accepted_at` and is never silently withdrawn.
   Enforced server-side in `StoreEntryRequest` (`accepted`) and
   `EntryService::submit()`.
3. **Deal completes** → `PayoutService::createPayout()` sets
   `entries.rights_transferred_at` if the creator consented. This covers every
   completion path: contest prize / runner-up, Ripple initial fee (and
   milestones), Pitch payment.
4. **Brand** downloads from the entry page ("Video ownership" card) or the
   **Content Library** (`/content-library`, brand sidebar).

## Backend

- Migration `2026_12_10_000001_add_video_ownership_columns` — additive:
  `campaigns.ad_usage_rights` (bool, default false),
  `entries.usage_rights_accepted_at`, `entries.rights_transferred_at` (indexed).
- `Entry::isOwnedByBrand()`.
- `ContentLibraryService` — owned-entries query, campaign filter list,
  ownership check, download response (signed URL with
  `Content-Disposition: attachment` on bucket disks; streamed download locally).
- `Brand\ContentLibraryController` — `index`, `download`.
- Routes (`routes/entry.php`, brand role):
  `GET /content-library` → `brand.content-library.index`,
  `GET /content-library/{entry}/download` → `brand.content-library.download`
  (throttled 60/min).

## Frontend

- `lib/ad-usage-rights.ts` — shared wording.
- `components/campaigns/ad-usage-rights-toggle.tsx` (brand create/edit),
  `components/campaigns/ad-usage-rights-notice.tsx` (creator campaign page).
- `components/entries/usage-rights-consent.tsx` (entry wizard step 1).
- `components/entries/video-ownership-card.tsx` (brand entry page — owned /
  pending payment / not covered).
- `components/content-library/owned-video-card.tsx`,
  `pages/brand/content-library/index.tsx`.

## Tests

`tests/Feature/Entry/BrandVideoOwnershipTest.php` — consent required/not
required, consent recorded, ownership transfers on payout only with consent,
download allowed for owner / blocked before transfer / blocked for other brands,
library lists only the brand's owned videos, campaign filter skips campaigns
with no downloadable video.

## Follow-ups done (fix/content-library-followups)

- `campaignsWithOwnedVideos()` now also requires `video_url`, matching
  `ownedEntries()`, so an empty campaign can't appear in the filter.
- Terms §8 now has an "Ad usage rights (ownership transfer)" clause. Its
  trigger matches the code: ownership moves when the payout is **created**
  (escrow already funded), even if the transfer to the creator is still held.
  Have a lawyer review the wording before production.
- `.github/workflows/tests.yml` now runs on pushes/PRs to `staging`.
- `BillingService::creatorHasProAccess()` docblock: future Pro perks must use
  it, not `creatorPlanKey() === 'pro'`.

## Notes / follow-ups

- Entries submitted before a campaign had ad usage rights are never covered.
- Agency team members (non-owner brand users) can't access the library yet —
  same rule as the rest of the brand entry pages (`brandProfile` owner only).
