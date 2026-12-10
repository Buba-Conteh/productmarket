# Current Feature — Creator growth quick wins

**Status:** 🟡 Implemented — awaiting staging verification (see context/features/creator-growth-quick-wins.md)
**Branch:** `feature/creator-growth-quick-wins`

## Goals

1. Stabilise CI — `composer ci:check` passes (lint, format, types, tests).
2. Remove the 2-entry/month cap on free creators; update the Pro feature list.
3. Add `CREATOR_SUBSCRIPTIONS_ENABLED` env switch — off = every creator gets Pro free.
4. Show creators an "Escrow funded" badge and their net (after-fee) pay.

## History

- Email verification by code — implemented on `feature/email-verification-code`, see context/features/email-verification-code.md
- Guided product tour — implemented on `feature/guided-tour`, see context/features/guided-product-tour.md
