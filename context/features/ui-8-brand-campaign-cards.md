# UI-8 — Brand Campaign Cards Redesign

**Status:** 🟢 Complete
**Branch:** `fix/brand-campaign-cards-ui`

## Overview

Redesigns the campaign cards on the brand campaign list (`/campaigns`) so a
brand can see at a glance what needs attention, and fixes the cover image not
sitting flush against the card edges on every card that uses a campaign cover.

## What changed

### Brand campaign card (`components/campaigns/brand-campaign-card.tsx`)
- Extracted from the inline loop in `pages/campaigns/brand/index.tsx` into its
  own component.
- Flush 16:10 cover with the campaign type, free-product badge and status.
- One metric strip: budget on the left; on the right either **"N to review"**
  (amber, when a running campaign has pending entries) or the entry count.
- **Budget spent** bar (released / held escrow) only for running Ripple and
  Pitch campaigns. Hidden for Contest, drafts and finished campaigns.
- Deadline hidden on cancelled and completed campaigns.
- Status-aware actions:
  - Draft → *Continue draft*
  - Active / closed → *Review entries* (links to the entries list filtered to
    `pending_review`) when entries are pending, otherwise *Entries*; plus
    *Manage*
  - Completed → *View results* + *Entries*
  - Cancelled → *Manage campaign* (+ *Entries* if any exist)

### Status badge (`components/campaigns/campaign-status-badge.tsx`)
- Solid, high-contrast pill with a coloured dot, so status stays readable on
  any cover image. Used by the brand card and the campaign hero.
- An `inline` variant (soft tinted style) is available for card bodies and
  tables.

### Cover image fixes
- Cards using a cover now set `gap-0 py-0` so the image is flush with the card
  edges (campaign card, entry card, live preview, brand card).
- `CampaignThumbnail` adds a soft top gradient behind the overlay badges. The
  bottom divider border is applied by each card caller, not by the thumbnail
  itself, so small tiles (e.g. the entry wizard header) don't get a stray line.

### Contest prize display
- `campaignBudgetSummary()` now shows grand prize + runner-up as one total,
  with the split in the caption (e.g. `$1.5K` — "$1K grand + $500 runner-up").

## Backend

- `CampaignService::brandCampaigns()` adds
  `entries as pending_entries_count` (entries in `pending_review`) alongside
  `entries_count`. Exposed on the `Campaign` TS type as
  `pending_entries_count?: number`.
- Additive only; no migration or request-shape change.

## Known gaps

- Campaigns in `pending_escrow` still show the generic *Entries / Manage*
  actions; a "fund & publish" action would fit better there.
