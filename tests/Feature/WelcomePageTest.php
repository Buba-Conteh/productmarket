<?php

declare(strict_types=1);

use App\Models\PlatformSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('promises an automatic Ripple refund in the FAQ only while the feature is on', function () {
    config(['features.ripple_closing_refund' => false]);
    $this->get('/')->assertInertia(fn ($page) => $page
        ->component('welcome')
        ->where('rippleEarningDays', null));

    config(['features.ripple_closing_refund' => true]);
    PlatformSetting::current()->update(['ripple_earning_days' => 21]);
    $this->get('/')->assertInertia(fn ($page) => $page->where('rippleEarningDays', 21));
});
