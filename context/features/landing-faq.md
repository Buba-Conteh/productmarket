# Landing Page FAQ

**Status:** 🟡 On `staging`, awaiting verification
**Branch:** `feature/landing-faq` (from `staging`)

## Overview

The landing page only had three questions in hidden search engine data. It now has a visible FAQ section (`/#faq`, between pricing and the sign-up banner), and a new question for brands: "Are unused budgets refunded?"

## How it works

- `resources/js/lib/welcome-faq.ts` holds the questions. The visible section and the search engine data are built from the same list, so they can't differ.
- `resources/js/components/welcome/welcome-faq.tsx` shows them.
- `WelcomeController` passes `rippleEarningDays`. With `FEATURE_RIPPLE_CLOSING_REFUND` on, the Ripple answer promises an automatic refund after that many days. With it off, it tells brands to click **End & refund**.

## Tests

`tests/Feature/WelcomePageTest.php`
