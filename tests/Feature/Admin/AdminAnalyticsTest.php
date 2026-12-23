<?php

declare(strict_types=1);

use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Industry;
use App\Models\Payout;
use App\Models\SubscriptionStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('non-admin users cannot access admin analytics', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('brand');

    $this->actingAs($user)
        ->get(route('analytics.admin'))
        ->assertForbidden();
});

test('admin analytics runs on sqlite, includes commission owed, and excludes reimbursements from gmv', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('admin');

    $brandUser = User::factory()->create(['email_verified_at' => now()]);
    $brandUser->assignRole('brand');
    $industry = Industry::firstOrCreate(
        ['slug' => 'beauty'],
        ['name' => 'Beauty', 'is_active' => true, 'sort_order' => 1],
    );
    $brand = BrandProfile::create([
        'user_id' => $brandUser->id,
        'company_name' => 'Glow Co',
        'industry_id' => $industry->id,
        'onboarding_completed_at' => now(),
    ]);

    $creatorUser = User::factory()->create(['email_verified_at' => now()]);
    $creatorUser->assignRole('creator');
    $creator = CreatorProfile::create([
        'user_id' => $creatorUser->id,
        'display_name' => 'Creator One',
        'stripe_connect_status' => 'active',
        'total_earned' => 0,
        'pending_earnings' => 0,
        'onboarding_completed_at' => now(),
    ]);

    $campaign = Campaign::create([
        'brand_profile_id' => $brand->id,
        'type' => 'contest',
        'title' => 'Glow Contest',
        'brief' => '<p>Brief</p>',
        'requirements' => [],
        'required_hashtags' => [],
        'target_regions' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'active',
        'published_at' => now(),
    ]);

    $entry = Entry::create([
        'campaign_id' => $campaign->id,
        'creator_profile_id' => $creator->id,
        'type' => 'contest',
        'status' => 'won',
        'tags' => [],
    ]);

    // Paid contest prize ($200 GMV, $30 commission)
    Payout::create([
        'entry_id' => $entry->id,
        'creator_profile_id' => $creator->id,
        'campaign_id' => $campaign->id,
        'gross_amount' => '200.00',
        'platform_fee' => '30.00',
        'net_amount' => '170.00',
        'payout_type' => 'contest_prize',
        'status' => 'paid',
        'paid_at' => now(),
        'retry_count' => 0,
    ]);

    // Pending payout with $12 commission still owed
    Payout::create([
        'entry_id' => $entry->id,
        'creator_profile_id' => $creator->id,
        'campaign_id' => $campaign->id,
        'gross_amount' => '80.00',
        'platform_fee' => '12.00',
        'net_amount' => '68.00',
        'payout_type' => 'contest_runner_up',
        'status' => 'pending',
        'paid_at' => null,
        'retry_count' => 0,
    ]);

    // Product reimbursement — excluded from both total_gmv and gmv_by_month
    Payout::create([
        'entry_id' => $entry->id,
        'creator_profile_id' => $creator->id,
        'campaign_id' => $campaign->id,
        'gross_amount' => '55.00',
        'platform_fee' => '0.00',
        'net_amount' => '55.00',
        'payout_type' => Payout::TYPE_PRODUCT_REIMBURSEMENT,
        'status' => 'paid',
        'paid_at' => now(),
        'retry_count' => 0,
    ]);

    SubscriptionStatus::create([
        'user_id' => $brandUser->id,
        'role' => 'brand',
        'plan_key' => 'growth',
        'stripe_status' => 'active',
        'synced_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('analytics.admin'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics/admin')
            ->where('summary.total_gmv', 200)
            ->where('summary.total_commission', 30)
            ->where('summary.commission_owed', 12)
            ->where('summary.estimated_mrr', 149)
            ->where('gmv_by_month.0.gmv', 200)
            ->where('gmv_by_month.0.revenue', 30)
            ->has('user_growth')
            ->has('subscription_growth')
        );
});
