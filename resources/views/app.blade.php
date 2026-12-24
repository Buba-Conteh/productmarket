<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- SEO Meta Tags --}}
        <meta name="description" content="{{ $metaDescription ?? 'Connect brands with creators through verified viral campaigns. Contest, Ripple, and Pitch campaigns with real, verified view counts.' }}">
        <meta name="keywords" content="creator marketing, influencer campaigns, verified views, brand collaborations, TikTok campaigns">
        <meta name="author" content="Trendko">
        <meta name="robots" content="{{ $robots ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1' }}">

        {{-- Open Graph (Facebook, LinkedIn) --}}
        <meta property="og:type" content="{{ $ogType ?? 'website' }}">
        <meta property="og:title" content="{{ $ogTitle ?? config('app.name', 'Trendko') . ' | Viral Content Marketing' }}">
        <meta property="og:description" content="{{ $ogDescription ?? 'Connect brands with creators through verified viral campaigns.' }}">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:site_name" content="{{ config('app.name', 'Trendko') }}">
        <meta property="og:image" content="{{ $ogImage ?? asset('og-image.png') }}">
        <meta property="og:image:width" content="512">
        <meta property="og:image:height" content="512">
        <meta property="og:image:alt" content="{{ config('app.name', 'Trendko') }} logo">
        <meta property="og:locale" content="en_US">

        {{-- Twitter/X Card --}}
        <meta name="twitter:card" content="summary">
        <meta name="twitter:title" content="{{ $twitterTitle ?? config('app.name', 'Trendko') . ' | Viral Content Marketing' }}">
        <meta name="twitter:description" content="{{ $twitterDescription ?? 'Connect brands with creators through verified viral campaigns.' }}">
        <meta name="twitter:image" content="{{ $twitterImage ?? asset('og-image.png') }}">
        <meta name="twitter:site" content="@trendko">
        <meta name="twitter:creator" content="@trendko">

        {{-- Canonical URL --}}
        <link rel="canonical" href="{{ url()->current() }}">

        {{-- Additional SEO --}}
        <meta name="theme-color" content="#f97316">
        <link rel="sitemap" type="application/xml" href="{{ route('sitemap.xml') }}">

        {{-- Server-rendered Site Name & Organization structured data for Google Search --}}
        <script type="application/ld+json">
            {!! json_encode([
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'WebSite',
                        'name' => config('app.name', 'Trendko'),
                        'url' => url('/'),
                    ],
                    [
                        '@type' => 'Organization',
                        'name' => config('app.name', 'Trendko'),
                        'url' => url('/'),
                        'logo' => asset('og-image.png'),
                        'description' => 'Connect brands with creators through verified viral campaigns. Contest, Ripple, and Pitch campaigns with real, API-verified view counts.',
                        'sameAs' => [
                            'https://twitter.com/trendko',
                            'https://instagram.com/trendko',
                            'https://linkedin.com/company/trendko',
                        ],
                        'contactPoint' => [
                            '@type' => 'ContactPoint',
                            'contactType' => 'Customer Support',
                            'email' => 'support@trendko.com',
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
        </script>

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <link rel="icon" type="image/png" href="/favicon-96x96.png" sizes="96x96">
        <link rel="icon" type="image/png" href="/favicon-48x48.png" sizes="48x48">
        <link rel="icon" type="image/svg+xml" href="/favicon.svg?v=2">
        <link rel="shortcut icon" href="/favicon.ico?v=2">
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=2">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

        {{-- Polyfill crypto.randomUUID for non-secure HTTP contexts (Vite HMR requires it) --}}
        <script>
            if (typeof crypto !== 'undefined' && !crypto.randomUUID) {
                crypto.randomUUID = function () {
                    return '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, function (c) {
                        var n = parseInt(c, 10);
                        return (n ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> n / 4).toString(16);
                    });
                };
            }
        </script>

        @routes
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ $metaTitle ?? config('app.name', 'Trendko') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
