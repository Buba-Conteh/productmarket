# Fix Unsupported Landing Page Claims

**Status:** 🟡 Copy fixed, refund wording awaiting a decision

## Overview

The product is in pilot, so the landing page must not show traction numbers the product can't back up.

## Changes

- `welcome.tsx`: removed the hero stats (10K+ creators, $2.4M paid out, 99.9% accuracy); "Join thousands of brands and creators" is now a sales-focused line for brands that makes no claim about existing customers or results; "Most popular" badges now say "Recommended".
- The fake `aggregateRating` structured data had already been removed in `75aae26`.

## Decisions

- **Platform claims stay.** `3807bb9` also cut the view-tracking copy down to TikTok only, to match the `SOCIAL_ENABLED_PLATFORMS` default. That part was undone on request: the landing page, FAQ structured data and the meta descriptions in `WelcomeController` and `SetSeoMetaTags` keep naming TikTok, Instagram and YouTube.

## Open

- The landing page and Terms section 5 promise a refund of unused Ripple budget on closure. `CampaignService::close()` refunds nothing; only `cancel()` does, and a closed campaign can't be cancelled without republishing it first. No money logic was changed.
