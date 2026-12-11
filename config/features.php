<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Product fulfillment
    |--------------------------------------------------------------------------
    |
    | Lets brands ship a physical product to creators before they make content
    | (see context/features/product-shipping-samples.md). Off by default:
    | turn it on per environment with FEATURE_PRODUCT_FULFILLMENT=true.
    |
    | Turning it off only hides the option on new campaigns. Campaigns that
    | already have a product policy keep working, so no creator is stranded
    | mid-shipment.
    |
    */

    'product_fulfillment' => (bool) env('FEATURE_PRODUCT_FULFILLMENT', false),

    /*
    |--------------------------------------------------------------------------
    | Deadline enforcement
    |--------------------------------------------------------------------------
    |
    | Platform time limits (see context/features/deadlines-and-time-limits.md):
    | late/expired product jobs, automatic content and entry approval, the
    | contest winner-selection window, account lock and prize-split fallback,
    | required contest deadlines and the maximum campaign length.
    |
    | Off by default because it moves money automatically (auto-approval and
    | prize splits). Timer lengths live in admin Platform Settings.
    |
    */

    'deadline_enforcement' => (bool) env('FEATURE_DEADLINE_ENFORCEMENT', false),

];
