# TikTok Expired Thumbnails

**Status:** 🟡 Implemented, awaiting commit approval and a check on the live site
**Branch:** `fix/tiktok-expired-thumbnails` (from `staging`)

## Problem

Some videos of creators with TikTok connected did not show properly on the live site.

## Causes found in the code

1. TikTok cover links (`cover_image_url`) expire after 6 hours, but videos were synced every 12.
2. Pinned highlights older than the latest 12 videos were kept, but never refreshed, so their covers stayed expired.
3. A failed platform request was read as "no videos", which deleted the creator's unpinned videos until the next successful sync.

## Changes

- `SOCIAL_STATS_SYNC_FREQUENCY_HOURS` defaults to 4 (was 12). Keep it below 6.
- `SocialAccountService::syncVideos()` renews older pinned videos through TikTok's `video/query` endpoint (`FetchesVideosById`).
- The TikTok, Instagram and YouTube providers throw when a request fails, so stored videos are kept.
- A failed token refresh is logged as `social_account_token_refresh_failed`.
- `VideoCover` shows a placeholder when a cover fails to load.

## After deploying

- If the server sets `SOCIAL_STATS_SYNC_FREQUENCY_HOURS`, change it to 4 or remove it, then rebuild the config cache.
- The scheduler and a queue worker must be running.
- To renew covers right away:

```bash
php artisan tinker --execute="dispatch_sync(new App\Jobs\SyncSocialAccountStatsJob);"
```

If `social_account_token_refresh_failed` is logged for an account, that creator may need to reconnect TikTok.

## Tests

`tests/Feature/Social/TikTokVideoRefreshTest.php`
