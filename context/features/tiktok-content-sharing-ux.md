# TikTok Content Sharing — Required UX Implementation

**Status:** 🟡 Implemented — awaiting browser verification and TikTok re-review
**Branch:** `feature/tiktok-content-sharing-ux`
**Date:** 2026-10-26
**Extends:** Direct posting to TikTok (`PublishToTikTokJob`, `TikTokPublishController`)

## Overview

The "Post to TikTok" card on the creator entry page (`/entries/{entry}`) now
follows the Required UX Implementation in TikTok's Content Sharing Guidelines,
which TikTok checks during Content Posting API app audit.

> **Caveat:** the requirements below were applied from knowledge of the
> guidelines, not re-read from the live page during implementation. Compare this
> list against
> https://developers.tiktok.com/docs/en/content-sharing-guidelines before
> submitting for audit.

| Requirement | Implementation |
|---|---|
| Query creator info before showing the post UI | `GET /entries/{entry}/publish/tiktok/creator-info` → `TikTokPostingService::queryCreatorInfo()`. The form is driven by the result. |
| Show which TikTok account is being posted to | Avatar, nickname and `@username` at the top of the form |
| Respect max video duration | Warning shown and Post disabled when `video_duration_sec` exceeds `max_video_post_duration_sec`; also enforced server-side |
| Title is editable | Textarea, max 2200, pre-filled with the creator's own entry caption |
| Privacy: no default, options from the API | Dropdown starts empty ("Select who can view this video"); only `privacy_level_options` are listed; Post stays disabled until chosen; server requires it and validates against the creator's options |
| Comment / Duet / Stitch are opt-in | Three unchecked checkboxes; greyed out when disabled in the creator's TikTok settings (server also forces them off) |
| Commercial content disclosure | "Disclose video content" switch (off by default) → "Your brand" / "Branded content". At least one is required once on. Shows the `Promotional content` / `Paid partnership` label. Sent as `brand_organic_toggle` / `brand_content_toggle` |
| Branded content cannot be private | "Only me" option disabled when Branded content is selected (with explanation); server rejects `SELF_ONLY` + branded |
| Compliance declaration | "By posting, you agree to TikTok's Music Usage Confirmation" — or "Branded Content Policy and Music Usage Confirmation" when branded content is selected. Server requires `music_consent` |
| Preview the video before posting | Video player inside the form |
| Tell users processing can take time | Pending/processing copy now says it may take a few minutes |
| No posting without explicit action | Unchanged — nothing posts until the creator clicks Post to TikTok |

## Backend

- `TikTokPostingService::queryCreatorInfo()` — calls
  `/v2/post/publish/creator_info/query/`; stub mode returns realistic data;
  maps `spam_risk_too_many_posts` / `reached_active_user_cap` to a "posting
  limit reached" message.
- `initializeUpload()` — `privacy_level` no longer defaults to public;
  `disable_*` default to `true`; sends `brand_content_toggle` and
  `brand_organic_toggle`.
- `TikTokPublishController` — new `creatorInfo()`; shared preconditions
  extracted to `resolvePostingContext()`; `store()` now validates
  `privacy_level` (required, in creator options), `music_consent` (accepted),
  branded + private, and max duration.
- Route `entries.creator.tiktok-creator-info`.

## Frontend

Extracted from `pages/entries/creator/show.tsx` into components/hooks:

- `components/entries/tiktok/tiktok-posting-card.tsx` — state machine
  (re-connect / form / processing / published / failed)
- `components/entries/tiktok/tiktok-post-form.tsx` — the form
- `components/entries/tiktok/tiktok-commercial-disclosure.tsx`
- `components/entries/tiktok/tiktok-icon.tsx`
- `components/ui/switch.tsx` — small accessible switch (no new dependency)
- `hooks/use-tiktok-creator-info.ts`, `hooks/use-tiktok-publish.ts`
- Types `TikTokCreatorInfo`, `TikTokPostPayload`, `TikTokPrivacyLevel` in `types/entry.ts`

## Compatibility notes

- No migrations. Existing publish state (`publish_status`, `tiktok_publish_id`)
  is untouched, so in-flight and published entries are unaffected.
- The `store` request shape is a superset of the old one, but it now **requires**
  `privacy_level` and `music_consent`. The only client is the bundled page.

## Tests

`tests/Feature/Entry/TikTokPublishUxTest.php` — creator-info response and
ownership, required privacy level, creator-offered options only, music consent,
branded + private, over-length video, and a fully valid post.

## Fix — "Could not load your TikTok posting settings" (2026-12-23)

On staging (real API, `TIKTOK_STUB_POSTING=false`) the post form failed with the
generic creator-info error.

- `creator_info/query` is now sent with a `{}` JSON object body and
  `Content-Type: application/json; charset=UTF-8`, as TikTok documents. Laravel's
  bare `post()` sent an empty JSON array (`[]`).
- TikTok error codes are mapped: `access_token_invalid`, `scope_not_authorized`,
  `scope_permission_missed` and HTTP 401 tell the creator to reconnect TikTok and
  approve video posting. Network failures return "Could not reach TikTok". The log
  entry now includes the HTTP status.
- On connect, `social_accounts.scopes` stores the scopes TikTok reports as
  granted (`scope` in the token response) instead of copying the requested scopes
  from config, so the "Re-connect your TikTok account" precondition works when a
  creator unticks posting. Falls back to config when the response has no `scope`
  field. Existing accounts are unchanged until they reconnect.
- Tests: `TikTokPublishUxTest` (request body/header, reconnect message) and
  `TokenExchangeTest` (granted-scope parsing).

## Fix — "TikTok posting failed" although the video was posted (2026-12-23)

`PublishToTikTokJob` only accepted `PUBLISH_COMPLETE` **with** a
`publicaly_available_post_id`. TikTok fills that in only for public posts after
moderation; private posts (all an unaudited app can make) never get one. The job
polled for 2 minutes, then marked the post `failed`, and **Try again** would post
a duplicate.

- `PUBLISH_COMPLETE` alone now counts as published. `TikTokPublishRecorder`
  sets `publish_status = published`, stores the link when there is a video ID,
  and moves the entry live. Pitch entries without a link stay approved, because
  pitch payment needs the link (the creator adds it, or the follow-up finds it).
- `ResolveTikTokPostJob` re-checks every 10 min for up to 6 tries when TikTok is
  still processing, or published without an ID. It fills in `posted_url` (which
  view sync needs) once the ID appears. It marks the post failed only if TikTok
  says `FAILED`, or never confirms the post at all.
- `fetchPublishStatus` checks TikTok's `error.code` and sends a JSON object body.
  A failed or unreachable status check returns `UNKNOWN` (keep waiting) instead
  of `FAILED`.
- A post is marked failed only when the chunk upload fails or TikTok reports
  `FAILED`. Problems moving the entry live after publishing are logged, not
  turned into a failed upload.
- No migrations, and no frontend change: the card already shows
  "Your video is live on TikTok." when there is no link.
- Tests: 8 new cases in `TikTokPublishUxTest`.

## Follow-up — review hardening (2026-12-23)

Fixes from a review of the publish-status fix:

- **TikTok-only pitch entries:** when TikTok publishes without a link, the
  posting card shows `TikTokLinkForm`, which lets the creator paste the TikTok URL
  and use "Mark as live & release payment" (`POST /entries/{id}/live`). Before,
  only non-TikTok platforms had a link input, which left these entries stuck.
- **No more stuck spinners:**
  - `SocialAccountService::refreshIfNeeded()` now also catches `ConnectionException`.
  - `PublishToTikTokJob::failed()` hands a `processing` post to the follow-up,
    or marks a `pending` one (upload never finished) as failed.
  - `ResolveTikTokPostJob::failed()` keeps the follow-up chain going.
- **Shorter publish job:** it polls for 30s (was 2 min), then hands off. The
  follow-up uses a backoff schedule of 1, 2, 5, 10, 15 and 30 min (about 63 min
  in total). A public post's link usually shows up within minutes, and pitch
  payment is released then.
- **Queue:** `.env.example` documents `DB_QUEUE_RETRY_AFTER=360`. Staging and
  production must set it above the 300s job timeout, or a second worker reclaims
  a running upload.
- **Frontend:**
  - Polling survives up to 5 failed status checks in a row.
  - The `entry` prop reloads when a post finishes.
  - The card stays visible after the entry goes live.
  - The "posted, no link" and "failed" messages now describe what actually
    happened.
- **Smaller fixes:**
  - An empty video ID is ignored.
  - Null guard after `fresh()`.
  - No sleep after the last poll.
  - The give-up log records the last status.
- **Tests:** 12 more cases in `TikTokPublishUxTest`, covering crash handling,
  refresh network errors, pitch follow-up, running out of attempts,
  FAILED-not-regressing-published, superseded and already-linked posts,
  markLive failure, and empty IDs.

## Verification still needed

- [ ] Real TikTok sandbox account: confirm `creator_info/query` response and that
      `brand_content_toggle` / `brand_organic_toggle` are accepted.
- [ ] Browser walk-through in light and dark mode.
- [ ] Re-record the audit demo video showing the new form.
- [ ] Unaudited TikTok clients can only post `SELF_ONLY`; privacy options come
      from the API, so the dropdown will reflect that until the app is audited.
