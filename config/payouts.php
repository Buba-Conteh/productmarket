<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Platform Stripe account country
    |--------------------------------------------------------------------------
    |
    | Country the ProductMarket Stripe (platform) account is registered in.
    | Creators in this country get a standard Express account; creators in
    | any other country get a payouts-only account under Stripe's "recipient"
    | service agreement (cross-border payouts). Stripe itself decides which
    | creator countries are supported and rejects the rest at account creation.
    |
    */

    'platform_country' => env('STRIPE_PLATFORM_COUNTRY', 'US'),

    /*
    |--------------------------------------------------------------------------
    | Emailed code for admin payouts
    |--------------------------------------------------------------------------
    |
    | When true, an admin must enter a code emailed to them before sending or
    | retrying a payout by hand. Set PAYOUT_REQUIRE_SEND_CODE=false to skip it
    | while testing on staging. It is always required when APP_ENV=production,
    | whatever this is set to.
    |
    */

    'require_send_code' => env('PAYOUT_REQUIRE_SEND_CODE', true),

];
