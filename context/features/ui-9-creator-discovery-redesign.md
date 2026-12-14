# UI-9 — Creator Discovery Redesign

**Status:** 🟢 Complete
**Branch:** `fix/brand-campaign-cards-ui`

## Overview

Redesigns the creator campaign discovery page (`/discover`): a new filter
toolbar, a redesigned campaign card focused on take-home pay, and tab counts
that follow the active filters.

## What changed

### Page (`pages/campaigns/creator/index.tsx`)
- Header shows the total of open briefs (`openTotal`, unfiltered) and a
  *My entries (N)* shortcut when the creator has entered campaigns.
- Filtering keeps scroll position and dims the grid while results load.
- `applyFilter()` builds each request from a ref holding the latest filters,
  including ones requested but not yet loaded. Without this, a debounced
  search firing within 300ms of a pill click would send the old filters and
  undo the click.

### Toolbar (`components/campaigns/discovery-toolbar.tsx`)
- Type tabs (All / Contest / Ripple / Pitch) with counts.
- Search runs 300ms after typing stops, or on Enter.
- Platforms render as one-click pills when there are 5 or fewer, otherwise a
  dropdown. Content-style dropdown, free-product toggle and sort.
- Removable chips for each active filter, the result count, and *Clear all*.

### Campaign card (`components/campaigns/campaign-card.tsx`)
- Brand name (logo or initial) over the bottom of the cover.
- Payout strip shows what the creator keeps after the campaign's platform fee,
  per type (contest prize, Ripple upfront + per-1K rate, Pitch max bid), with
  an *Escrow* tag when the campaign is funded.
- Entered / application status replaces the free-product badge on the cover
  when present; the product tag then moves to the footer.
- Footer: spots taken (when `max_creators` is set), *Be first to enter*, or
  entry count, plus the deadline.

## Backend

- `CampaignService`:
  - `applyDiscoveryFilters()` — shared by the feed and its counts.
  - `discoveryTypeCounts($filters)` — active campaigns per type with every
    filter **except** type applied, so each tab shows what it would return.
  - `openCampaignCount()` — all active campaigns, for the header.
  - Search also matches the brand's company name.
  - *Ending soonest* puts campaigns with no deadline last.
  - Pagination keeps the query string (`withQueryString()`).
- `CreatorCampaignController::index()` passes `typeCounts` and `openTotal`.
- Additive props only; no migration.

## Tests

- `ProductFulfillmentTest` — *counts discovery type tabs with every filter
  except the type itself*.

## Known gaps

- Brand logos aren't uploaded anywhere in the app yet, so the card always shows
  the brand's initial.
