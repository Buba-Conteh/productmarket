<?php

declare(strict_types=1);

use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Platform;
use App\Models\User;
use App\Services\EntryService;
use App\Services\PayoutService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
});

function ownershipBrand(string $company = 'Owner Co'): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('brand');

    BrandProfile::create([
        'user_id' => $user->id,
        'company_name' => $company,
        'onboarding_completed_at' => now(),
    ]);

    return $user;
}

function ownershipCreator(): CreatorProfile
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('creator');

    return CreatorProfile::create([
        'user_id' => $user->id,
        'display_name' => 'Video Maker',
        'stripe_connect_status' => 'pending',
        'total_earned' => 0,
        'pending_earnings' => 0,
        'onboarding_completed_at' => now(),
    ]);
}

function ownershipCampaign(User $brand, bool $adUsageRights = true): Campaign
{
    return Campaign::create([
        'brand_profile_id' => $brand->brandProfile->id,
        'type' => 'ripple',
        'title' => 'Ad Rights Ripple',
        'brief' => '<p>Brief</p>',
        'requirements' => [],
        'required_hashtags' => [],
        'target_regions' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'active',
        'published_at' => now(),
        'ad_usage_rights' => $adUsageRights,
    ]);
}

function ownershipEntry(Campaign $campaign, CreatorProfile $creator, bool $accepted = true): Entry
{
    Storage::disk('public')->put('entries/videos/clip.mp4', 'video-bytes');

    return Entry::create([
        'campaign_id' => $campaign->id,
        'creator_profile_id' => $creator->id,
        'type' => $campaign->type,
        'video_url' => 'entries/videos/clip.mp4',
        'tags' => [],
        'requirements_acknowledged' => true,
        'usage_rights_accepted_at' => $accepted ? now() : null,
        'status' => 'approved',
        'submitted_at' => now(),
    ]);
}

// ── Creator consent ──────────────────────────────────────────────────────

it('requires creators to accept ad usage rights before submitting', function () {
    $campaign = ownershipCampaign(ownershipBrand());
    $creator = ownershipCreator();
    $platform = Platform::firstOrCreate(['slug' => 'tiktok'], ['name' => 'TikTok', 'is_active' => true, 'sort_order' => 1]);

    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), [
            'save_draft' => '0',
            'requirements_acknowledged' => '1',
            'usage_rights_accepted' => '0',
            'platform_ids' => [$platform->id],
        ])
        ->assertSessionHasErrors('usage_rights_accepted');
});

it('does not ask for consent on campaigns without ad usage rights', function () {
    $campaign = ownershipCampaign(ownershipBrand(), adUsageRights: false);
    $creator = ownershipCreator();
    $platform = Platform::firstOrCreate(['slug' => 'tiktok'], ['name' => 'TikTok', 'is_active' => true, 'sort_order' => 1]);

    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), [
            'save_draft' => '0',
            'requirements_acknowledged' => '1',
            'platform_ids' => [$platform->id],
        ])
        ->assertSessionDoesntHaveErrors('usage_rights_accepted');
});

it('records consent when the creator accepts', function () {
    $campaign = ownershipCampaign(ownershipBrand());
    $creator = ownershipCreator();

    $entry = app(EntryService::class)->saveDraft($creator, $campaign, [
        'requirements_acknowledged' => true,
        'usage_rights_accepted' => true,
    ]);

    expect($entry->fresh()->usage_rights_accepted_at)->not->toBeNull();
});

// ── Ownership transfer on payout ─────────────────────────────────────────

it('transfers ownership to the brand when the creator is paid', function () {
    $entry = ownershipEntry(ownershipCampaign(ownershipBrand()), ownershipCreator());

    app(PayoutService::class)->createPayout($entry, 'ripple_initial_fee', '100.00');

    expect($entry->fresh()->rights_transferred_at)->not->toBeNull()
        ->and($entry->fresh()->isOwnedByBrand())->toBeTrue();
});

it('does not transfer ownership without creator consent', function () {
    $entry = ownershipEntry(ownershipCampaign(ownershipBrand()), ownershipCreator(), accepted: false);

    app(PayoutService::class)->createPayout($entry, 'ripple_initial_fee', '100.00');

    expect($entry->fresh()->rights_transferred_at)->toBeNull();
});

// ── Download + content library ───────────────────────────────────────────

it('lets the owning brand download the video', function () {
    $brand = ownershipBrand();
    $entry = ownershipEntry(ownershipCampaign($brand), ownershipCreator());
    $entry->update(['rights_transferred_at' => now()]);

    $this->actingAs($brand)
        ->get(route('brand.content-library.download', $entry))
        ->assertOk()
        ->assertDownload();
});

it('blocks downloads before ownership transfers', function () {
    $brand = ownershipBrand();
    $entry = ownershipEntry(ownershipCampaign($brand), ownershipCreator());

    $this->actingAs($brand)
        ->get(route('brand.content-library.download', $entry))
        ->assertForbidden();
});

it('blocks other brands from downloading an owned video', function () {
    $entry = ownershipEntry(ownershipCampaign(ownershipBrand()), ownershipCreator());
    $entry->update(['rights_transferred_at' => now()]);

    $this->actingAs(ownershipBrand('Other Co'))
        ->get(route('brand.content-library.download', $entry))
        ->assertForbidden();
});

it('lists only the brand’s owned videos in the content library', function () {
    $brand = ownershipBrand();
    $campaign = ownershipCampaign($brand);

    $owned = ownershipEntry($campaign, ownershipCreator());
    $owned->update(['rights_transferred_at' => now()]);
    ownershipEntry($campaign, ownershipCreator()); // accepted but not paid yet

    $otherOwned = ownershipEntry(ownershipCampaign(ownershipBrand('Other Co')), ownershipCreator());
    $otherOwned->update(['rights_transferred_at' => now()]);

    $this->actingAs($brand)
        ->get(route('brand.content-library.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('brand/content-library/index')
            ->has('videos.data', 1)
            ->where('videos.data.0.id', $owned->id)
        );
});

it('leaves campaigns without a downloadable video out of the library filter', function () {
    $brand = ownershipBrand();

    $withVideo = ownershipCampaign($brand);
    ownershipEntry($withVideo, ownershipCreator())->update(['rights_transferred_at' => now()]);

    $withoutVideo = ownershipCampaign($brand);
    ownershipEntry($withoutVideo, ownershipCreator())->update([
        'rights_transferred_at' => now(),
        'video_url' => null,
    ]);

    $this->actingAs($brand)
        ->get(route('brand.content-library.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('campaigns', 1)
            ->where('campaigns.0.id', $withVideo->id)
        );
});
