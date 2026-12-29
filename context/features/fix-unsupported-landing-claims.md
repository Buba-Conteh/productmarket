# Fix Unsupported Landing Page Claims

**Status:** ✅ Complete

## Overview

The product is in pilot, so the landing page must not show traction numbers the product can't back up.

## Changes

- `welcome.tsx`: removed the hero stats (10K+ creators, $2.4M paid out, 99.9% accuracy); "Join thousands of brands and creators" is now a sales-focused line for brands that makes no claim about existing customers or results; "Most popular" badges now say "Recommended".
- The fake `aggregateRating` structured data had already been removed in `75aae26`.
- `CampaignService.php` & `campaigns/brand/show.tsx`: allowed `closed` campaigns to be ended/cancelled to refund unspent escrow (`remaining - owed`) without republishing first.
- `terms.tsx`: updated Section 5 refund wording to reflect refunds on campaign completion or cancellation after earned payouts and accepted creator commitments are settled.
- Contact emails and site links: every address is `info@trendnko.com`, and the landing page search data and `robots.txt` sitemap use `https://www.trendnko.com`. The brand is Trendko, but the live domain has the extra "n"; `trendko.com` is not ours.

## Decisions

- **Platform claims stay.** `3807bb9` also cut the view-tracking copy down to TikTok only, to match the `SOCIAL_ENABLED_PLATFORMS` default. That part was undone on request: the landing page, FAQ structured data and the meta descriptions in `WelcomeController` and `SetSeoMetaTags` keep naming TikTok, Instagram and YouTube.
- **Close vs. refund stay separate.** Closing a campaign still stops new entries without cutting off in-flight reviews or Ripple view tracking; brands can now click **End & refund** directly from a closed campaign to refund the unspent remainder while keeping owed payouts and accepted Pitch bids covered. It is refused for ended contests with undecided entries and for Ripple campaigns in their earning period (see context/features/ripple-closing-refund.md).
