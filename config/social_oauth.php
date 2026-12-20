<?php

declare(strict_types=1);

return [
    /*
    | Platforms creators may connect right now (comma-separated slugs).
    | Disabled platforms are shown as "coming soon" and can't be newly
    | connected; accounts already connected keep working. Example:
    | SOCIAL_ENABLED_PLATFORMS=tiktok,instagram,youtube
    */
    'enabled_platforms' => array_values(array_filter(array_map(
        static fn (string $slug): string => strtolower(trim($slug)),
        explode(',', (string) env('SOCIAL_ENABLED_PLATFORMS', 'tiktok')),
    ))),

    'tiktok' => [
        'client_key' => env('TIKTOK_CLIENT_KEY'),
        'disable_auto_auth' => env('TIKTOK_DISABLE_AUTO_AUTH', false),
        'client_secret' => env('TIKTOK_CLIENT_SECRET'),
        'scopes' => ['user.info.basic', 'user.info.stats', 'video.list', 'video.publish'],
        'authorize_url' => 'https://www.tiktok.com/v2/auth/authorize/',
        'token_url' => 'https://open.tiktokapis.com/v2/oauth/token/',
        'posting_stub_mode' => env('TIKTOK_STUB_POSTING', true),
    ],

    'instagram' => [
        'client_id' => env('INSTAGRAM_CLIENT_ID'),
        'client_secret' => env('INSTAGRAM_CLIENT_SECRET'),
        'scopes' => ['instagram_business_basic', 'instagram_business_content_publish'],
        'authorize_url' => 'https://www.instagram.com/oauth/authorize',
        'token_url' => 'https://api.instagram.com/oauth/access_token',
    ],

    'youtube' => [
        'client_id' => env('YOUTUBE_CLIENT_ID'),
        'client_secret' => env('YOUTUBE_CLIENT_SECRET'),
        'scopes' => ['https://www.googleapis.com/auth/youtube.readonly'],
        'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token_url' => 'https://oauth2.googleapis.com/token',
    ],

    'sync' => [
        'enabled' => env('VIEW_SYNC_ENABLED', true),
        'frequency_hours' => (int) env('VIEW_SYNC_FREQUENCY_HOURS', 6),
        // Also renews video covers. TikTok cover links expire after 6 hours, so
        // keep this below 6.
        'stats_frequency_hours' => (int) env('SOCIAL_STATS_SYNC_FREQUENCY_HOURS', 4),
        'token_refresh_buffer_minutes' => (int) env('OAUTH_TOKEN_REFRESH_BUFFER_MINUTES', 60),
        'stub_mode' => env('VIEW_SYNC_STUB_MODE', true),
    ],
];
