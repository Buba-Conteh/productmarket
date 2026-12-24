<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetSeoMetaTags
{
    private const PUBLIC_ROBOTS = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

    private const PRIVATE_ROBOTS = 'noindex, nofollow';

    private const ROUTE_META = [
        'home' => [
            'title' => 'Trendko | Viral Content Marketing',
            'description' => 'Connect brands with creators through verified viral campaigns. Contest, Ripple, and Pitch campaigns with real, API-verified view counts.',
            'ogTitle' => 'Trendko | Viral Content Marketing You Can Trust',
            'ogDescription' => 'Connect brands with creators through verified campaigns. Pay for real, verified views from TikTok, Instagram, and YouTube.',
            'twitterTitle' => 'Trendko | Verified Creator Campaigns',
            'twitterDescription' => 'Connect brands with creators through verified campaigns with real, API-verified view counts.',
            'robots' => self::PUBLIC_ROBOTS,
        ],
        'early-access.show' => [
            'title' => 'Join Early Access | Trendko',
            'description' => 'Join Trendko early access as a brand or creator. Run and monetize verified viral campaigns across TikTok, Instagram, and YouTube.',
            'ogTitle' => 'Join Early Access | Trendko',
            'ogDescription' => 'Get early access to Trendko, the verified viral content marketing platform for brands and creators.',
            'twitterTitle' => 'Join Early Access | Trendko',
            'twitterDescription' => 'Get early access to Trendko, the verified viral content marketing platform for brands and creators.',
            'robots' => self::PUBLIC_ROBOTS,
        ],
        'login' => [
            'title' => 'Log In | Trendko',
            'description' => 'Log in to Trendko, your verified creator marketing platform. Access your campaigns, submissions, and earnings dashboard.',
            'ogTitle' => 'Log In | Trendko',
            'ogDescription' => 'Log in to access your Trendko account and manage campaigns or submissions.',
            'twitterTitle' => 'Log In | Trendko',
            'twitterDescription' => 'Log in to access your Trendko account and manage campaigns or submissions.',
            'robots' => self::PUBLIC_ROBOTS,
        ],
        'register' => [
            'title' => 'Join Trendko | Verified Creator Marketing',
            'description' => 'Sign up for Trendko as a brand or creator. Free account setup with verified creator payments and campaign management.',
            'ogTitle' => 'Join Trendko | Verified Creator Marketing',
            'ogDescription' => 'Create your account now. Join brands and creators running verified campaigns on Trendko.',
            'twitterTitle' => 'Join Trendko | Verified Creator Marketing',
            'twitterDescription' => 'Create your account now. Join brands and creators running verified campaigns on Trendko.',
            'robots' => self::PUBLIC_ROBOTS,
        ],
        'terms' => [
            'title' => 'Terms of Service | Trendko',
            'description' => 'Trendko Terms of Service. Read our complete terms and conditions for using our creator marketing platform.',
            'ogTitle' => 'Terms of Service | Trendko',
            'ogDescription' => 'Read Trendko\'s Terms of Service.',
            'twitterTitle' => 'Terms of Service | Trendko',
            'twitterDescription' => 'Read Trendko\'s Terms of Service.',
            'robots' => self::PUBLIC_ROBOTS,
        ],
        'privacy' => [
            'title' => 'Privacy Policy | Trendko',
            'description' => 'Trendko Privacy Policy. Learn how we protect your data and privacy on our creator marketing platform.',
            'ogTitle' => 'Privacy Policy | Trendko',
            'ogDescription' => 'Read Trendko\'s Privacy Policy.',
            'twitterTitle' => 'Privacy Policy | Trendko',
            'twitterDescription' => 'Read Trendko\'s Privacy Policy.',
            'robots' => self::PUBLIC_ROBOTS,
        ],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route()?->getName();
        $meta = self::ROUTE_META[$route] ?? [];

        view()->share([
            'metaTitle' => $meta['title'] ?? null,
            'metaDescription' => $meta['description'] ?? null,
            'ogTitle' => $meta['ogTitle'] ?? null,
            'ogDescription' => $meta['ogDescription'] ?? null,
            'twitterTitle' => $meta['twitterTitle'] ?? null,
            'twitterDescription' => $meta['twitterDescription'] ?? null,
            'robots' => $meta['robots'] ?? self::PRIVATE_ROBOTS,
        ]);

        return $next($request);
    }
}
