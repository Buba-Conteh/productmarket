<?php

declare(strict_types=1);

use App\Models\CreatorHighlight;
use App\Models\CreatorProfile;
use App\Models\CreatorVideo;
use App\Models\Platform;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Social\SocialAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['social_oauth.sync.stub_mode' => false]);
    Http::preventStrayRequests();
});

function tiktokAccountWithPinnedVideo(): array
{
    $user = User::factory()->create();
    $creator = CreatorProfile::create([
        'user_id' => $user->id,
        'display_name' => 'TikTok Creator',
        'stripe_connect_status' => 'pending',
        'total_earned' => 0,
        'pending_earnings' => 0,
    ]);
    $platform = Platform::firstOrCreate(
        ['slug' => 'tiktok'],
        ['name' => 'TikTok', 'is_active' => true, 'sort_order' => 1],
    );
    $account = SocialAccount::create([
        'user_id' => $user->id,
        'platform_id' => $platform->id,
        'handle' => 'creator',
        'platform_user_id' => 'open_id',
        'oauth_token' => 'token',
        'follower_count' => 1000,
        'verified' => true,
    ]);

    foreach (['111', '222'] as $platformVideoId) {
        $videos[] = CreatorVideo::create([
            'social_account_id' => $account->id,
            'platform_id' => $platform->id,
            'platform_video_id' => $platformVideoId,
            'thumbnail_url' => 'https://cdn.example.test/expired.jpg',
            'synced_at' => now()->subDay(),
        ]);
    }

    CreatorHighlight::create([
        'creator_profile_id' => $creator->id,
        'source' => CreatorHighlight::SOURCE_PLATFORM,
        'source_id' => $videos[0]->id,
        'position' => 0,
    ]);

    return [$account, ...$videos];
}

function tiktokVideos(array $ids, string $cover): array
{
    return [
        'data' => ['videos' => array_map(fn (string $id): array => [
            'id' => $id,
            'cover_image_url' => $cover,
            'view_count' => 50,
        ], $ids)],
        'error' => ['code' => 'ok', 'message' => ''],
    ];
}

it('renews the cover of recent videos and of pinned videos too old for the recent batch', function () {
    [$account, $pinned, $recent] = tiktokAccountWithPinnedVideo();

    Http::fake([
        '*/v2/video/list/*' => Http::response(tiktokVideos(['222'], 'https://cdn.example.test/recent.jpg')),
        '*/v2/video/query/*' => Http::response(tiktokVideos(['111'], 'https://cdn.example.test/pinned.jpg')),
    ]);

    expect(app(SocialAccountService::class)->syncVideos($account))->toBe(1)
        ->and($recent->fresh()->thumbnail_url)->toBe('https://cdn.example.test/recent.jpg')
        ->and($pinned->fresh()->thumbnail_url)->toBe('https://cdn.example.test/pinned.jpg');

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/video/query/')
        && $request['filters']['video_ids'] === ['111']);
});

it('keeps stored videos when TikTok refuses the request', function (int $status) {
    [$account] = tiktokAccountWithPinnedVideo();

    Http::fake(['*' => Http::response(
        ['error' => ['code' => 'access_token_invalid', 'message' => 'The access token is invalid.']],
        $status,
    )]);

    expect(app(SocialAccountService::class)->syncVideos($account))->toBeNull()
        ->and(CreatorVideo::where('social_account_id', $account->id)->count())->toBe(2);
})->with([401, 200]);

it('keeps the recent sync when renewing pinned videos fails', function () {
    [$account, $pinned, $recent] = tiktokAccountWithPinnedVideo();

    Http::fake([
        '*/v2/video/list/*' => Http::response(tiktokVideos(['222'], 'https://cdn.example.test/recent.jpg')),
        '*/v2/video/query/*' => Http::response([], 500),
    ]);

    expect(app(SocialAccountService::class)->syncVideos($account))->toBe(1)
        ->and($recent->fresh()->thumbnail_url)->toBe('https://cdn.example.test/recent.jpg')
        ->and($pinned->fresh())->not->toBeNull();
});
