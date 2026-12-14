# Campaign Flow UI/UX Overhaul

**Status:** 🟡 Implemented — awaiting review & staging verification  
**Branch:** `feature/campaign-flow-ui-ux`

## Overview

A cohesive UI/UX upgrade across Trendnko's Brand and Creator campaign flows designed to bring visual hierarchy, scannability, and interactive polish up to modern UGC marketplace standards (JoinBrands, Posted, Trybe).

## What Changed

### Shared Campaign Components & Utilities
- `resources/js/lib/campaign-format.ts` — Shared formatting helpers for deadline countdowns (`3d left`, `Ends today`), compact USD amounts, budget summaries, escrow estimates, YouTube thumbnails, and file sizes.
- `resources/js/components/campaigns/wizard-stepper.tsx` — Connected horizontal progress bar with completed checkmarks, active step ring, clickable prior steps, and compact mobile progress indicator.
- `resources/js/components/campaigns/campaign-hero.tsx` — Editorial cover hero banner with trust/type/status badges, brand overlay, action bar, and 4-column summary metric strip.
- `resources/js/components/campaigns/campaign-card.tsx` — Redesigned Creator Discover card with 16:10 hover-zoom cover, brand monogram overlay, prominent take-home payout strip, urgency deadline badge, and pinned footer.
- `resources/js/components/campaigns/campaign-live-preview.tsx` — Sticky desktop Creator Feed Preview + live Escrow & Payout Estimate card for Brand campaign creation and editing.
- `resources/js/components/campaigns/campaign-confirm-dialog.tsx` — Styled Radix `Dialog` confirmation modal replacing native `window.confirm()` popups for Publish, Close, Cancel, and Republish.
- `resources/js/components/campaigns/campaign-inspiration-grid.tsx` & `campaign-resources-list.tsx` — Shared media & asset sections removing duplication between brand and creator detail views.

### Creator Campaign Flow
- **Discover (`resources/js/pages/campaigns/creator/index.tsx`)** — Interactive campaign-type pill tabs (`All`, `Contest`, `Ripple`, `Pitch`), unified search/filter toolbar with clear button, Free Product toggle, shared `EmptyState` and `PaginationNav`.
- **Campaign Detail (`resources/js/pages/campaigns/creator/show.tsx`)** — Consolidated layout replacing 10 stacked sidebar cards with `CampaignHero`, main-column Brief / numbered Requirements / 1-click **Copy all hashtags** / Ripple **Earnings Forecaster** (10K / 100K / 500K views) / Inspiration & Brand Assets, single sticky right action rail with primary CTA at the top, and mobile sticky bottom CTA bar.
- **Submit Entry Wizard (`resources/js/pages/entries/creator/submit.tsx`)** — Persistent campaign mini-header, `WizardStepper`, vertical-friendly 9:16 video preview theatre, 1-click required hashtag insertion into caption with live character counter, real-time Pitch net take-home preview, and sticky bottom action bar.

### Brand Campaign Flow
- **Campaigns Index (`resources/js/pages/campaigns/brand/index.tsx`)** — 4-card KPI summary strip, scrollable status pill tabs with counts, title search, upgraded cards showing budget/prize, entries, escrow utilization bar, deadline countdown, and direct quick actions (`Continue draft` / `Entries` / `Manage`).
- **Campaign Detail (`resources/js/pages/campaigns/brand/show.tsx`)** — `CampaignHero`, styled `CampaignConfirmDialog` modals, visual Escrow balance progress bar, and direct links to Entries, Applications, and Shipments.
- **Create & Edit Wizards (`resources/js/pages/campaigns/brand/create.tsx`, `edit.tsx`)** — Split `create.tsx` into modular step components under `resources/js/components/campaigns/wizard/` (`campaign-type-step.tsx`, `campaign-details-step.tsx`, `campaign-brief-step.tsx`, `campaign-settings-step.tsx`), 2-column studio layout with sticky `CampaignLivePreview`, currency-prefixed inputs with live creator take-home math, sticky bottom footer, and fixed `edit.tsx` bottom Publish button visibility + Inertia `<Link>`.

### Additive Backend Support
- `app/Services/CampaignService.php` (`brandCampaigns`) & `app/Http/Controllers/Campaign/BrandCampaignController.php` (`index`) — Eager-loaded pay details, escrow summary, and product policy on the brand campaigns grid and added optional title search (`?search=`).
