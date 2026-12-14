<?php

declare(strict_types=1);

use App\Models\BrandProfile;
use App\Models\CreatorHighlight;
use App\Models\CreatorProfile;
use App\Models\CreatorVideo;
use App\Models\Platform;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Creators\FeaturedVideoService;
use App\Services\Social\SocialAccountService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    config(['social_oauth.sync.stub_mode' => true]);
});

function highlightCreator(string $name = 'Highlight Creator'): CreatorProfile
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('creator');

    return CreatorProfile::create([
        'user_id' => $user->id,
        'display_name' => $name,
        'stripe_connect_status' => 'pending',
        'total_earned' => 0,
        'pending_earnings' => 0,
        'onboarding_completed_at' => now(),
    ]);
}

function highlightAccount(CreatorProfile $creator, string $slug = 'tiktok'): SocialAccount
{
    $platform = Platform::firstOrCreate(
        ['slug' => $slug],
        ['name' => ucfirst($slug), 'is_active' => true, 'sort_order' => 1],
    );

    return SocialAccount::create([
        'user_id' => $creator->user_id,
        'platform_id' => $platform->id,
        'handle' => "{$slug}_handle",
        'platform_user_id' => "{$slug}_{$creator->id}",
        'oauth_token' => 'token',
        'follower_count' => 1000,
        'verified' => true,
    ]);
}

/** Sync the stub videos for an account and return their ids, most viewed first. */
function highlightVideoIds(SocialAccount $account): array
{
    app(SocialAccountService::class)->syncVideos($account);

    return CreatorVideo::where('social_account_id', $account->id)
        ->orderByDesc('view_count')
        ->pluck('id')
        ->all();
}

/** @param  list<string>  $ids */
function saveHighlights(CreatorProfile $creator, array $ids): TestResponse
{
    return test()->actingAs($creator->user)
        ->from(route('settings.highlights.edit'))
        ->put(route('settings.highlights.update'), [
            'highlights' => array_map(fn (string $id) => ['source' => 'platform', 'source_id' => $id], $ids),
        ]);
}

it('shows the creator their TikTok videos to pick from', function () {
    $creator = highlightCreator();
    $ids = highlightVideoIds(highlightAccount($creator));

    $this->actingAs($creator->user)
        ->get(route('settings.highlights.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/highlights')
            ->where('hasTikTokConnected', true)
            ->where('maxHighlights', CreatorHighlight::MAX_HIGHLIGHTS)
            ->has('videos', count($ids))
            ->where('selected', []));
});

it('saves highlights in the chosen order and leads the featured reel with them', function () {
    $creator = highlightCreator();
    $ids = highlightVideoIds(highlightAccount($creator));
    // Least viewed first, so the order can only come from the creator's pick.
    $picked = array_reverse(array_slice($ids, -3));

    saveHighlights($creator, $picked)->assertRedirect()->assertSessionHas('success');

    expect($creator->highlights()->pluck('source_id')->all())->toBe($picked);

    $reel = app(FeaturedVideoService::class)->forCreators([$creator->fresh()])[$creator->id];

    expect(array_column(array_slice($reel, 0, 3), 'source_id'))->toBe($picked);

    $this->actingAs($creator->user)
        ->get(route('settings.highlights.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selected.0.source_id', $picked[0])
            ->where('selected.2.source_id', $picked[2]));
});

it('ignores videos that belong to another creator', function () {
    $creator = highlightCreator();
    highlightVideoIds(highlightAccount($creator));

    $other = highlightCreator('Other Creator');
    $otherIds = highlightVideoIds(highlightAccount($other));

    saveHighlights($creator, [$otherIds[0]])->assertRedirect();

    expect($creator->highlights()->count())->toBe(0);
});

it('only lets creators pin TikTok videos', function () {
    $creator = highlightCreator();
    $instagramIds = highlightVideoIds(highlightAccount($creator, 'instagram'));

    saveHighlights($creator, [$instagramIds[0]])->assertRedirect();

    expect($creator->highlights()->count())->toBe(0);
});

it('caps highlights at the maximum', function () {
    $creator = highlightCreator();
    $ids = highlightVideoIds(highlightAccount($creator));
    $tooMany = array_merge($ids, ['extra_1', 'extra_2']);

    expect(count($tooMany))->toBeGreaterThan(CreatorHighlight::MAX_HIGHLIGHTS);

    saveHighlights($creator, $tooMany)->assertSessionHasErrors('highlights');

    expect($creator->highlights()->count())->toBe(0);
});

it('resets to automatic highlights when saved empty', function () {
    $creator = highlightCreator();
    $ids = highlightVideoIds(highlightAccount($creator));

    saveHighlights($creator, array_slice($ids, 0, 2));
    expect($creator->highlights()->count())->toBe(2);

    saveHighlights($creator, [])->assertRedirect()->assertSessionHas('success');

    expect($creator->highlights()->count())->toBe(0);
});

it('keeps pinned videos when they drop out of the recent sync batch', function () {
    $creator = highlightCreator();
    $account = highlightAccount($creator);
    highlightVideoIds($account);

    // Two older videos the platform no longer returns among the most recent.
    $old = fn (string $platformId) => CreatorVideo::create([
        'social_account_id' => $account->id,
        'platform_id' => $account->platform_id,
        'platform_video_id' => $platformId,
        'title' => 'Old video',
        'view_count' => 900_000,
        'posted_at' => now()->subYear(),
        'synced_at' => now()->subYear(),
    ]);
    $pinned = $old('old_pinned');
    $unpinned = $old('old_unpinned');

    saveHighlights($creator, [$pinned->id]);

    app(SocialAccountService::class)->syncVideos($account);

    expect(CreatorVideo::find($pinned->id))->not->toBeNull()
        ->and(CreatorVideo::find($unpinned->id))->toBeNull();

    $reel = app(FeaturedVideoService::class)->forCreators([$creator->fresh()])[$creator->id];

    expect($reel[0]['source_id'])->toBe($pinned->id);
});

it('keeps highlights settings away from brands', function () {
    $brand = User::factory()->create(['email_verified_at' => now()]);
    $brand->assignRole('brand');
    BrandProfile::create([
        'user_id' => $brand->id,
        'company_name' => 'Brand Co',
        'onboarding_completed_at' => now(),
    ]);

    $this->actingAs($brand)->get(route('settings.highlights.edit'))->assertForbidden();
});
