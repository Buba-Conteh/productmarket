# Fix — Stripe webhooks blocked by the CSRF check

**Status:** 🟡 Implemented — awaiting staging verification
**Branch:** `fix/stripe-webhook-csrf`
**Related roadmap items:** 2.7 Stripe webhook handling, 6.1 Stripe Connect onboarding

## Problem

Both webhook routes answered every Stripe request with HTTP 419:

- `/stripe/webhook` never turned the CSRF check off.
- `/stripe/connect/webhook` excluded `ValidateCsrfToken`, but Laravel 13 runs its
  parent class, `PreventRequestForgery`, so the exclusion had no effect.

The tests passed because Laravel skips the CSRF check while testing.

## What changed

- `routes/billing.php`: both routes exclude `PreventRequestForgery`.
- `WebhookController`: answers 500 and logs an error when
  `STRIPE_WEBHOOK_SECRET` is not set. Cashier skips the signature check without
  a secret, so anybody could otherwise have posted fake subscription events.

## Deploy checklist

Live and the sandbox each need their own endpoints and secrets.

1. Deploy this fix.
2. In Stripe, add an endpoint for `https://<domain>/stripe/webhook` with
   `customer.subscription.created`, `.updated` and `.deleted`,
   `customer.updated`, `customer.deleted`,
   `payment_method.automatically_updated`, `invoice.payment_action_required`,
   `invoice.payment_succeeded` and `invoice.payment_failed`. Put its signing
   secret in `STRIPE_WEBHOOK_SECRET`.
3. Add a second endpoint for events on connected accounts:
   `https://<domain>/stripe/connect/webhook` with `account.updated` (a v1
   snapshot event, not the v2 thin events). Put its secret in
   `STRIPE_CONNECT_WEBHOOK_SECRET`.
4. Run `php artisan config:cache`, then check in Stripe that deliveries get a 200.

## Tests

`tests/Feature/Billing/StripeWebhookTest.php` runs with the CSRF check switched on.
