<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function makeAdmin(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('admin');

    return $user;
}

function makeRegularUser(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('brand');

    return $user;
}

test('admin can list users', function () {
    $admin = makeAdmin();
    User::factory(5)->create();

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/users/index')
            ->has('users.data')
            ->has('filters')
        );
});

test('non-admin cannot list users', function () {
    $user = makeRegularUser();
    $user->brandProfile()->create([
        'company_name' => 'Test Co',
        'onboarding_completed_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

test('admin can filter users by search', function () {
    $admin = makeAdmin();
    User::factory()->create(['name' => 'Alice Brand', 'email' => 'alice@example.com']);
    User::factory()->create(['name' => 'Bob Smith', 'email' => 'bob@example.com']);

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['search' => 'Alice']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/users/index')
            ->where('users.data.0.name', 'Alice Brand')
            ->where('users.total', 1)
        );
});

test('admin can suspend a user', function () {
    $admin = makeAdmin();
    $target = makeRegularUser();

    $this->actingAs($admin)
        ->patch(route('admin.users.update-status', $target), ['status' => 'suspended'])
        ->assertRedirect();

    expect($target->fresh()->status)->toBe('suspended');
});

test('admin can ban a user', function () {
    $admin = makeAdmin();
    $target = makeRegularUser();

    $this->actingAs($admin)
        ->patch(route('admin.users.update-status', $target), ['status' => 'banned'])
        ->assertRedirect();

    expect($target->fresh()->status)->toBe('banned');
});

test('admin can reactivate a user', function () {
    $admin = makeAdmin();
    $target = User::factory()->create([
        'email_verified_at' => now(),
        'status' => 'suspended',
    ]);
    $target->assignRole('brand');

    $this->actingAs($admin)
        ->patch(route('admin.users.update-status', $target), ['status' => 'active'])
        ->assertRedirect();

    expect($target->fresh()->status)->toBe('active');
});

test('admin cannot change their own status', function () {
    $admin = makeAdmin();

    $this->actingAs($admin)
        ->patch(route('admin.users.update-status', $admin), ['status' => 'suspended'])
        ->assertRedirect();

    // Status should remain unchanged.
    expect($admin->fresh()->status)->toBe('active');
});

test('status update rejects invalid status values', function () {
    $admin = makeAdmin();
    $target = makeRegularUser();

    $this->actingAs($admin)
        ->patch(route('admin.users.update-status', $target), ['status' => 'deleted'])
        ->assertSessionHasErrors('status');
});

test('admin can search users by brand company name and creator display name', function () {
    $admin = makeAdmin();

    $brandUser = makeRegularUser();
    $brandUser->brandProfile()->create([
        'company_name' => 'Acme Skincare',
        'onboarding_completed_at' => now(),
    ]);

    $creatorUser = User::factory()->create(['email_verified_at' => now()]);
    $creatorUser->assignRole('creator');
    $creatorUser->creatorProfile()->create([
        'display_name' => 'Sunny Vlogs',
        'stripe_connect_status' => 'pending',
        'total_earned' => 0,
        'pending_earnings' => 0,
        'onboarding_completed_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['search' => 'Acme Skincare']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('users.total', 1)
            ->where('users.data.0.id', $brandUser->id)
            ->where('users.data.0.profile.brand_name', 'Acme Skincare')
        );

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['search' => 'Sunny Vlogs']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('users.total', 1)
            ->where('users.data.0.id', $creatorUser->id)
            ->where('users.data.0.profile.creator_name', 'Sunny Vlogs')
        );
});

test('admin can filter users by onboarding completion', function () {
    $admin = makeAdmin();

    $onboarded = makeRegularUser();
    $onboarded->brandProfile()->create([
        'company_name' => 'Ready Brand',
        'onboarding_completed_at' => now(),
    ]);

    $incomplete = makeRegularUser();
    $incomplete->brandProfile()->create([
        'company_name' => 'Pending Brand',
        'onboarding_completed_at' => null,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['role' => 'brand', 'onboarding' => 'completed']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('users.total', 1)
            ->where('users.data.0.id', $onboarded->id)
        );

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['role' => 'brand', 'onboarding' => 'incomplete']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('users.total', 1)
            ->where('users.data.0.id', $incomplete->id)
        );
});

test('admin can view full brand details on user show page', function () {
    $admin = makeAdmin();
    $brandUser = makeRegularUser();
    $brand = $brandUser->brandProfile()->create([
        'company_name' => 'Glow Labs',
        'website' => 'https://glowlabs.test',
        'is_agency' => true,
        'onboarding_completed_at' => now(),
    ]);
    $brand->campaigns()->create([
        'type' => 'contest',
        'title' => 'Summer Launch',
        'brief' => 'Create a short product demo.',
        'status' => 'active',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.users.show', $brandUser))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/users/show')
            ->where('user.id', $brandUser->id)
            ->where('brand.company_name', 'Glow Labs')
            ->where('brand.is_agency', true)
            ->where('brand.stats.total_campaigns', 1)
            ->where('brand.stats.active_campaigns', 1)
            ->where('brand.recent_campaigns.0.title', 'Summer Launch')
            ->where('creator', null)
        );
});

test('admin can view full creator details and queue a social account sync', function () {
    \Illuminate\Support\Facades\Queue::fake();

    $admin = makeAdmin();
    $creatorUser = User::factory()->create(['email_verified_at' => now()]);
    $creatorUser->assignRole('creator');
    $creatorUser->creatorProfile()->create([
        'display_name' => 'Maya Creates',
        'stripe_connect_id' => 'acct_123',
        'stripe_connect_status' => 'active',
        'total_earned' => 450,
        'pending_earnings' => 75,
        'onboarding_completed_at' => now(),
    ]);

    $platform = \App\Models\Platform::firstOrCreate(
        ['slug' => 'tiktok'],
        ['name' => 'TikTok', 'is_active' => true, 'sort_order' => 1],
    );
    $account = \App\Models\SocialAccount::create([
        'user_id' => $creatorUser->id,
        'platform_id' => $platform->id,
        'handle' => 'mayacreates',
        'platform_user_id' => 'tt_123',
        'oauth_token' => 'secret_token',
        'follower_count' => 12500,
        'avg_views' => 4200,
        'verified' => true,
        'token_expires_at' => now()->addDays(2),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.users.show', $creatorUser))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/users/show')
            ->where('creator.display_name', 'Maya Creates')
            ->where('creator.stripe_connect_status', 'active')
            ->where('creator.social_accounts.0.handle', 'mayacreates')
            ->where('creator.social_accounts.0.token_status', 'healthy')
            ->missing('creator.social_accounts.0.oauth_token')
        );

    $this->actingAs($admin)
        ->post(route('admin.users.sync-social', [$creatorUser, $account]))
        ->assertRedirect();

    \Illuminate\Support\Facades\Queue::assertPushed(
        \App\Jobs\SyncSocialAccountStatsJob::class,
        fn ($job) => $job->socialAccountId === $account->id,
    );

    // A social account belonging to another user cannot be synced under a different user route.
    $otherUser = makeRegularUser();
    $this->actingAs($admin)
        ->post(route('admin.users.sync-social', [$otherUser, $account]))
        ->assertNotFound();
});

test('admin can manually verify an unverified user email', function () {
    $admin = makeAdmin();
    $unverified = User::factory()->unverified()->create();
    $unverified->assignRole('brand');

    expect($unverified->email_verified_at)->toBeNull();

    $this->actingAs($admin)
        ->post(route('admin.users.verify-email', $unverified))
        ->assertRedirect();

    expect($unverified->fresh()->email_verified_at)->not->toBeNull();
});
