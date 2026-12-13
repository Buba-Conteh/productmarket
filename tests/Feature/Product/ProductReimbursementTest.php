<?php

declare(strict_types=1);

use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CampaignProductPolicy;
use App\Models\CreatorProfile;
use App\Models\Payout;
use App\Models\Platform;
use App\Models\PlatformSetting;
use App\Models\ProductFulfillment;
use App\Models\ProductFunding;
use App\Models\User;
use App\Services\CampaignService;
use App\Services\PayoutService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\Util\CaseInsensitiveArray;

uses(RefreshDatabase::class);

/**
 * Stands in for Stripe's HTTP layer: records each request (with its
 * idempotency key) and replies from a queue of canned responses, defaulting
 * to a successful object.
 */
final class ReimbursementFakeStripeHttp implements ClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<int, string>, params: array<string, mixed>}> */
    public array $calls = [];

    /** @var list<array{0: int, 1: array<string, mixed>}> */
    public array $responses = [];

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->calls[] = ['method' => $method, 'url' => $absUrl, 'headers' => $headers, 'params' => $params];

        [$code, $body] = array_shift($this->responses)
            ?? [200, ['id' => 'obj_fake_'.count($this->calls), 'object' => 'transfer']];

        return [json_encode($body), $code, new CaseInsensitiveArray(['request-id' => 'req_fake'])];
    }

    /** @return list<array{method: string, url: string, headers: array<int, string>, params: array<string, mixed>}> */
    public function callsTo(string $path): array
    {
        return array_values(array_filter($this->calls, fn (array $c): bool => str_contains($c['url'], $path)));
    }

    /** @param  array{headers: array<int, string>}  $call */
    public static function idempotencyKey(array $call): ?string
    {
        foreach ($call['headers'] as $header) {
            if (stripos($header, 'Idempotency-Key:') === 0) {
                return trim(substr($header, strlen('Idempotency-Key:')));
            }
        }

        return null;
    }
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    Storage::fake('local');
    Notification::fake();
    config([
        'features.product_fulfillment' => true,
        'escrow.stub_mode' => true,
        'cashier.secret' => 'sk_test_fake',
    ]);
});

afterEach(function () {
    ApiRequestor::setHttpClient(null);
});

function reimbBrand(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('brand');

    BrandProfile::create([
        'user_id' => $user->id,
        'company_name' => 'Reimb Co',
        'onboarding_completed_at' => now(),
    ]);

    return $user;
}

function reimbCreator(bool $payoutReady = false): CreatorProfile
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('creator');

    return CreatorProfile::create([
        'user_id' => $user->id,
        'display_name' => 'Buyer '.$user->id,
        'stripe_connect_id' => $payoutReady ? 'acct_test_'.$user->id : null,
        'stripe_connect_status' => $payoutReady ? 'active' : 'pending',
        'total_earned' => 0,
        'pending_earnings' => 0,
        'onboarding_completed_at' => now(),
    ]);
}

/**
 * @param  array<string, mixed>  $policy
 */
function reimbCampaign(User $brand, array $policy = [], string $type = 'ripple'): Campaign
{
    $campaign = Campaign::create([
        'brand_profile_id' => $brand->brandProfile->id,
        'type' => $type,
        'title' => 'Buy & Film',
        'brief' => '<p>Buy it, film it.</p>',
        'requirements' => [],
        'required_hashtags' => [],
        'target_regions' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'active',
        'published_at' => now(),
    ]);

    $campaign->productPolicy()->create([
        'fulfillment_method' => CampaignProductPolicy::METHOD_CREATOR_PURCHASES,
        'product_name' => 'Glow Serum',
        'product_value' => '45.00',
        'max_reimbursement_amount' => '60.00',
        'covers_delivery_cost' => true,
        'content_days_after_receipt' => 10,
        ...$policy,
    ]);

    return $campaign;
}

function reimbFund(Campaign $campaign, User $brand, string $amount = '200.00'): void
{
    test()->actingAs($brand)
        ->post(route('products.brand.fund', $campaign), ['amount' => $amount])
        ->assertRedirect()
        ->assertSessionHas('success');
}

/** Creator requests to buy; brand approves (reserving the cap). */
function reimbAuthorized(Campaign $campaign, CreatorProfile $creator, User $brand): ProductFulfillment
{
    test()->actingAs($creator->user)
        ->post(route('products.creator.store', $campaign), [
            'method' => CampaignProductPolicy::METHOD_CREATOR_PURCHASES,
            'accept_terms' => '1',
        ])
        ->assertRedirect();

    $fulfillment = ProductFulfillment::where('creator_profile_id', $creator->id)->firstOrFail();

    test()->actingAs($brand)
        ->post(route('products.brand.approve', [$campaign, $fulfillment]))
        ->assertRedirect()
        ->assertSessionHas('success');

    return $fulfillment->fresh();
}

/** @param  array<string, mixed>  $overrides */
function reimbSubmitClaim(ProductFulfillment $fulfillment, CreatorProfile $creator, array $overrides = []): void
{
    test()->actingAs($creator->user)
        ->post(route('products.creator.claim.store', $fulfillment), [
            'purchase_channel' => 'Amazon',
            'purchased_at' => now()->toDateString(),
            'product_subtotal' => '40.00',
            'tax_amount' => '3.00',
            'delivery_amount' => '2.00',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf'),
            ...$overrides,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
}

function reimbApproveClaim(Campaign $campaign, ProductFulfillment $fulfillment, User $brand, string $amount): void
{
    test()->actingAs($brand)
        ->post(route('products.brand.claim.approve', [$campaign, $fulfillment]), ['approved_amount' => $amount])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
}

/** Creator confirms they have it, submits an entry, and the brand accepts the content. */
function reimbDeliverContent(Campaign $campaign, ProductFulfillment $fulfillment, CreatorProfile $creator, User $brand): void
{
    test()->actingAs($creator->user)->post(route('products.creator.received', $fulfillment))->assertRedirect();

    $platform = Platform::firstOrCreate(['slug' => 'tiktok'], ['name' => 'TikTok', 'is_active' => true, 'sort_order' => 1]);

    test()->actingAs($creator->user)->post(route('entries.creator.store', $campaign), [
        'save_draft' => '0',
        'requirements_acknowledged' => '1',
        'platform_ids' => [$platform->id],
        'video' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4'),
    ])->assertRedirect();

    test()->actingAs($brand)
        ->post(route('products.brand.accept-content', [$campaign, $fulfillment]))
        ->assertRedirect();
}

function reimbFunding(Campaign $campaign): ProductFunding
{
    return ProductFunding::where('campaign_id', $campaign->id)->firstOrFail();
}

/** Make the job cancellable (cancellation needs a missed deadline). */
function reimbMarkLate(ProductFulfillment $fulfillment): void
{
    $fulfillment->update(['late_at' => now()]);
}

// ── Funding ──────────────────────────────────────────────────────────────

it('refuses to approve a purchase when the fund cannot cover the cap, with a message instead of an error page', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    $creator = reimbCreator();

    $this->actingAs($creator->user)
        ->post(route('products.creator.store', $campaign), ['method' => 'creator_purchases', 'accept_terms' => '1']);
    $fulfillment = ProductFulfillment::firstOrFail();

    $this->actingAs($brand)
        ->post(route('products.brand.approve', [$campaign, $fulfillment]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($fulfillment->fresh()->status)->toBe(ProductFulfillment::STATUS_REQUESTED)
        ->and($fulfillment->fresh()->reserved_amount)->toBe('0.00');
});

it('reserves the cap from the fund when a purchase is approved', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    reimbFund($campaign, $brand, '100.00');

    $fulfillment = reimbAuthorized($campaign, reimbCreator(), $brand);
    $funding = reimbFunding($campaign);

    expect($fulfillment->shipment_status)->toBe(ProductFulfillment::SHIPMENT_AWAITING_PURCHASE)
        ->and($fulfillment->reserved_amount)->toBe('60.00')
        ->and($fulfillment->product_funding_id)->toBe($funding->id)
        ->and($funding->total_reserved)->toBe('60.00')
        ->and($funding->availableAmount())->toBe('40.00');
});

it('does not let a brand fund a campaign that is no longer live', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    $campaign->update(['status' => 'cancelled']);

    $this->actingAs($brand)
        ->post(route('products.brand.fund', $campaign), ['amount' => '100.00'])
        ->assertStatus(422);

    expect(ProductFunding::count())->toBe(0);
});

// ── Receipt + content → one zero-fee payout ──────────────────────────────

it('pays the reimbursement once — only after both the receipt and the content are approved', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    $creator = reimbCreator();
    reimbFund($campaign, $brand);
    $fulfillment = reimbAuthorized($campaign, $creator, $brand);

    reimbSubmitClaim($fulfillment, $creator);

    // Approve less than the cap: the unused $15 goes straight back to the fund.
    reimbApproveClaim($campaign, $fulfillment, $brand, '45.00');

    expect($fulfillment->fresh()->reserved_amount)->toBe('45.00')
        ->and(reimbFunding($campaign)->total_reserved)->toBe('45.00')
        ->and(reimbFunding($campaign)->availableAmount())->toBe('155.00')
        // Receipt approved but content not yet accepted: nothing paid.
        ->and(Payout::count())->toBe(0);

    // A second approval is refused rather than double-releasing the reserve.
    $this->actingAs($brand)
        ->post(route('products.brand.claim.approve', [$campaign, $fulfillment]), ['approved_amount' => '45.00'])
        ->assertStatus(409);
    expect(reimbFunding($campaign)->availableAmount())->toBe('155.00');

    reimbDeliverContent($campaign, $fulfillment, $creator, $brand);

    $payout = Payout::sole();
    expect($payout->payout_type)->toBe(Payout::TYPE_PRODUCT_REIMBURSEMENT)
        ->and($payout->gross_amount)->toBe('45.00')
        ->and($payout->platform_fee)->toBe('0.00')
        ->and($payout->net_amount)->toBe('45.00')
        ->and($payout->product_funding_id)->toBe(reimbFunding($campaign)->id)
        ->and($fulfillment->fresh()->reimbursement_released_at)->not->toBeNull();
});

// ── Transfer ─────────────────────────────────────────────────────────────

it('debits the product fund, not escrow, and never counts a reimbursement as earnings', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    $creator = reimbCreator(payoutReady: true);
    reimbFund($campaign, $brand);
    $fulfillment = reimbAuthorized($campaign, $creator, $brand);
    reimbSubmitClaim($fulfillment, $creator);

    Queue::fake();
    reimbApproveClaim($campaign, $fulfillment, $brand, '45.00');
    reimbDeliverContent($campaign, $fulfillment, $creator, $brand);

    // A minimum payout threshold well above the reimbursement does not hold it.
    PlatformSetting::current()->update(['min_creator_payout' => '500.00']);

    $stripe = new ReimbursementFakeStripeHttp;
    ApiRequestor::setHttpClient($stripe);

    app(PayoutService::class)->executeTransfer(Payout::sole());

    $creator->refresh();
    $funding = reimbFunding($campaign);

    expect(Payout::sole()->status)->toBe('paid')
        ->and($stripe->callsTo('/v1/transfers'))->toHaveCount(1)
        ->and($funding->total_released)->toBe('45.00')
        ->and($funding->total_reserved)->toBe('0.00')
        ->and($fulfillment->fresh()->reserved_amount)->toBe('0.00')
        ->and($creator->pending_earnings)->toBe('0.00')
        ->and($creator->total_earned)->toBe('0.00');

    // The wallet still shows the money, but split out as a reimbursement.
    $this->actingAs($creator->user)
        ->get(route('creator.earnings.index'))
        ->assertInertia(fn ($page) => $page
            ->where('total_earned', '45.00')
            ->where('reimbursements_paid', '45.00')
            ->where('content_earned', '0.00'));
});

it('uses a fresh idempotency key for each transfer attempt so a retry is not a replay of the failure', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    $creator = reimbCreator(payoutReady: true);
    reimbFund($campaign, $brand);
    $fulfillment = reimbAuthorized($campaign, $creator, $brand);
    reimbSubmitClaim($fulfillment, $creator);

    Queue::fake();
    reimbApproveClaim($campaign, $fulfillment, $brand, '45.00');
    reimbDeliverContent($campaign, $fulfillment, $creator, $brand);

    $stripe = new ReimbursementFakeStripeHttp;
    $stripe->responses[] = [400, ['error' => ['type' => 'invalid_request_error', 'message' => 'Insufficient funds in platform balance.']]];
    ApiRequestor::setHttpClient($stripe);

    $service = app(PayoutService::class);
    $service->executeTransfer(Payout::sole());

    expect(Payout::sole()->status)->toBe('pending')
        ->and(Payout::sole()->retry_count)->toBe(1);

    // The scheduled retry goes out as a new attempt and succeeds.
    $service->executeTransfer(Payout::sole());

    $keys = array_map(
        fn (array $call): ?string => ReimbursementFakeStripeHttp::idempotencyKey($call),
        $stripe->callsTo('/v1/transfers'),
    );

    expect(Payout::sole()->status)->toBe('paid')
        ->and($keys)->toHaveCount(2)
        ->and($keys[0])->not->toBeNull()
        ->and($keys[0])->not->toBe($keys[1]);
});

// ── Cancellation ─────────────────────────────────────────────────────────

it('returns the reserve when a job is cancelled before the creator buys anything', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    reimbFund($campaign, $brand);
    $fulfillment = reimbAuthorized($campaign, reimbCreator(), $brand);
    reimbMarkLate($fulfillment);

    $this->actingAs($brand)
        ->post(route('products.brand.cancel', [$campaign, $fulfillment]), ['reason' => 'Never purchased'])
        ->assertRedirect();

    expect($fulfillment->fresh()->status)->toBe(ProductFulfillment::STATUS_CANCELLED)
        ->and($fulfillment->fresh()->reserved_amount)->toBe('0.00')
        ->and(reimbFunding($campaign)->availableAmount())->toBe('200.00');
});

it('lets the brand reject a receipt on a job cancelled after purchase, freeing the reserve', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    $creator = reimbCreator();
    reimbFund($campaign, $brand);
    $fulfillment = reimbAuthorized($campaign, $creator, $brand);
    reimbSubmitClaim($fulfillment, $creator);
    reimbMarkLate($fulfillment);

    $this->actingAs($brand)
        ->post(route('products.brand.cancel', [$campaign, $fulfillment]), ['reason' => 'No content'])
        ->assertRedirect();

    // Cancelling after purchase keeps the reserve until the receipt is settled.
    expect($fulfillment->fresh()->reserved_amount)->toBe('60.00');

    // The creator can't resubmit, so corrections are refused.
    $this->actingAs($brand)
        ->post(route('products.brand.claim.corrections', [$campaign, $fulfillment]), ['reason' => 'Fix it'])
        ->assertStatus(409);

    $this->actingAs($brand)
        ->post(route('products.brand.claim.reject', [$campaign, $fulfillment]), ['reason' => 'Content never delivered'])
        ->assertRedirect();

    expect($fulfillment->fresh()->reserved_amount)->toBe('0.00')
        ->and(reimbFunding($campaign)->availableAmount())->toBe('200.00')
        ->and(Payout::count())->toBe(0);
});

it('lets the brand approve a receipt on a job cancelled after purchase, repaying the creator straight away', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    $creator = reimbCreator();
    reimbFund($campaign, $brand);
    $fulfillment = reimbAuthorized($campaign, $creator, $brand);
    reimbSubmitClaim($fulfillment, $creator);
    reimbMarkLate($fulfillment);

    $this->actingAs($brand)
        ->post(route('products.brand.cancel', [$campaign, $fulfillment]), ['reason' => 'Product recalled'])
        ->assertRedirect();

    reimbApproveClaim($campaign, $fulfillment, $brand, '45.00');

    expect(Payout::sole()->net_amount)->toBe('45.00')
        ->and(Payout::sole()->payout_type)->toBe(Payout::TYPE_PRODUCT_REIMBURSEMENT);
});

it('refunds unreserved product funds to the brand when the campaign is cancelled, and the rest once released', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand);
    $creator = reimbCreator();

    // A real (non-stub) funding row so the refund goes through Stripe.
    ProductFunding::create([
        'campaign_id' => $campaign->id,
        'brand_profile_id' => $campaign->brand_profile_id,
        'currency' => 'USD',
        'total_funded' => '200.00',
        'stripe_payment_intent_id' => 'pi_test_fund',
        'is_stub' => false,
        'status' => ProductFunding::STATUS_FUNDED,
        'funded_at' => now(),
    ]);
    $fulfillment = reimbAuthorized($campaign, $creator, $brand); // reserves 60

    $stripe = new ReimbursementFakeStripeHttp;
    ApiRequestor::setHttpClient($stripe);

    app(CampaignService::class)->cancel($campaign->fresh());

    $refunds = $stripe->callsTo('/v1/refunds');
    expect($refunds)->toHaveCount(1)
        ->and($refunds[0]['params']['amount'])->toBe(14000)
        ->and($refunds[0]['params']['payment_intent'])->toBe('pi_test_fund')
        ->and(reimbFunding($campaign)->total_refunded)->toBe('140.00')
        ->and(reimbFunding($campaign)->total_reserved)->toBe('60.00')
        ->and(reimbFunding($campaign)->status)->not->toBe(ProductFunding::STATUS_REFUNDED);

    // The creator never bought it: cancelling the job frees the last $60,
    // which goes straight back to the brand because the campaign is cancelled.
    reimbMarkLate($fulfillment);
    $this->actingAs($brand)
        ->post(route('products.brand.cancel', [$campaign, $fulfillment]), ['reason' => 'Campaign cancelled'])
        ->assertRedirect();

    $funding = reimbFunding($campaign);
    expect($stripe->callsTo('/v1/refunds'))->toHaveCount(2)
        ->and($funding->total_refunded)->toBe('200.00')
        ->and($funding->status)->toBe(ProductFunding::STATUS_REFUNDED)
        ->and($funding->availableAmount())->toBe('0.00');
});

// ── Pitch + "either" ─────────────────────────────────────────────────────

it('uses the method the creator chose when applying to a Pitch campaign that offers either', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand, ['fulfillment_method' => CampaignProductPolicy::METHOD_EITHER], type: 'pitch');
    $creator = reimbCreator();
    reimbFund($campaign, $brand);

    $this->actingAs($creator->user)
        ->post(route('campaigns.applications.store', $campaign), [
            'accept_terms' => '1',
            'product_method' => CampaignProductPolicy::METHOD_CREATOR_PURCHASES,
        ])
        ->assertSessionHasNoErrors();

    $application = $campaign->applications()->firstOrFail();
    expect($application->product_method)->toBe(CampaignProductPolicy::METHOD_CREATOR_PURCHASES);

    $this->actingAs($brand)
        ->post(route('campaigns.applications.approve', [$campaign, $application]))
        ->assertRedirect()
        ->assertSessionHas('success');

    $fulfillment = ProductFulfillment::sole();
    expect($fulfillment->method)->toBe(CampaignProductPolicy::METHOD_CREATOR_PURCHASES)
        ->and($fulfillment->shipment_status)->toBe(ProductFulfillment::SHIPMENT_AWAITING_PURCHASE)
        ->and($fulfillment->reserved_amount)->toBe('60.00');
});

it('shows a message, not an error page, when a Pitch approval cannot be funded', function () {
    $brand = reimbBrand();
    $campaign = reimbCampaign($brand, type: 'pitch');
    $creator = reimbCreator();

    $this->actingAs($creator->user)
        ->post(route('campaigns.applications.store', $campaign), ['accept_terms' => '1']);
    $application = $campaign->applications()->firstOrFail();

    $this->actingAs($brand)
        ->post(route('campaigns.applications.approve', [$campaign, $application]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($application->fresh()->status)->toBe('pending')
        ->and(ProductFulfillment::count())->toBe(0);
});
