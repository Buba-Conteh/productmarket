# TikTok-only Campaign & Entry Platforms (+ entry wizard width)

**Status:** 🟢 Implemented, awaiting staging test
**Branch:** `fix/tiktok-only-platforms`

## Overview

The product is currently TikTok-focused. Social connections were already limited to TikTok by
`SOCIAL_ENABLED_PLATFORMS` (see `social-platform-toggle.md`), but every other platform list
(campaign creation and editing, the creator entry wizard, campaign discovery filters, and creator
search filters) still read all active rows from the `platforms` table. So a creator applying to a
Ripple campaign saw YouTube in step 3 (Publishing) if the brand had ticked it.

Now the same env switch drives everything:

```
SOCIAL_ENABLED_PLATFORMS=tiktok                     # default: TikTok only, everywhere
SOCIAL_ENABLED_PLATFORMS=tiktok,instagram,youtube   # turn everything back on
```

Also fixed: steps 2–4 of the creator entry wizard rendered narrower than step 1. The page wrapper
had `mx-auto max-w-4xl` without `w-full`, so inside the layout's flex column it shrank to its content.
Step 1's long brief filled it, and the later steps didn't.

## Implementation

- `Platform::available()`: active platforms whose slug is in `SOCIAL_ENABLED_PLATFORMS`
  (`youtube` also enables `youtube-shorts`), ordered by `sort_order`. `Platform::availableSlugs()` exposes the list.
- Controllers now pass `Platform::available()` instead of all active platforms:
  `BrandCampaignController` (create/edit), `CreatorCampaignController` (discovery), `CreatorEntryController` (wizard),
  `CreatorSearchController` (brand creator search).
- `StoreCampaignRequest` / `UpdateCampaignRequest`: `platform_ids.*` must be an available platform.
- `StoreEntryRequest`: allowed platforms = campaign platforms ∩ available platforms (or all available ones
  when the campaign names none).
- `entries/creator/submit.tsx` and `campaigns/brand/edit.tsx` drop saved platform selections that are no longer
  available, so an older draft or campaign that had YouTube doesn't silently send it back and fail validation.
- `entries/creator/submit.tsx`: `w-full` on the page wrapper.

## Backward compatibility

- No database changes. The `platforms` rows and old `campaign_platforms` / `entry_platforms` links stay as they are.
- Existing live entries on YouTube/Instagram keep syncing views and paying milestones (sync code untouched).
- Older campaigns that allowed YouTube now offer creators only TikTok. A campaign that allowed *only*
  non-TikTok platforms would show no platform in the wizard until the brand edits it to TikTok.

## Tests

- `tests/Feature/Campaign/TikTokOnlyPlatformsTest.php`: scope, brand form, campaign validation, wizard list and
  entry validation on an older campaign that allowed YouTube.
- `tests/Support/SystemFlow.php` turns on all platforms for the end-to-end flow tests, so multi-platform sync and
  payout paths stay covered.
