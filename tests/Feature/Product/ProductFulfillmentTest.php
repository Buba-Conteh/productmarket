<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureBrandCampaignLimit;
use App\Http\Middleware\EnsureBrandSubscription;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CampaignProductPolicy;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Payout;
use App\Models\Platform;
use App\Models\ProductFulfillment;
use App\Models\User;
use App\Notifications\ApplicationReviewed;
use App\Notifications\ProductFulfillmentUpdated;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    Notification::fake();
    config(['features.product_fulfillment' => true]);
});

function productBrand(string $company = 'Sample Co'): User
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

function productCreator(string $name = 'Sample Maker'): CreatorProfile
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
 * @param  array<string, mixed>  $policy
 */
function productCampaign(User $brand, array $policy = [], string $type = 'ripple', string $status = 'active'): Campaign
{
    $campaign = Campaign::create([
        'brand_profile_id' => $brand->brandProfile->id,
        'type' => $type,
        'title' => 'Serum Seeding',
        'brief' => '<p>Film a GRWM with the serum.</p>',
        'requirements' => [],
        'required_hashtags' => [],
        'target_regions' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => $status,
        'published_at' => $status === 'draft' ? null : now(),
    ]);

    $campaign->productPolicy()->create([
        'fulfillment_method' => CampaignProductPolicy::METHOD_BRAND_SHIPS,
        'product_name' => 'Glow Serum',
        'product_value' => '45.00',
        'content_days_after_receipt' => 10,
        ...$policy,
    ]);

    return $campaign;
}

function productPlatform(): Platform
{
    return Platform::firstOrCreate(['slug' => 'tiktok'], ['name' => 'TikTok', 'is_active' => true, 'sort_order' => 1]);
}

/** @return array<string, string> */
function productAddress(string $country = 'US'): array
{
    return [
        'recipient_name' => 'Sam Maker',
        'line1' => '1 Main St',
        'city' => 'Austin',
        'region' => 'TX',
        'postal_code' => '73301',
        'country' => $country,
    ];
}

/** Walk an arrangement to "received" through the real endpoints. */
function receivedFulfillment(Campaign $campaign, CreatorProfile $creator, User $brand): ProductFulfillment
{
    test()->actingAs($creator->user)
        ->post(route('products.creator.store', $campaign), ['accept_terms' => '1'])
        ->assertRedirect();

    $fulfillment = ProductFulfillment::where('campaign_id', $campaign->id)
        ->where('creator_profile_id', $creator->id)
        ->firstOrFail();

    test()->actingAs($brand)->post(route('products.brand.approve', [$campaign, $fulfillment]))->assertRedirect();
    test()->actingAs($creator->user)->put(route('products.creator.address', $fulfillment), productAddress())->assertRedirect();
    test()->actingAs($brand)->post(route('products.brand.ship', [$campaign, $fulfillment]), [
        'carrier' => 'UPS',
        'tracking_number' => '1Z999',
    ])->assertRedirect();
    test()->actingAs($creator->user)->post(route('products.creator.received', $fulfillment))->assertRedirect();

    return $fulfillment->fresh();
}

function submitProductEntry(Campaign $campaign, CreatorProfile $creator): TestResponse
{
    return test()->actingAs($creator->user)->post(route('entries.creator.store', $campaign), [
        'save_draft' => '0',
        'requirements_acknowledged' => '1',
        'platform_ids' => [productPlatform()->id],
        'video' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4'),
    ]);
}

// ── Campaign policy ──────────────────────────────────────────────────────

it('saves a product policy when a brand creates a campaign', function () {
    $brand = productBrand();
    $this->withoutMiddleware([EnsureBrandSubscription::class, EnsureBrandCampaignLimit::class]);

    $this->actingAs($brand)->post(route('campaigns.brand.store'), [
        'type' => 'contest',
        'title' => 'Snack Box',
        'brief' => 'Unbox it.',
        'prize_amount' => 200,
        'platform_ids' => [productPlatform()->id],
        'product_policy' => [
            'enabled' => '1',
            'product_name' => 'Snack Box',
            'product_value' => '30',
            'eligible_countries' => ['us', 'ca'],
            'max_units' => 5,
            'content_days_after_receipt' => 7,
        ],
    ])->assertRedirect();

    $policy = Campaign::where('title', 'Snack Box')->firstOrFail()->productPolicy;

    expect($policy)->not->toBeNull()
        ->and($policy->product_name)->toBe('Snack Box')
        ->and($policy->eligible_countries)->toBe(['US', 'CA'])
        ->and($policy->max_units)->toBe(5)
        ->and($policy->content_days_after_receipt)->toBe(10)
        ->and($policy->content_delivery_days)->toBe(10);
});

it('ignores product settings while the feature flag is off', function () {
    config(['features.product_fulfillment' => false]);
    $brand = productBrand();
    $this->withoutMiddleware([EnsureBrandSubscription::class, EnsureBrandCampaignLimit::class]);

    $this->actingAs($brand)->post(route('campaigns.brand.store'), [
        'type' => 'contest',
        'title' => 'Flag Off',
        'brief' => 'Brief',
        'prize_amount' => 200,
        'platform_ids' => [productPlatform()->id],
        'product_policy' => ['enabled' => '1', 'product_name' => 'Ignored'],
    ]);

    expect(Campaign::where('title', 'Flag Off')->first()?->productPolicy)->toBeNull();
});

it('locks the product offer once a campaign is published', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);

    $this->actingAs($brand)->put(route('campaigns.brand.update', $campaign), [
        'title' => 'Renamed',
        'product_policy' => ['enabled' => '1', 'product_name' => 'Cheaper Serum'],
    ])->assertRedirect();

    expect($campaign->fresh()->productPolicy->product_name)->toBe('Glow Serum')
        ->and($campaign->fresh()->title)->toBe('Renamed');
});

it('filters the discovery feed to campaigns with a free product', function () {
    $brand = productBrand();
    productCampaign($brand);
    Campaign::create([
        'brand_profile_id' => $brand->brandProfile->id,
        'type' => 'ripple',
        'title' => 'No Product',
        'brief' => 'b',
        'requirements' => [],
        'required_hashtags' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'active',
    ]);

    $this->actingAs(productCreator()->user)
        ->get(route('campaigns.creator.index', ['free_product' => '1']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('campaigns.data', 1)
            ->where('campaigns.data.0.title', 'Serum Seeding')
            ->where('campaigns.data.0.product_policy.product_name', 'Glow Serum'));
});

it('counts discovery type tabs with every filter except the type itself', function () {
    $brand = productBrand();
    productCampaign($brand);
    productCampaign($brand, type: 'contest');
    productCampaign($brand, type: 'contest', status: 'draft');
    Campaign::create([
        'brand_profile_id' => $brand->brandProfile->id,
        'type' => 'ripple',
        'title' => 'No Product',
        'brief' => 'b',
        'requirements' => [],
        'required_hashtags' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'active',
    ]);

    $this->actingAs(productCreator()->user)
        ->get(route('campaigns.creator.index', ['free_product' => '1', 'type' => 'ripple']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('campaigns.data', 1)
            ->where('typeCounts', ['all' => 2, 'contest' => 1, 'ripple' => 1, 'pitch' => 0])
            ->where('openTotal', 3));
});

// ── Request & approval ───────────────────────────────────────────────────

it('requires creators to accept the terms when requesting', function () {
    $campaign = productCampaign(productBrand());

    $this->actingAs(productCreator()->user)
        ->post(route('products.creator.store', $campaign), [])
        ->assertSessionHasErrors('accept_terms');

    expect(ProductFulfillment::count())->toBe(0);
});

it('snapshots the accepted terms and notifies the brand', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $creator = productCreator();

    $this->actingAs($creator->user)
        ->post(route('products.creator.store', $campaign), ['accept_terms' => '1', 'note' => 'I love serums'])
        ->assertRedirect();

    $fulfillment = ProductFulfillment::firstOrFail();
    $campaign->productPolicy->update(['product_name' => 'Edited later', 'content_days_after_receipt' => 1]);

    expect($fulfillment->status)->toBe('requested')
        ->and($fulfillment->terms['product_name'])->toBe('Glow Serum')
        ->and($fulfillment->terms['content_days_after_receipt'])->toBe(10)
        ->and($fulfillment->terms_accepted_at)->not->toBeNull();

    Notification::assertSentTo($brand, ProductFulfillmentUpdated::class, fn ($n) => $n->event === 'requested');
});

it('requires an approved application before requesting a Pitch product', function () {
    $campaign = productCampaign(productBrand(), type: 'pitch');
    $creator = productCreator();

    $this->actingAs($creator->user)
        ->post(route('products.creator.store', $campaign), ['accept_terms' => '1'])
        ->assertForbidden();

    $campaign->applications()->create(['creator_profile_id' => $creator->id, 'status' => 'approved']);

    $this->actingAs($creator->user)
        ->post(route('products.creator.store', $campaign), ['accept_terms' => '1'])
        ->assertRedirect();
});

it('never allocates more units than the brand offered', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand, ['max_units' => 1]);
    $first = productCreator('First');
    $second = productCreator('Second');

    foreach ([$first, $second] as $creator) {
        $this->actingAs($creator->user)->post(route('products.creator.store', $campaign), ['accept_terms' => '1']);
    }

    [$a, $b] = ProductFulfillment::orderBy('created_at')->get()->all();

    $this->actingAs($brand)->post(route('products.brand.approve', [$campaign, $a]))->assertRedirect();
    $this->actingAs($brand)->post(route('products.brand.approve', [$campaign, $b]))->assertStatus(422);

    expect($b->fresh()->status)->toBe('requested');
});

it('stops other brands and creators from touching an arrangement', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $creator = productCreator();

    $this->actingAs($creator->user)->post(route('products.creator.store', $campaign), ['accept_terms' => '1']);
    $fulfillment = ProductFulfillment::firstOrFail();

    $this->actingAs(productBrand('Rival'))
        ->post(route('products.brand.approve', [$campaign, $fulfillment]))
        ->assertForbidden();

    $this->actingAs(productCreator('Stranger')->user)
        ->get(route('products.creator.show', $fulfillment))
        ->assertForbidden();
});

// ── Address & shipping ───────────────────────────────────────────────────

it('encrypts the address and rejects countries the product does not ship to', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand, ['eligible_countries' => ['US']]);
    $creator = productCreator();

    $this->actingAs($creator->user)->post(route('products.creator.store', $campaign), ['accept_terms' => '1']);
    $fulfillment = ProductFulfillment::firstOrFail();
    $this->actingAs($brand)->post(route('products.brand.approve', [$campaign, $fulfillment]));

    $this->actingAs($creator->user)
        ->put(route('products.creator.address', $fulfillment), productAddress('FR'))
        ->assertSessionHasErrors('country');

    $this->actingAs($creator->user)
        ->put(route('products.creator.address', $fulfillment), productAddress('US'))
        ->assertRedirect();

    $raw = DB::table('product_shipping_addresses')->first();

    expect($raw->line1)->not->toBe('1 Main St')
        ->and($fulfillment->fresh()->address->line1)->toBe('1 Main St')
        ->and($fulfillment->fresh()->shipment_status)->toBe('ready_to_ship');
});

it('keeps the address out of the brand list view but shows it on the detail page', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $creator = productCreator();

    $this->actingAs($creator->user)->post(route('products.creator.store', $campaign), ['accept_terms' => '1']);
    $fulfillment = ProductFulfillment::firstOrFail();
    $this->actingAs($brand)->post(route('products.brand.approve', [$campaign, $fulfillment]));
    $this->actingAs($creator->user)->put(route('products.creator.address', $fulfillment), productAddress());

    $this->actingAs($brand)
        ->get(route('products.brand.index', $campaign))
        ->assertInertia(fn (Assert $page) => $page
            ->component('products/brand/index')
            ->missing('fulfillments.0.address'));

    $this->actingAs($brand)
        ->get(route('products.brand.show', [$campaign, $fulfillment]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('products/brand/show')
            ->where('fulfillment.address.line1', '1 Main St'));
});

it('starts the content deadline at receipt and never resets it on repeat confirmation', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $creator = productCreator();

    $this->travelTo(now()->startOfDay());
    $fulfillment = receivedFulfillment($campaign, $creator, $brand);
    $due = $fulfillment->content_due_at;

    expect($fulfillment->shipment_status)->toBe('received')
        ->and($due->toDateString())->toBe(now()->addDays(10)->toDateString());

    $this->travel(3)->days();
    $this->actingAs($creator->user)->post(route('products.creator.received', $fulfillment))->assertRedirect();

    expect($fulfillment->fresh()->content_due_at->equalTo($due))->toBeTrue();
    Notification::assertSentTo($creator->user, ProductFulfillmentUpdated::class, fn ($n) => $n->event === 'shipped');
});

it('cannot confirm receipt before the brand ships', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $creator = productCreator();

    $this->actingAs($creator->user)->post(route('products.creator.store', $campaign), ['accept_terms' => '1']);
    $fulfillment = ProductFulfillment::firstOrFail();
    $this->actingAs($brand)->post(route('products.brand.approve', [$campaign, $fulfillment]));

    $this->actingAs($creator->user)
        ->post(route('products.creator.received', $fulfillment))
        ->assertStatus(409);
});

// ── Problems ─────────────────────────────────────────────────────────────

it('re-ships a lost product through a recorded resolution', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $creator = productCreator();
    $fulfillment = receivedFulfillment($campaign, $creator, $brand);

    $this->actingAs($creator->user)->post(route('products.creator.problem', $fulfillment), [
        'type' => 'wrong_item',
        'details' => 'Got the moisturiser instead.',
    ])->assertRedirect();

    $this->actingAs($brand)->post(route('products.brand.resolve-problem', [$campaign, $fulfillment]), [
        'resolution' => 'Sending the right one.',
        'reship' => '1',
    ])->assertRedirect();

    $fresh = $fulfillment->fresh();

    expect($fresh->problem_reported_at)->toBeNull()
        ->and($fresh->shipment_status)->toBe('ready_to_ship')
        ->and($fresh->received_at)->toBeNull()
        ->and($fresh->content_due_at)->toBeNull()
        ->and($fresh->events()->pluck('event')->all())->toContain('problem_reported', 'problem_resolved');
});

it('extends the deadline only with a recorded reason', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $creator = productCreator();
    $fulfillment = receivedFulfillment($campaign, $creator, $brand);
    $due = $fulfillment->content_due_at;

    $this->actingAs($creator->user)->post(route('products.creator.problem', $fulfillment), [
        'type' => 'damaged',
        'details' => 'Bottle cracked.',
    ]);

    $this->actingAs($brand)->post(route('products.brand.resolve-problem', [$campaign, $fulfillment]), [
        'extend_days' => 5,
    ])->assertSessionHasErrors('resolution');

    $this->actingAs($brand)->post(route('products.brand.resolve-problem', [$campaign, $fulfillment]), [
        'resolution' => 'Use the remaining serum; take extra time.',
        'extend_days' => 5,
    ])->assertRedirect();

    expect($fulfillment->fresh()->content_due_at->equalTo($due->copy()->addDays(5)))->toBeTrue();
});

// ── Entry gating & content acceptance ───────────────────────────────────

it('blocks entries until the creator is hired and has the product', function () {
    $campaign = productCampaign(productBrand());
    $creator = productCreator();

    submitProductEntry($campaign, $creator)->assertForbidden();

    expect(Entry::count())->toBe(0);
});

it('leaves campaigns without a product policy unchanged', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $campaign->productPolicy()->delete();

    submitProductEntry($campaign->fresh(), productCreator())->assertRedirect();

    expect(Entry::count())->toBe(1);
});

it('links the entry and lets the brand accept the content without paying anything', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $creator = productCreator();
    $fulfillment = receivedFulfillment($campaign, $creator, $brand);

    // Accepting before a submission exists is refused.
    $this->actingAs($brand)
        ->post(route('products.brand.accept-content', [$campaign, $fulfillment]))
        ->assertStatus(422);

    submitProductEntry($campaign, $creator)->assertRedirect();

    $entry = Entry::firstOrFail();
    expect($fulfillment->fresh()->entry_id)->toBe($entry->id);

    $this->actingAs($brand)
        ->post(route('products.brand.accept-content', [$campaign, $fulfillment]))
        ->assertRedirect();

    $fresh = $fulfillment->fresh();

    expect($fresh->content_approved_at)->not->toBeNull()
        ->and($fresh->content_approved_by_user_id)->toBe($brand->id)
        ->and($fresh->content_approved_submission_at->equalTo($entry->submitted_at))->toBeTrue()
        ->and($entry->fresh()->status)->toBe('pending_review')
        ->and(Payout::count())->toBe(0);

    // A second acceptance is refused rather than duplicated.
    $this->actingAs($brand)
        ->post(route('products.brand.accept-content', [$campaign, $fulfillment]))
        ->assertStatus(409);
});

it('lets a hired creator deliver after the campaign closes', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand);
    $creator = productCreator();
    receivedFulfillment($campaign, $creator, $brand);

    $campaign->update(['status' => 'closed']);

    submitProductEntry($campaign->fresh(), $creator)->assertRedirect();
    expect(Entry::count())->toBe(1);

    // An unhired creator still cannot join the closed campaign.
    submitProductEntry($campaign->fresh(), productCreator('Latecomer'))->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Pitch + product: one-step application approval
|--------------------------------------------------------------------------
*/

function pitchApply(Campaign $campaign, CreatorProfile $creator, array $data = []): TestResponse
{
    return test()->actingAs($creator->user)
        ->from(route('campaigns.creator.show', $campaign))
        ->post(route('campaigns.applications.store', $campaign), ['accept_terms' => '1', ...$data]);
}

it('requires the product terms on a Pitch application and records when they were accepted', function () {
    $campaign = productCampaign(productBrand(), type: 'pitch');
    $creator = productCreator();

    pitchApply($campaign, $creator, ['accept_terms' => '0'])->assertSessionHasErrors('accept_terms');
    expect($campaign->applications()->count())->toBe(0);

    pitchApply($campaign, $creator)->assertSessionHasNoErrors();

    expect($campaign->applications()->first()->product_terms_accepted_at)->not->toBeNull();
});

it('does not ask for product terms on a Pitch campaign without a product', function () {
    $campaign = productCampaign(productBrand(), type: 'pitch');
    $campaign->productPolicy()->delete();

    pitchApply($campaign->fresh(), productCreator(), ['accept_terms' => null])->assertSessionHasNoErrors();

    expect($campaign->applications()->first()->product_terms_accepted_at)->toBeNull();
});

it('shows a form error when the product does not ship to the creator', function () {
    $campaign = productCampaign(productBrand(), ['eligible_countries' => ['US']], type: 'pitch');
    $creator = productCreator();
    $creator->user->update(['country' => 'GB']);

    pitchApply($campaign, $creator)->assertRedirect()->assertSessionHasErrors('country');

    expect($campaign->applications()->count())->toBe(0);
});

it('keeps the proposed rate inside the brand bid range', function () {
    $campaign = productCampaign(productBrand(), type: 'pitch');
    $campaign->pitchDetails()->create(['product_name' => 'Glow Serum', 'min_bid' => 50, 'max_bid' => 200]);

    pitchApply($campaign, productCreator('Low'), ['proposed_rate' => 20])->assertSessionHasErrors('proposed_rate');
    pitchApply($campaign, productCreator('High'), ['proposed_rate' => 500])->assertSessionHasErrors('proposed_rate');
    pitchApply($campaign, productCreator('Fair'), ['proposed_rate' => 120])->assertSessionHasNoErrors();

    expect($campaign->applications()->count())->toBe(1);
});

it('approves a Pitch application and reserves the product in one step', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand, type: 'pitch');
    $creator = productCreator();

    $this->travelTo(now()->subDay());
    pitchApply($campaign, $creator, ['variant_preference' => 'Shade Warm']);
    $this->travelBack();

    $application = $campaign->applications()->firstOrFail();

    $this->actingAs($brand)
        ->post(route('campaigns.applications.approve', [$campaign, $application]))
        ->assertRedirect()
        ->assertSessionHas('success');

    $fulfillment = ProductFulfillment::firstOrFail();

    expect($application->fresh()->status)->toBe('approved')
        ->and($fulfillment->status)->toBe(ProductFulfillment::STATUS_APPROVED)
        ->and($fulfillment->shipment_status)->toBe(ProductFulfillment::SHIPMENT_AWAITING_ADDRESS)
        ->and($fulfillment->variant_preference)->toBe('Shade Warm')
        // The acceptance time is the creator's, not the brand's approval.
        ->and($fulfillment->terms_accepted_at->equalTo($application->product_terms_accepted_at))->toBeTrue()
        ->and($fulfillment->terms_accepted_at->lt($fulfillment->approved_at))->toBeTrue();

    // One notice to the creator, not two.
    Notification::assertSentTo($creator->user, ApplicationReviewed::class);
    Notification::assertNotSentTo($creator->user, ProductFulfillmentUpdated::class);
});

it('tells the brand when no product units are left instead of erroring', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand, ['max_units' => 1], type: 'pitch');
    $first = productCreator('First');
    $second = productCreator('Second');

    pitchApply($campaign, $first);
    pitchApply($campaign, $second);
    [$a, $b] = $campaign->applications()->orderBy('created_at')->get()->all();

    $this->actingAs($brand)->post(route('campaigns.applications.approve', [$campaign, $a]))->assertSessionHas('success');
    $this->actingAs($brand)
        ->post(route('campaigns.applications.approve', [$campaign, $b]))
        ->assertRedirect()
        ->assertSessionHas('error', 'All product units for this campaign are already allocated.');

    expect($b->fresh()->status)->toBe('pending')
        ->and(ProductFulfillment::count())->toBe(1);
});

it('reopens an earlier request that ended before shipping when the application is approved', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand, type: 'pitch');
    $creator = productCreator();

    pitchApply($campaign, $creator);
    $application = $campaign->applications()->firstOrFail();

    $old = ProductFulfillment::create([
        'campaign_id' => $campaign->id,
        'creator_profile_id' => $creator->id,
        'method' => CampaignProductPolicy::METHOD_BRAND_SHIPS,
        'status' => ProductFulfillment::STATUS_EXPIRED,
        'shipment_status' => ProductFulfillment::SHIPMENT_AWAITING_ADDRESS,
        'terms' => [],
        'cancellation_reason' => 'Old outcome',
        'terms_accepted_at' => now()->subDays(9),
    ]);

    $this->actingAs($brand)->post(route('campaigns.applications.approve', [$campaign, $application]))->assertSessionHas('success');

    $old->refresh();
    expect(ProductFulfillment::count())->toBe(1)
        ->and($old->status)->toBe(ProductFulfillment::STATUS_APPROVED)
        ->and($old->cancellation_reason)->toBeNull()
        ->and($application->fresh()->status)->toBe('approved');
});

it('refuses to reserve a second unit when the creator was already shipped one', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand, type: 'pitch');
    $creator = productCreator();

    pitchApply($campaign, $creator);
    $application = $campaign->applications()->firstOrFail();

    ProductFulfillment::create([
        'campaign_id' => $campaign->id,
        'creator_profile_id' => $creator->id,
        'method' => CampaignProductPolicy::METHOD_BRAND_SHIPS,
        'status' => ProductFulfillment::STATUS_CANCELLED,
        'shipment_status' => ProductFulfillment::SHIPMENT_SHIPPED,
        'terms' => [],
        'shipped_at' => now()->subDays(5),
        'terms_accepted_at' => now()->subDays(9),
    ]);

    $this->actingAs($brand)
        ->post(route('campaigns.applications.approve', [$campaign, $application]))
        ->assertSessionHas('error');

    expect($application->fresh()->status)->toBe('pending');
});

it('shows creator proof on the brand applications page', function () {
    $this->withoutMiddleware([EnsureBrandSubscription::class]);
    $brand = productBrand();
    $campaign = productCampaign($brand, type: 'pitch');
    $creator = productCreator('Proof Maker');

    pitchApply($campaign, $creator, ['proposed_rate' => 90]);

    $this->actingAs($brand)
        ->get(route('campaigns.applications.index', $campaign))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaigns/brand/applications')
            ->where('counts.pending', 1)
            ->where('applications.data.0.creator.display_name', 'Proof Maker')
            ->missing('applications.data.0.creator.email'));
});

it('still approves an application made before terms were asked for at apply time', function () {
    $brand = productBrand();
    $campaign = productCampaign($brand, type: 'pitch');
    $creator = productCreator();

    $application = $campaign->applications()->create([
        'creator_profile_id' => $creator->id,
        'status' => 'pending',
    ]);

    $this->actingAs($brand)->post(route('campaigns.applications.approve', [$campaign, $application]))->assertSessionHas('success');

    expect(ProductFulfillment::firstOrFail()->status)->toBe(ProductFulfillment::STATUS_APPROVED);
});
