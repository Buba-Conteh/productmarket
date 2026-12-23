<?php

declare(strict_types=1);

use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Industry;
use App\Models\Payout;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeStripe;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Cache::flush();
    config(['cashier.secret' => 'sk_test_platform_earnings']);
    $this->stripe = FakeStripe::install();
});

afterEach(function () {
    FakeStripe::uninstall();
});

function earningsAdmin(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('admin');

    return $user;
}

function earningsCreator(string $displayName = 'Ada Creator', ?string $email = null): CreatorProfile
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
        ...($email ? ['email' => $email] : []),
    ]);
    $user->assignRole('creator');

    return CreatorProfile::create([
        'user_id' => $user->id,
        'display_name' => $displayName,
        'stripe_connect_status' => 'active',
        'total_earned' => 0,
        'pending_earnings' => 0,
        'onboarding_completed_at' => now(),
    ]);
}

function earningsCampaign(string $title = 'Launch Campaign', string $type = 'contest'): Campaign
{
    $brandUser = User::factory()->create(['email_verified_at' => now()]);
    $brandUser->assignRole('brand');
    $industry = Industry::firstOrCreate(
        ['slug' => 'tech'],
        ['name' => 'Tech', 'is_active' => true, 'sort_order' => 1],
    );

    $brand = BrandProfile::create([
        'user_id' => $brandUser->id,
        'company_name' => 'Acme Brand',
        'industry_id' => $industry->id,
        'onboarding_completed_at' => now(),
    ]);

    return Campaign::create([
        'brand_profile_id' => $brand->id,
        'type' => $type,
        'title' => $title,
        'brief' => '<p>Brief</p>',
        'requirements' => [],
        'required_hashtags' => [],
        'target_regions' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'completed',
        'published_at' => now(),
    ]);
}

function earningsPayout(CreatorProfile $creator, ?Campaign $campaign = null, array $attributes = []): Payout
{
    $entry = null;
    if ($campaign !== null) {
        $entry = Entry::firstOrCreate(
            [
                'campaign_id' => $campaign->id,
                'creator_profile_id' => $creator->id,
            ],
            [
                'type' => $campaign->type,
                'status' => 'won',
                'tags' => [],
            ],
        );
    }

    return Payout::create([
        'entry_id' => $entry?->id,
        'creator_profile_id' => $creator->id,
        'campaign_id' => $campaign?->id,
        'gross_amount' => '100.00',
        'platform_fee' => '15.00',
        'net_amount' => '85.00',
        'payout_type' => 'contest_prize',
        'status' => 'paid',
        'paid_at' => now(),
        'retry_count' => 0,
        ...$attributes,
    ]);
}

test('guests and non-admin users cannot access platform earnings', function () {
    $this->get(route('admin.earnings.index'))
        ->assertRedirect(route('login'));

    $creator = earningsCreator();
    $this->actingAs($creator->user)
        ->get(route('admin.earnings.index'))
        ->assertForbidden();

    $this->actingAs($creator->user)
        ->post(route('admin.earnings.refresh'))
        ->assertForbidden();
});

test('admin sees summary metrics, monthly chart, live stripe balance, and payout fee ledger', function () {
    $admin = earningsAdmin();
    $creator = earningsCreator('Maya Viral', 'maya@example.com');
    $campaign = earningsCampaign('Summer Drop', 'contest');

    $thisMonthPaidAt = now()->startOfMonth()->addDays(2);
    $lastMonthPaidAt = now()->startOfMonth()->subMonth()->addDays(3);

    // Paid commission payouts ($15 + $30 = $45)
    earningsPayout($creator, $campaign, [
        'gross_amount' => '100.00',
        'platform_fee' => '15.00',
        'net_amount' => '85.00',
        'status' => 'paid',
        'paid_at' => $thisMonthPaidAt,
    ]);
    earningsPayout($creator, $campaign, [
        'gross_amount' => '200.00',
        'platform_fee' => '30.00',
        'net_amount' => '170.00',
        'status' => 'paid',
        'paid_at' => $lastMonthPaidAt,
    ]);

    // Unpaid commission payouts (still owed: $22.50 + $10.00 = $32.50)
    earningsPayout($creator, $campaign, [
        'gross_amount' => '150.00',
        'platform_fee' => '22.50',
        'net_amount' => '127.50',
        'status' => 'pending',
        'paid_at' => null,
    ]);
    earningsPayout($creator, $campaign, [
        'gross_amount' => '100.00',
        'platform_fee' => '10.00',
        'net_amount' => '90.00',
        'status' => 'failed',
        'paid_at' => null,
    ]);

    // Referral bonuses (platform cost: $25 paid, $10 pending) — must NOT appear in fee ledger
    earningsPayout($creator, null, [
        'gross_amount' => '25.00',
        'platform_fee' => '0.00',
        'net_amount' => '25.00',
        'payout_type' => 'referral_bonus',
        'status' => 'paid',
        'paid_at' => $thisMonthPaidAt,
    ]);
    earningsPayout($creator, null, [
        'gross_amount' => '10.00',
        'platform_fee' => '0.00',
        'net_amount' => '10.00',
        'payout_type' => 'referral_bonus',
        'status' => 'pending',
        'paid_at' => null,
    ]);

    // Product reimbursement (zero fee) — must NOT appear in fee ledger
    earningsPayout($creator, $campaign, [
        'gross_amount' => '40.00',
        'platform_fee' => '0.00',
        'net_amount' => '40.00',
        'payout_type' => Payout::TYPE_PRODUCT_REIMBURSEMENT,
        'status' => 'paid',
        'paid_at' => $thisMonthPaidAt,
    ]);

    // Fake Stripe live balance ($4,854.70 available, $620.15 pending)
    $this->stripe->replyAlways('/v1/balance', [
        'object' => 'balance',
        'available' => [
            ['amount' => 485470, 'currency' => 'usd'],
            ['amount' => 5000, 'currency' => 'eur'],
        ],
        'pending' => [
            ['amount' => 62015, 'currency' => 'usd'],
        ],
    ]);

    // Fake Stripe paid invoices:
    // - $149.00 subscription this month (with $9.00 post-payment credit note => $140.00 net)
    // - $49.00 subscription last month
    // - $500.00 manual (non-subscription) invoice — ignored
    $this->stripe->replyAlways('/v1/invoices', [
        'object' => 'list',
        'has_more' => false,
        'data' => [
            [
                'id' => 'in_sub_1',
                'object' => 'invoice',
                'status' => 'paid',
                'currency' => 'usd',
                'amount_paid' => 14900,
                'post_payment_credit_notes_amount' => 900,
                'billing_reason' => 'subscription_cycle',
                'created' => $thisMonthPaidAt->timestamp,
                'status_transitions' => ['paid_at' => $thisMonthPaidAt->timestamp],
            ],
            [
                'id' => 'in_sub_2',
                'object' => 'invoice',
                'status' => 'paid',
                'currency' => 'usd',
                'amount_paid' => 4900,
                'post_payment_credit_notes_amount' => 0,
                'billing_reason' => 'subscription_create',
                'created' => $lastMonthPaidAt->timestamp,
                'status_transitions' => ['paid_at' => $lastMonthPaidAt->timestamp],
            ],
            [
                'id' => 'in_manual_ignored',
                'object' => 'invoice',
                'status' => 'paid',
                'currency' => 'usd',
                'amount_paid' => 50000,
                'billing_reason' => 'manual',
                'created' => $thisMonthPaidAt->timestamp,
                'status_transitions' => ['paid_at' => $thisMonthPaidAt->timestamp],
            ],
        ],
    ]);

    $response = $this->actingAs($admin)->get(route('admin.earnings.index'));

    // Total earned = $45 commission paid + $189 subscriptions = $234
    // Net earnings = $234 - $25 referral bonus paid = $209
    $response->assertOk()->assertInertia(fn ($page) => $page
        ->component('admin/earnings/index')
        ->where('summary.commission_paid', 45)
        ->where('summary.commission_owed', 32.5)
        ->where('summary.subscription_revenue', 189)
        ->where('summary.subscription_invoice_count', 2)
        ->where('summary.subscriptions_available', true)
        ->where('summary.total_earned', 234)
        ->where('summary.referral_bonuses_paid', 25)
        ->where('summary.referral_bonuses_pending', 10)
        ->where('summary.net_earnings', 209)
        ->where('stripe_balance.available', true)
        ->where('stripe_balance.usd_available', 4854.7)
        ->where('stripe_balance.usd_pending', 620.15)
        ->has('earnings_by_month', 12)
        ->where('earnings_by_month.11.commission', 15)
        ->where('earnings_by_month.11.subscriptions', 140)
        ->where('earnings_by_month.10.commission', 30)
        ->where('earnings_by_month.10.subscriptions', 49)
        ->has('ledger.data', 4)
    );
});

test('ledger filters by status, date range, and search query', function () {
    $admin = earningsAdmin();
    $alice = earningsCreator('Alice Sparks', 'alice@example.com');
    $bob = earningsCreator('Bob Studio', 'bob@example.com');
    $alpha = earningsCampaign('Alpha Launch', 'contest');
    $beta = earningsCampaign('Beta Ripple', 'ripple');

    $this->stripe->replyAlways('/v1/balance', ['object' => 'balance', 'available' => [], 'pending' => []]);
    $this->stripe->replyAlways('/v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => []]);

    earningsPayout($alice, $alpha, [
        'platform_fee' => '20.00',
        'status' => 'paid',
        'paid_at' => now()->subDays(5),
    ]);
    earningsPayout($bob, $beta, [
        'platform_fee' => '35.00',
        'status' => 'pending',
        'paid_at' => null,
        'created_at' => now()->subDays(2),
    ]);
    earningsPayout($alice, $beta, [
        'platform_fee' => '50.00',
        'status' => 'paid',
        'paid_at' => now()->subDays(120),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.earnings.index', ['status' => 'owed']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.status', 'owed')
            ->has('ledger.data', 1)
            ->where('ledger.data.0.creator_name', 'Bob Studio')
        );

    $this->actingAs($admin)
        ->get(route('admin.earnings.index', ['status' => 'paid', 'range' => '30d']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('ledger.data', 1)
            ->where('ledger.data.0.campaign_title', 'Alpha Launch')
        );

    $this->actingAs($admin)
        ->get(route('admin.earnings.index', ['search' => 'bob@example.com']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('ledger.data', 1)
            ->where('ledger.data.0.creator_name', 'Bob Studio')
        );
});

test('stripe balance and invoices are cached and refresh busts the cache', function () {
    $admin = earningsAdmin();

    $this->stripe->replyOnce('/v1/balance', [
        'object' => 'balance',
        'available' => [['amount' => 100000, 'currency' => 'usd']],
        'pending' => [],
    ]);
    $this->stripe->replyOnce('/v1/balance', [
        'object' => 'balance',
        'available' => [['amount' => 250000, 'currency' => 'usd']],
        'pending' => [],
    ]);
    $this->stripe->replyAlways('/v1/invoices', ['object' => 'list', 'has_more' => false, 'data' => []]);

    $this->actingAs($admin)
        ->get(route('admin.earnings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('stripe_balance.usd_available', 1000));

    // Second request hits cache — still $1,000 and only 1 Stripe balance call so far
    $this->actingAs($admin)
        ->get(route('admin.earnings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('stripe_balance.usd_available', 1000));

    expect($this->stripe->callsTo('/v1/balance'))->toHaveCount(1);

    // Refresh clears cache, next request reads live $2,500
    $this->actingAs($admin)
        ->post(route('admin.earnings.refresh'))
        ->assertRedirect();

    $this->actingAs($admin)
        ->get(route('admin.earnings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('stripe_balance.usd_available', 2500));

    expect($this->stripe->callsTo('/v1/balance'))->toHaveCount(2);
});

test('page degrades gracefully when stripe is unavailable or unconfigured', function () {
    $admin = earningsAdmin();
    $creator = earningsCreator();
    $campaign = earningsCampaign();

    earningsPayout($creator, $campaign, [
        'platform_fee' => '18.00',
        'status' => 'paid',
        'paid_at' => now(),
    ]);

    $this->stripe->replyAlways('/v1/balance', ['error' => ['message' => 'Down']], 500);
    $this->stripe->replyAlways('/v1/invoices', ['error' => ['message' => 'Down']], 500);

    $this->actingAs($admin)
        ->get(route('admin.earnings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary.commission_paid', 18)
            ->where('summary.subscription_revenue', 0)
            ->where('summary.subscriptions_available', false)
            ->where('stripe_balance.available', false)
            ->has('ledger.data', 1)
        );
});
