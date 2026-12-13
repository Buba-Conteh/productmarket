# Creator Default Highlights

**Status:** 🟡 Implemented — awaiting review & staging verification  
**Branch:** `feature/creator-default-highlights`

## Overview

Creators can hand-pick and order up to **6 default highlight videos from their connected TikTok account**. Chosen highlights automatically lead the creator's featured reel everywhere brands evaluate them:
- Brand Pitch Applications (`CreatorProofPanel`)
- Brand Product Requests & Shipments (`CreatorProofPanel`)
- Brand Creator Directory (`/creators`)
- Creator Public Profile (`/creators/{id}`)

If a creator doesn't pin any highlights (or resets to automatic), Trendnko seamlessly falls back to automatic ordering.

## What Changed

### Database & Backend
- `database/migrations/2026_12_12_120000_create_creator_highlights_table.php` — Additive `creator_highlights` table (ULID PK, `creator_profile_id`, `source`, `source_id`, `position`, unique per item).
- `app/Models/CreatorHighlight.php` & `CreatorProfile::highlights()` — Model (`MAX_HIGHLIGHTS = 6`) and ordered relation.
- `app/Services/Creators/FeaturedVideoService.php`:
  - `forCreators()` batch-loads pinned highlights and places them first in exact chosen `position` order (ensuring pinned TikTok clips outside the top-10 slice are never truncated), followed by automatic fallback videos.
  - `libraryForCreator()` returns the creator's synced TikTok videos (`platform.slug = 'tiktok'`), connection status, handle, and current selections.
  - `syncHighlights()` verifies every submitted video belongs to the creator's connected TikTok account and atomically replaces the ordered selections inside a transaction.
- `app/Http/Requests/Settings/UpdateHighlightsRequest.php` & `app/Http/Controllers/Settings/HighlightsController.php` — `GET/PUT /settings/highlights` (creator role).
- `app/Http/Controllers/Profiles/CreatorProfileController.php` — Passes `highlights` and `isOwner` to the public creator profile.

### Frontend
- `resources/js/pages/settings/highlights.tsx` — Tactile 9:16 TikTok highlights picker with numbered pinned slots (`#1 Lead`–`#6`), reorder left/right controls, inline video player modal, **Most viewed / Newest** sort toggle, 1-click **Sync TikTok** refresh button, reset-to-automatic button, and sticky save bar.
- `resources/js/layouts/settings/layout.tsx` — Added **Highlights** tab for creators (`/settings/highlights`).
- `resources/js/pages/profiles/creator/show.tsx` — Added **Featured Highlights** grid with inline player and an **Edit highlights** button for the profile owner.
- `resources/js/pages/campaigns/creator/show.tsx` — Linked *"default highlights"* inside the Pitch apply card directly to `/settings/highlights`.

## Follow-up fixes (`fix/shipping-apply-review-followups`)

- **Pinned highlights no longer vanish.** Video sync only fetches the most recent videos (12) and used to delete everything else, so a pinned older video was removed on the next sync and the reel silently fell back to automatic. `SocialAccountService::syncVideos()` now keeps any video pinned as a highlight. Trade-off: a pinned video the creator deleted on TikTok stays listed until they unpin it.
- **Tests:** `tests/Feature/Social/CreatorHighlightsTest.php` (8 tests) covers the picker page, saved order leading the reel, rejecting another creator's videos, TikTok-only pins, the 6-item cap, reset to automatic, pins surviving a sync, and brands being blocked.
