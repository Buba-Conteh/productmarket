<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureBrandCampaignLimit;
use App\Http\Middleware\EnsureBrandSubscription;
use App\Jobs\EnforceDeadlinesJob;
use App\Jobs\ProcessPayoutJob;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CampaignProductPolicy;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Payout;
use App\Models\Platform;
use App\Models\PlatformSetting;
use App\Models\ProductFulfillment;
use App\Models\User;
use App\Notifications\ContestPrizeShared;
use App\Notifications\ProductFulfillmentUpdated;
use App\Notifications\WinnerSelectionReminder;
use App\Services\EntryService;
use App\Services\ProductFulfillmentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    Bus::fake([ProcessPayoutJob::class]);
    config(['features.deadline_enforcement' => true, 'features.product_fulfillment' => true]);
});

function deadlineBrand(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('brand');

    BrandProfile::create([
        'user_id' => $user->id,
        'company_name' => 'Deadline Co',
        'onboarding_completed_at' => now(),
    ]);

    return $user;
}

function deadlineCreator(string $name = 'Timely Maker'): CreatorProfile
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

/**
 * @param  array<string, mixed>  $attributes
 */
function deadlineCampaign(User $brand, string $type = 'ripple', array $attributes = []): Campaign
{
    return Campaign::create([
        'brand_profile_id' => $brand->brandProfile->id,
        'type' => $type,
        'title' => 'Timed Campaign',
        'brief' => '<p>Brief</p>',
        'requirements' => [],
        'required_hashtags' => [],
        'target_regions' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'active',
        'published_at' => now(),
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function deadlineFulfillment(Campaign $campaign, CreatorProfile $creator, array $attributes = []): ProductFulfillment
{
    if ($campaign->productPolicy === null) {
        $campaign->productPolicy()->create([
            'fulfillment_method' => CampaignProductPolicy::METHOD_BRAND_SHIPS,
            'product_name' => 'Glow Serum',
        ]);
    }

    return ProductFulfillment::create([
        'campaign_id' => $campaign->id,
        'creator_profile_id' => $creator->id,
        'method' => CampaignProductPolicy::METHOD_BRAND_SHIPS,
        'status' => ProductFulfillment::STATUS_APPROVED,
        'shipment_status' => ProductFulfillment::SHIPMENT_AWAITING_ADDRESS,
        'terms' => ['product_name' => 'Glow Serum', 'content_days_after_receipt' => 10],
        'terms_accepted_at' => now(),
        'approved_at' => now(),
        ...$attributes,
    ]);
}

function deadlineEntry(Campaign $campaign, CreatorProfile $creator, string $status = 'pending_review', ?DateTimeInterface $submittedAt = null): Entry
{
    return Entry::create([
        'campaign_id' => $campaign->id,
        'creator_profile_id' => $creator->id,
        'type' => $campaign->type,
        'status' => $status,
        'requirements_acknowledged' => true,
        'submitted_at' => $submittedAt ?? now(),
    ]);
}

function runDeadlines(): void
{
    app()->call([new EnforceDeadlinesJob, 'handle']);
}

/** An ended contest with $entries pending entries and one rejected entry. */
function endedContest(User $brand, int $entries = 3, string $prize = '100.00', ?string $runnerUp = null): Campaign
{
    $campaign = deadlineCampaign($brand, 'contest', ['deadline' => now()->subHour()]);
    $campaign->contestDetails()->create(['prize_amount' => $prize, 'runner_up_prize' => $runnerUp]);

    for ($i = 1; $i <= $entries; $i++) {
        deadlineEntry($campaign, deadlineCreator("Entrant {$i}"), 'pending_review', now()->subDays(2)->addMinutes($i));
    }

    deadlineEntry($campaign, deadlineCreator('Rejected'), 'rejected');

    return $campaign;
}

// ── Feature flag ─────────────────────────────────────────────────────────

it('does nothing while deadline enforcement is off', function () {
    config(['features.deadline_enforcement' => false]);
    $brand = deadlineBrand();
    $fulfillment = deadlineFulfillment(deadlineCampaign($brand), deadlineCreator(), [
        'status' => ProductFulfillment::STATUS_REQUESTED,
    ]);
    $fulfillment->forceFill(['created_at' => now()->subDays(30)])->save();
    $contest = endedContest($brand);

    runDeadlines();

    expect($fulfillment->fresh()->status)->toBe(ProductFulfillment::STATUS_REQUESTED)
        ->and($contest->contestDetails->fresh()->winner_window_started_at)->toBeNull();

    $this->actingAs($brand)->get(route('campaigns.brand.create'))->assertOk();
});

// ── Product timers ───────────────────────────────────────────────────────

it('expires a product request the brand leaves unreviewed', function () {
    $fulfillment = deadlineFulfillment(deadlineCampaign(deadlineBrand()), deadlineCreator(), [
        'status' => ProductFulfillment::STATUS_REQUESTED,
    ]);

    $fulfillment->forceFill(['created_at' => now()->subDays(4)])->save();
    runDeadlines();
    expect($fulfillment->fresh()->status)->toBe(ProductFulfillment::STATUS_REQUESTED);

    $fulfillment->forceFill(['created_at' => now()->subDays(6)])->save();
    runDeadlines();
    expect($fulfillment->fresh()->status)->toBe(ProductFulfillment::STATUS_EXPIRED);

    Notification::assertSentTo($fulfillment->creator->user, ProductFulfillmentUpdated::class, fn ($n) => $n->event === 'expired');
});

it('starts a business-day shipping clock when the address is confirmed and flags a missed one', function () {
    $this->travelTo(now()->next('Monday')->setTime(10, 0));
    $brand = deadlineBrand();
    $creator = deadlineCreator();
    $fulfillment = deadlineFulfillment(deadlineCampaign($brand), $creator);

    app(ProductFulfillmentService::class)->saveAddress($fulfillment, $creator->user, [
        'recipient_name' => 'Sam', 'line1' => '1 Main St', 'city' => 'Austin', 'postal_code' => '73301', 'country' => 'US',
    ]);

    $fulfillment->refresh();
    expect($fulfillment->ship_due_at->isSameDay(now()->addWeekdays(3)))->toBeTrue();

    $this->travel(4)->days();
    runDeadlines();

    $fulfillment->refresh();
    expect($fulfillment->late_reason)->toBe(ProductFulfillment::LATE_SHIPPING)
        ->and($fulfillment->late_at)->not->toBeNull();

    // Shipping settles it and starts the transit clock.
    app(ProductFulfillmentService::class)->markShipped($fulfillment, $brand, ['carrier' => 'UPS']);
    $fulfillment->refresh();

    expect($fulfillment->late_at)->toBeNull()
        ->and($fulfillment->delivery_due_at->isSameDay(now()->addDays(8)))->toBeTrue();
});

it('flags a late delivery and clears it when the creator confirms receipt', function () {
    $creator = deadlineCreator();
    $fulfillment = deadlineFulfillment(deadlineCampaign(deadlineBrand()), $creator, [
        'shipment_status' => ProductFulfillment::SHIPMENT_SHIPPED,
        'shipped_at' => now()->subDays(9),
        'delivery_due_at' => now()->subDay(),
    ]);

    runDeadlines();
    expect($fulfillment->fresh()->late_reason)->toBe(ProductFulfillment::LATE_DELIVERY);

    app(ProductFulfillmentService::class)->confirmReceipt($fulfillment->fresh(), $creator->user);

    expect($fulfillment->fresh()->late_at)->toBeNull();
});

it('does not flag a job late while a problem is open', function () {
    $fulfillment = deadlineFulfillment(deadlineCampaign(deadlineBrand()), deadlineCreator(), [
        'shipment_status' => ProductFulfillment::SHIPMENT_SHIPPED,
        'shipped_at' => now()->subDays(9),
        'delivery_due_at' => now()->subDay(),
        'problem_type' => 'delayed',
        'problem_reported_at' => now()->subDays(2),
    ]);

    runDeadlines();

    expect($fulfillment->fresh()->late_at)->toBeNull();
});

it('flags late content and lets the brand extend or either side cancel', function () {
    $brand = deadlineBrand();
    $creator = deadlineCreator();
    $campaign = deadlineCampaign($brand);
    $fulfillment = deadlineFulfillment($campaign, $creator, [
        'shipment_status' => ProductFulfillment::SHIPMENT_RECEIVED,
        'shipped_at' => now()->subDays(15),
        'received_at' => now()->subDays(11),
        'content_due_at' => now()->subDay(),
    ]);

    runDeadlines();
    expect($fulfillment->fresh()->late_reason)->toBe(ProductFulfillment::LATE_CONTENT);

    $this->actingAs($brand)
        ->post(route('products.brand.extend', [$campaign, $fulfillment]), ['days' => 5])
        ->assertRedirect();

    $fresh = $fulfillment->fresh();
    expect($fresh->late_at)->toBeNull()
        ->and($fresh->content_due_at->isSameDay(now()->addDays(5)))->toBeTrue();

    // Not late any more → cannot cancel.
    $this->actingAs($creator->user)
        ->post(route('products.creator.cancel', $fulfillment), ['reason' => 'Changed my mind'])
        ->assertStatus(409);

    $this->travel(6)->days();
    runDeadlines();

    $this->actingAs($brand)
        ->post(route('products.brand.cancel', [$campaign, $fulfillment]), ['reason' => 'No content delivered'])
        ->assertRedirect();

    $fresh = $fulfillment->fresh();
    expect($fresh->status)->toBe(ProductFulfillment::STATUS_CANCELLED)
        ->and($fresh->cancellation_reason)->toBe('No content delivered')
        ->and($fresh->cancelled_by_user_id)->toBe($brand->id);
});

it('lets a creator withdraw a request that has not been reviewed', function () {
    $creator = deadlineCreator();
    $fulfillment = deadlineFulfillment(deadlineCampaign(deadlineBrand()), $creator, [
        'status' => ProductFulfillment::STATUS_REQUESTED,
    ]);

    $this->actingAs($creator->user)
        ->post(route('products.creator.cancel', $fulfillment), ['reason' => 'No longer available'])
        ->assertRedirect();

    expect($fulfillment->fresh()->status)->toBe(ProductFulfillment::STATUS_CANCELLED);
});

it('accepts product content automatically when the brand does not review it in time', function () {
    $creator = deadlineCreator();
    $campaign = deadlineCampaign(deadlineBrand());
    $entry = deadlineEntry($campaign, $creator, 'pending_review', now()->subDays(11));
    $fulfillment = deadlineFulfillment($campaign, $creator, [
        'shipment_status' => ProductFulfillment::SHIPMENT_RECEIVED,
        'received_at' => now()->subDays(12),
        'content_due_at' => now()->subDays(2),
        'entry_id' => $entry->id,
    ]);

    runDeadlines();

    $fresh = $fulfillment->fresh();
    expect($fresh->content_approved_at)->not->toBeNull()
        ->and($fresh->content_approved_by_user_id)->toBeNull()
        ->and($fresh->late_at)->toBeNull()
        ->and($fresh->events()->where('event', 'content_auto_accepted')->exists())->toBeTrue();
});

// ── Entry review window ──────────────────────────────────────────────────

it('approves Ripple entries automatically after the review window', function () {
    $campaign = deadlineCampaign(deadlineBrand());
    $campaign->rippleDetails()->create([
        'initial_fee' => '50.00',
        'rpm_rate' => '2.00',
        'milestone_interval' => 100000,
        'total_budget' => '1000.00',
        'budget_spent' => '0.00',
    ]);

    $fresh = deadlineEntry($campaign, deadlineCreator('Fresh'), 'pending_review', now()->subDays(3));
    $stale = deadlineEntry($campaign, deadlineCreator('Stale'), 'pending_review', now()->subDays(11));

    runDeadlines();

    expect($stale->fresh()->status)->toBe('approved')
        ->and($fresh->fresh()->status)->toBe('pending_review')
        ->and(Payout::where('entry_id', $stale->id)->where('payout_type', 'ripple_initial_fee')->exists())->toBeTrue();
});

it('blocks new entries after the campaign deadline', function () {
    $campaign = deadlineCampaign(deadlineBrand(), 'ripple', ['deadline' => now()->subDay()]);

    expect(fn () => app(EntryService::class)->saveDraft(deadlineCreator(), $campaign, []))
        ->toThrow(HttpException::class, 'The deadline for this campaign has passed.');
});

// ── Contest winner window ────────────────────────────────────────────────

it('reminds the brand, then locks growth actions until a winner is picked', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $brand = deadlineBrand();
    $contest = endedContest($brand);

    runDeadlines();

    $details = $contest->contestDetails()->first();
    expect($details->winner_window_started_at)->not->toBeNull()
        ->and($details->winner_reminders_sent)->toBe(1)
        ->and($contest->fresh()->status)->toBe('closed');

    // Same day again: no duplicate reminder.
    runDeadlines();
    expect($details->fresh()->winner_reminders_sent)->toBe(1);

    $this->travel(3)->days();
    runDeadlines();
    $this->travel(3)->days();
    runDeadlines();
    expect($details->fresh()->winner_reminders_sent)->toBe(3);

    Notification::assertSentToTimes($brand, WinnerSelectionReminder::class, 3);

    // Warning banner, not locked yet.
    $this->actingAs($brand)->get(route('campaigns.brand.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pendingWinnerSelection.campaign_id', $contest->id)
            ->where('pendingWinnerSelection.locked', false));

    $this->travel(1)->days();
    runDeadlines();

    expect($details->fresh()->account_locked_at)->not->toBeNull();
    Notification::assertSentTo($admin, WinnerSelectionReminder::class, fn ($n) => $n->stage === WinnerSelectionReminder::STAGE_ADMIN_LOCKED);

    // Growth actions are blocked; reviewing entries is not.
    $this->actingAs($brand)->get(route('campaigns.brand.create'))
        ->assertRedirect("/campaigns/{$contest->id}/entries");
    $this->actingAs($brand)->get("/campaigns/{$contest->id}/entries")->assertOk();
    $this->actingAs($brand)->get(route('campaigns.brand.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('pendingWinnerSelection.locked', true));

    // Picking a winner lifts the lock.
    $winner = $contest->entries()->where('status', 'pending_review')->first();
    app(EntryService::class)->selectContestWinner($contest->fresh(), $winner);

    $this->actingAs($brand)->get(route('campaigns.brand.create'))->assertOk();
    $this->actingAs($brand)->get(route('campaigns.brand.index'))
        ->assertInertia(fn (Assert $page) => $page->where('pendingWinnerSelection', null));
});

it('splits the prize between entries the brand did not reject after the fallback window', function () {
    $brand = deadlineBrand();
    $contest = endedContest($brand, entries: 3, prize: '90.00', runnerUp: '10.00');

    runDeadlines();
    $this->travel(14)->days();
    runDeadlines();

    $contest->refresh();
    $payouts = Payout::where('campaign_id', $contest->id)->orderBy('gross_amount', 'desc')->get();

    expect($contest->status)->toBe('completed')
        ->and($contest->contestDetails->prize_split_at)->not->toBeNull()
        ->and($contest->contestDetails->winner_entry_id)->toBeNull()
        ->and($payouts)->toHaveCount(3)
        ->and($payouts->pluck('gross_amount')->all())->toBe(['33.34', '33.33', '33.33'])
        ->and($contest->entries()->where('status', 'won')->count())->toBe(3)
        ->and($contest->entries()->where('status', 'rejected')->count())->toBe(1);

    Bus::assertDispatchedTimes(ProcessPayoutJob::class, 3);
    Notification::assertSentTimes(ContestPrizeShared::class, 3);
    Notification::assertSentTo($brand, WinnerSelectionReminder::class, fn ($n) => $n->stage === WinnerSelectionReminder::STAGE_SPLIT);

    // Lock lifted.
    $this->actingAs($brand)->get(route('campaigns.brand.create'))->assertOk();
});

it('leaves contests with no eligible entries alone', function () {
    $brand = deadlineBrand();
    $contest = endedContest($brand, entries: 0);

    runDeadlines();
    $this->travel(15)->days();
    runDeadlines();

    expect($contest->contestDetails()->first()->account_locked_at)->toBeNull()
        ->and(Payout::where('campaign_id', $contest->id)->exists())->toBeFalse();
});

// ── Campaign rules ───────────────────────────────────────────────────────

it('requires a contest deadline within the maximum campaign length', function () {
    $brand = deadlineBrand();
    $this->withoutMiddleware([EnsureBrandSubscription::class, EnsureBrandCampaignLimit::class]);
    $platform = Platform::firstOrCreate(['slug' => 'tiktok'], ['name' => 'TikTok', 'is_active' => true, 'sort_order' => 1]);

    $payload = [
        'type' => 'contest',
        'title' => 'Long Contest',
        'brief' => 'Make a video.',
        'prize_amount' => 200,
        'platform_ids' => [$platform->id],
    ];

    $this->actingAs($brand)->post(route('campaigns.brand.store'), $payload)
        ->assertSessionHasErrors(['deadline' => 'Contests need a deadline.']);

    $this->actingAs($brand)->post(route('campaigns.brand.store'), [...$payload, 'deadline' => now()->addDays(120)->toDateString()])
        ->assertSessionHasErrors('deadline');

    $this->actingAs($brand)->post(route('campaigns.brand.store'), [...$payload, 'deadline' => now()->addDays(30)->toDateString()])
        ->assertSessionHasNoErrors();
});

// ── Admin settings ───────────────────────────────────────────────────────

it('lets admins change the time limits', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('admin');

    $base = [
        'platform_fee_pct' => 15,
        'contest_split_first' => 50,
        'contest_split_second' => 25,
        'contest_split_third' => 15,
        'contest_split_pool' => 10,
        'min_creator_payout' => 20,
        'referral_creator_bonus' => 10,
        'referral_brand_credit' => 25,
    ];

    $this->actingAs($admin)->put(route('admin.settings.update'), [
        ...$base,
        'content_delivery_days' => 14,
        'winner_selection_days' => 5,
        'winner_fallback_days' => 10,
    ])->assertSessionHasNoErrors();

    $settings = PlatformSetting::current()->fresh();
    expect($settings->days('content_delivery_days'))->toBe(14)
        ->and($settings->days('winner_selection_days'))->toBe(5)
        ->and($settings->days('product_transit_days'))->toBe(8);

    $this->actingAs($admin)->put(route('admin.settings.update'), [
        ...$base,
        'winner_selection_days' => 10,
        'winner_fallback_days' => 10,
    ])->assertSessionHasErrors('winner_fallback_days');
});
