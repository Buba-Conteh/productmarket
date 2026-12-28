# Fix Unsupported Landing Page Claims

**Status:** 🟡 Copy fixed, refund wording awaiting a decision

## Overview

The product is in pilot, so the landing page must not state numbers or features the product can't back up.

## Changes

- `welcome.tsx`: removed the hero stats (10K+ creators, $2.4M paid out, 99.9% accuracy); "Join thousands of brands and creators" is now a pilot-stage line; "Most popular" badges now say "Recommended".
- View tracking copy names TikTok only, matching the `SOCIAL_ENABLED_PLATFORMS` default. Also in the meta descriptions in `WelcomeController` and `SetSeoMetaTags`. Update these when Instagram and YouTube are enabled.
- The fake `aggregateRating` structured data had already been removed in `75aae26`.

## Open

- The landing page and Terms section 5 promise a refund of unused Ripple budget on closure. `CampaignService::close()` refunds nothing; only `cancel()` does, and a closed campaign can't be cancelled without republishing it first. No money logic was changed.
- Terms section 10 and the Privacy Policy still name TikTok, Instagram and YouTube.
