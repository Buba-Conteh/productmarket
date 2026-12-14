<?php

declare(strict_types=1);

use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CampaignContestDetail;
use App\Models\CreatorProfile;
use App\Models\EscrowTransaction;
use App\Models\User;
use App\Services\BillingService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeStripe;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    // The billing page loads live plan prices; never reach Stripe. Unknown
    // prices make the page fall back to the configured ones.
    FakeStripe::install()->replyAlways('/v1/prices', ['error' => [
        'type' => 'invalid_request_error',
        'message' => 'No such price',
    ]], 404);
});

afterEach(fn () => FakeStripe::uninstall());

function quickWinsCreator(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('creator');

    CreatorProfile::create([
        'user_id' => $user->id,
        'display_name' => 'Quick Win Creator',
        'stripe_connect_status' => 'pending',
        'total_earned' => 0,
        'pending_earnings' => 0,
        'onboarding_completed_at' => now(),
    ]);

    return $user;
}

function quickWinsFundedContest(): Campaign
{
    $brand = User::factory()->create(['email_verified_at' => now()]);
    $brand->assignRole('brand');

    $profile = BrandProfile::create([
        'user_id' => $brand->id,
        'company_name' => 'Escrow Co',
        'onboarding_completed_at' => now(),
    ]);

    $campaign = Campaign::create([
        'brand_profile_id' => $profile->id,
        'type' => 'contest',
        'title' => 'Funded Contest',
        'brief' => '<p>Brief</p>',
        'requirements' => [],
        'required_hashtags' => [],
        'target_regions' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'active',
        'published_at' => now(),
    ]);

    CampaignContestDetail::create([
        'campaign_id' => $campaign->id,
        'prize_amount' => 1000,
    ]);

    EscrowTransaction::create([
        'campaign_id' => $campaign->id,
        'brand_profile_id' => $profile->id,
        'total_held' => 1000,
        'total_released' => 0,
        'total_refunded' => 0,
        'stripe_payment_intent_id' => 'pi_secret_should_not_leak',
        'status' => 'held',
        'held_at' => now(),
    ]);

    return $campaign;
}

// ── Free tier cap removed ────────────────────────────────────────────────

it('gives free creators unlimited entries', function () {
    $creator = quickWinsCreator();
    $billing = app(BillingService::class);

    expect($billing->creatorPlanKey($creator))->toBe('free')
        ->and($billing->creatorMonthlyEntryLimit($creator))->toBeNull()
        ->and($billing->creatorCanSubmitEntry($creator))->toBeTrue();
});

// ── CREATOR_SUBSCRIPTIONS_ENABLED switch ─────────────────────────────────

it('gives every creator pro access when creator subscriptions are off', function () {
    config(['billing.creator_subscriptions_enabled' => false]);
    // Even if someone re-adds a free-tier cap, the switch overrides it.
    config(['billing.creator_plans.free.entry_limit' => 2]);

    $creator = quickWinsCreator();
    $billing = app(BillingService::class);

    expect($billing->creatorHasProAccess($creator))->toBeTrue()
        ->and($billing->creatorMonthlyEntryLimit($creator))->toBeNull();
});

it('still applies a free-tier cap when subscriptions are on', function () {
    config(['billing.creator_plans.free.entry_limit' => 2]);

    $creator = quickWinsCreator();

    expect(app(BillingService::class)->creatorMonthlyEntryLimit($creator))->toBe(2);
});

it('blocks creator pro checkout when subscriptions are off', function () {
    config(['billing.creator_subscriptions_enabled' => false]);

    $this->actingAs(quickWinsCreator())
        ->post(route('billing.creator.checkout'), ['interval' => 'monthly'])
        ->assertRedirect(route('billing.creator.index'))
        ->assertSessionHas('success');
});

it('shows creators as pro on the billing page when subscriptions are off', function () {
    config(['billing.creator_subscriptions_enabled' => false]);

    $this->actingAs(quickWinsCreator())
        ->get(route('billing.creator.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/billing/creator')
            ->where('subscriptionsEnabled', false)
            ->where('auth.billing.plan', 'pro')
        );
});

// ── Escrow badge + net pay data for creators ─────────────────────────────

it('sends pay details and escrow status, but no stripe ids, to the discovery feed', function () {
    $campaign = quickWinsFundedContest();

    $this->actingAs(quickWinsCreator())
        ->get(route('campaigns.creator.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaigns/creator/index')
            ->where('campaigns.data.0.id', $campaign->id)
            ->where('campaigns.data.0.contest_details.prize_amount', '1000.00')
            ->where('campaigns.data.0.escrow_transaction.status', 'held')
            ->missing('campaigns.data.0.escrow_transaction.stripe_payment_intent_id')
            ->missing('campaigns.data.0.escrow_transaction.total_held')
        );
});

it('hides stripe ids from the escrow on the creator campaign page', function () {
    $campaign = quickWinsFundedContest();

    $this->actingAs(quickWinsCreator())
        ->get(route('campaigns.creator.show', $campaign))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaigns/creator/show')
            ->where('campaign.escrow_transaction.status', 'held')
            ->missing('campaign.escrow_transaction.stripe_payment_intent_id')
        );
});
