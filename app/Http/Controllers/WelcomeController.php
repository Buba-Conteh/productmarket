<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PlatformSetting;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

final class WelcomeController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('welcome', [
            'canRegister' => Features::enabled(Features::registration()),
            'creatorSubscriptionsEnabled' => (bool) config('billing.creator_subscriptions_enabled', true),
            // The FAQ promises an automatic Ripple refund only while it is on.
            'rippleEarningDays' => config('features.ripple_closing_refund')
                ? PlatformSetting::current()->days('ripple_earning_days')
                : null,
            'metaDescription' => 'Connect brands with creators through verified viral campaigns. Contest, Ripple, and Pitch campaigns with real, API-verified view counts.',
            'ogTitle' => 'Trendko | Viral Content Marketing You Can Trust',
            'ogDescription' => 'Connect brands with creators through verified campaigns. Pay for real, verified views from TikTok, Instagram, and YouTube.',
            'ogImage' => asset('og-image.png'),
            'twitterTitle' => 'Trendko | Verified Creator Campaigns',
            'twitterDescription' => 'Connect brands with creators through verified campaigns with real, API-verified view counts.',
            'twitterImage' => asset('og-image.png'),
        ]);
    }
}
