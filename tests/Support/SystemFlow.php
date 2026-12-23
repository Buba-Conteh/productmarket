<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use App\Models\ContentType;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Platform;
use App\Models\PlatformSetting;
use App\Models\SocialAccount;
use App\Models\User;
use Closure;
use Database\Seeders\ContentTypeSeeder;
use Database\Seeders\PlatformSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Builders for the end-to-end system flow tests in tests/Feature/SystemFlow.
 *
 * Every step goes through the real HTTP stack — routes, middleware, form
 * requests, controllers, services and (sync) queued jobs — against the
 * in-memory SQLite database from phpunit.xml. Stripe and the social platform
 * APIs are faked, so nothing leaves the machine and no stored data is touched.
 */
final class SystemFlow
{
    /** Stripe price IDs the fake brand subscriptions point at. */
    public const PLAN_PRICES = [
        'starter' => 'price_test_brand_starter',
        'growth' => 'price_test_brand_growth',
        'scale' => 'price_test_brand_scale',
    ];

    public const TIKTOK_URL = 'https://www.tiktok.com/@nova/video/7300000000000000001';

    public const YOUTUBE_URL = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    public static function boot(TestCase $test): FakeStripe
    {
        $test->seed([RoleSeeder::class, PlatformSeeder::class, ContentTypeSeeder::class]);

        Notification::fake();
        Storage::fake('public');
        Storage::fake('local');
        Http::preventStrayRequests();

        config([
            'filesystems.default' => 'local',
            'escrow.stub_mode' => true,
            'cashier.secret' => 'sk_test_system_flow_fake',
            'features.deadline_enforcement' => false,
            'features.product_fulfillment' => false,
            'social_oauth.sync.enabled' => true,
            'social_oauth.sync.stub_mode' => false,
            // The product ships TikTok-only, but the multi-platform sync and
            // payout paths stay covered for when the others are switched on.
            'social_oauth.enabled_platforms' => ['tiktok', 'instagram', 'youtube'],
            'billing.brand_plans.starter.stripe_monthly' => self::PLAN_PRICES['starter'],
            'billing.brand_plans.growth.stripe_monthly' => self::PLAN_PRICES['growth'],
            'billing.brand_plans.scale.stripe_monthly' => self::PLAN_PRICES['scale'],
        ]);

        PlatformSetting::current()->update([
            'platform_fee_pct' => '15.00',
            'min_creator_payout' => '0.00',
        ]);

        return FakeStripe::install();
    }

    // ── People ───────────────────────────────────────────────────────────

    /** An onboarded, verified brand; subscribed to $plan unless null. */
    public static function brand(?string $plan = 'scale', string $company = 'Acme Skincare'): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole('brand');

        BrandProfile::create([
            'user_id' => $user->id,
            'company_name' => $company,
            'onboarding_completed_at' => now(),
        ]);

        if ($plan !== null) {
            self::subscribe($user, $plan);
        }

        return $user;
    }

    public static function subscribe(User $user, string $plan, string $status = 'active'): void
    {
        $user->subscriptions()->create([
            'type' => 'brand',
            'stripe_id' => 'sub_test_'.Str::lower(Str::random(14)),
            'stripe_status' => $status,
            'stripe_price' => self::PLAN_PRICES[$plan],
            'quantity' => 1,
        ]);

        $user->unsetRelation('subscriptions');
    }

    /** An onboarded, verified creator; with an active Stripe Connect account unless told otherwise. */
    public static function creator(string $name = 'Nova Creator', bool $payoutReady = true): CreatorProfile
    {
        $user = User::factory()->create([
            'name' => $name,
            'email_verified_at' => now(),
            'country' => 'US',
        ]);
        $user->assignRole('creator');

        return CreatorProfile::create([
            'user_id' => $user->id,
            'display_name' => $name,
            'stripe_connect_id' => $payoutReady ? 'acct_test_'.Str::lower(Str::random(10)) : null,
            'stripe_connect_status' => $payoutReady ? 'active' : 'pending',
            'total_earned' => 0,
            'pending_earnings' => 0,
            'onboarding_completed_at' => now(),
        ]);
    }

    public static function connectPayoutAccount(CreatorProfile $creator): CreatorProfile
    {
        $creator->update([
            'stripe_connect_id' => 'acct_test_'.Str::lower(Str::random(10)),
            'stripe_connect_status' => 'active',
        ]);

        return $creator->fresh();
    }

    public static function admin(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole('admin');

        return $user;
    }

    public static function connectSocial(CreatorProfile $creator, string $slug = 'tiktok'): SocialAccount
    {
        return SocialAccount::create([
            'user_id' => $creator->user_id,
            'platform_id' => self::platform($slug)->id,
            'handle' => Str::slug($creator->display_name, '_'),
            'platform_user_id' => $slug.'_'.$creator->id,
            'oauth_token' => 'token_'.$slug,
            'follower_count' => 12000,
            'verified' => true,
        ]);
    }

    // ── Lookups ──────────────────────────────────────────────────────────

    public static function platform(string $slug = 'tiktok'): Platform
    {
        return Platform::where('slug', $slug)->firstOrFail();
    }

    public static function contentType(string $slug = 'grwm'): ContentType
    {
        return ContentType::where('slug', $slug)->firstOrFail();
    }

    // ── Campaign payloads (what the create wizard posts) ─────────────────

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function payload(string $type, array $overrides = []): array
    {
        $base = [
            'type' => $type,
            'title' => 'Summer Glow '.ucfirst($type),
            'brief' => '<p>Show your morning routine with Glow Serum.</p>',
            'requirements' => ['Show the product in the first 3 seconds', 'Mention the SPF'],
            'required_hashtags' => ['#AcmeGlow'],
            'deadline' => now()->addDays(14)->toDateString(),
            'platform_ids' => [self::platform('tiktok')->id, self::platform('instagram')->id],
            'content_type_ids' => [self::contentType('grwm')->id],
        ];

        $terms = match ($type) {
            'contest' => ['prize_amount' => '1000', 'runner_up_prize' => '250'],
            'ripple' => [
                'initial_fee' => '50',
                'rpm_rate' => '2',
                'milestone_interval' => '100000',
                'max_payout_per_creator' => '500',
                'total_budget' => '1000',
            ],
            'pitch' => [
                'product_name' => 'Glow Serum',
                'product_description' => 'Vitamin C serum, 30ml.',
                'product_url' => 'https://acme.test/glow-serum',
                'budget_cap' => '1000',
                'min_bid' => '100',
                'max_bid' => '500',
            ],
            default => [],
        };

        return [...$base, ...$terms, ...$overrides];
    }

    // ── Campaign actions (through HTTP) ──────────────────────────────────

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function createCampaign(User $brand, array $payload): Campaign
    {
        test()->actingAs($brand)
            ->post(route('campaigns.brand.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return Campaign::where('brand_profile_id', $brand->brandProfile->id)
            ->latest('id')
            ->firstOrFail();
    }

    public static function publish(User $brand, Campaign $campaign): Campaign
    {
        test()->actingAs($brand)
            ->post(route('campaigns.brand.publish', $campaign))
            ->assertRedirect(route('campaigns.brand.show', $campaign));

        return $campaign->fresh();
    }

    /**
     * Create and publish a campaign.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function launch(User $brand, string $type, array $overrides = []): Campaign
    {
        return self::publish($brand, self::createCampaign($brand, self::payload($type, $overrides)));
    }

    public static function close(User $brand, Campaign $campaign): void
    {
        test()->actingAs($brand)
            ->post(route('campaigns.brand.close', $campaign))
            ->assertRedirect();
    }

    public static function cancel(User $brand, Campaign $campaign): void
    {
        test()->actingAs($brand)
            ->post(route('campaigns.brand.cancel', $campaign))
            ->assertRedirect(route('campaigns.brand.index'));
    }

    // ── Entries & applications (through HTTP) ────────────────────────────

    /**
     * What the entry wizard posts on its final step.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function entryPayload(Campaign $campaign, array $overrides = []): array
    {
        $payload = [
            'save_draft' => '0',
            'requirements_acknowledged' => '1',
            'caption' => 'Morning routine with Glow Serum #AcmeGlow',
            'tags' => ['skincare', 'grwm'],
            'content_type_id' => self::contentType('grwm')->id,
            'platform_ids' => [self::platform('tiktok')->id],
            'video' => UploadedFile::fake()->create('entry.mp4', 512, 'video/mp4'),
        ];

        if ($campaign->type === 'pitch') {
            $payload['proposed_bid'] = '300';
            $payload['pitch_text'] = 'A 30-second demo plus a story.';
        }

        return [...$payload, ...$overrides];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function submitEntry(CreatorProfile $creator, Campaign $campaign, array $overrides = []): Entry
    {
        test()->actingAs($creator->user)
            ->post(route('entries.creator.store', $campaign), self::entryPayload($campaign, $overrides))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return Entry::where('campaign_id', $campaign->id)
            ->where('creator_profile_id', $creator->id)
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function apply(CreatorProfile $creator, Campaign $campaign, array $data = []): CampaignApplication
    {
        test()->actingAs($creator->user)
            ->post(route('campaigns.applications.store', $campaign), [
                'pitch' => 'I review skincare every week for 40k followers.',
                'proposed_rate' => '300',
                ...$data,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return CampaignApplication::where('campaign_id', $campaign->id)
            ->where('creator_profile_id', $creator->id)
            ->firstOrFail();
    }

    public static function approveApplication(User $brand, CampaignApplication $application): void
    {
        test()->actingAs($brand)
            ->post(route('campaigns.applications.approve', [$application->campaign_id, $application]))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    /** Apply, get approved, and place a bid. */
    public static function placeBid(User $brand, CreatorProfile $creator, Campaign $campaign, string $bid = '300'): Entry
    {
        self::approveApplication($brand, self::apply($creator, $campaign));

        return self::submitEntry($creator, $campaign, ['proposed_bid' => $bid]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function acceptBid(User $brand, Entry $entry, array $data = []): void
    {
        test()->actingAs($brand)
            ->post(route('entries.brand.approve-pitch', [$entry->campaign_id, $entry]), $data)
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public static function approveRipple(User $brand, Entry $entry): void
    {
        test()->actingAs($brand)
            ->post(route('entries.brand.approve-ripple', [$entry->campaign_id, $entry]))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public static function selectWinner(User $brand, Entry $entry): void
    {
        test()->actingAs($brand)
            ->post(route('entries.brand.select-winner', [$entry->campaign_id, $entry]))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    /**
     * The creator reports the content as posted ("Mark as live").
     *
     * @param  array<string, string>|null  $urls  platform slug => posted URL; defaults to a TikTok link
     */
    public static function markLive(CreatorProfile $creator, Entry $entry, ?array $urls = null): void
    {
        $urls ??= ['tiktok' => self::TIKTOK_URL];

        $platformUrls = [];
        foreach ($urls as $slug => $url) {
            $platformUrls[self::platform($slug)->id] = $url;
        }

        test()->actingAs($creator->user)
            ->post(route('entries.creator.live', $entry), ['platform_urls' => $platformUrls])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('entries.creator.show', $entry));
    }

    // ── Social API fakes ─────────────────────────────────────────────────

    /**
     * Queue TikTok video-list replies: an int is a view count, 'error' an HTTP 500.
     */
    public static function fakeTikTokViews(int|string ...$replies): void
    {
        $sequence = Http::sequence();

        foreach ($replies as $reply) {
            if ($reply === 'error') {
                $sequence->push(['error' => ['code' => 'internal_error', 'message' => 'Service unavailable']], 500);

                continue;
            }

            $sequence->push([
                'data' => ['videos' => [['id' => '7300000000000000001', 'view_count' => $reply, 'comment_count' => 42]]],
                'error' => ['code' => 'ok'],
            ]);
        }

        Http::fake(['open.tiktokapis.com/*' => $sequence]);
    }

    public static function fakeYouTubeViews(int ...$counts): void
    {
        $sequence = Http::sequence();

        foreach ($counts as $count) {
            $sequence->push(['items' => [['statistics' => ['viewCount' => (string) $count]]]]);
        }

        Http::fake(['www.googleapis.com/youtube/v3/videos*' => $sequence]);
    }

    // ── Real (non-stub) escrow against the fake Stripe ───────────────────

    /**
     * Switch escrow to real charging and give the brand a Stripe customer with a
     * default card. Each PaymentIntent ID is returned by one escrow charge, in order.
     */
    public static function useRealEscrow(User $brand, string ...$paymentIntentIds): FakeStripe
    {
        config(['escrow.stub_mode' => false]);
        $brand->forceFill(['stripe_id' => 'cus_test_brand'])->save();

        $stripe = FakeStripe::current();
        $stripe->replyAlways('/v1/customers/cus_test_brand', [
            'id' => 'cus_test_brand',
            'object' => 'customer',
            'default_source' => null,
            'invoice_settings' => [
                'default_payment_method' => [
                    'id' => 'pm_test_visa',
                    'object' => 'payment_method',
                    'type' => 'card',
                    'customer' => 'cus_test_brand',
                    'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030],
                ],
            ],
        ]);

        foreach ($paymentIntentIds as $id) {
            $stripe->replyOnce('/v1/payment_intents', [
                'id' => $id,
                'object' => 'payment_intent',
                'status' => 'succeeded',
                'currency' => 'usd',
                'customer' => 'cus_test_brand',
            ]);
        }

        return $stripe;
    }

    // ── Assertions ───────────────────────────────────────────────────────

    /**
     * Assert a request is refused with an HTTP error carrying this exact message.
     */
    public static function expectAbort(int $status, string $message, Closure $request): void
    {
        test()->withoutExceptionHandling();

        try {
            $request();
            test()->fail("Expected the request to be refused with HTTP {$status}.");
        } catch (HttpException $e) {
            // withoutExceptionHandling() re-throws a 404 as "METHOD url" at every
            // middleware layer; the original abort() message is at the bottom.
            $original = $e;
            while ($original instanceof NotFoundHttpException && $original->getPrevious() instanceof HttpException) {
                $original = $original->getPrevious();
            }

            expect($e->getStatusCode())->toBe($status)
                ->and($original->getMessage())->toBe($message);
        } finally {
            test()->withExceptionHandling();
        }
    }
}
