<?php

declare(strict_types=1);

use App\Jobs\ProcessPayoutJob;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Industry;
use App\Models\Payout;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\PayoutSendCodeIssued;
use App\Services\CreatorWalletService;
use App\Services\PayoutService;
use App\Services\StripeConnectService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Stripe\Account;
use Tests\Support\FakeStripe;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    config(['cashier.secret' => 'sk_test_fake']);
});

function payoutCreator(array $attributes = []): CreatorProfile
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('creator');

    return CreatorProfile::create([
        'user_id' => $user->id,
        'display_name' => 'Payout Creator',
        'stripe_connect_status' => 'pending',
        'total_earned' => 0,
        'pending_earnings' => 0,
        'onboarding_completed_at' => now(),
        ...$attributes,
    ]);
}

function payoutFor(CreatorProfile $creator, array $attributes = []): Payout
{
    $brandUser = User::factory()->create();
    $industry = Industry::firstOrCreate(['slug' => 'retail'], ['name' => 'Retail', 'is_active' => true, 'sort_order' => 1]);
    $brand = BrandProfile::create([
        'user_id' => $brandUser->id,
        'company_name' => 'Payout Co',
        'industry_id' => $industry->id,
        'onboarding_completed_at' => now(),
    ]);

    $campaign = Campaign::create([
        'brand_profile_id' => $brand->id,
        'type' => 'contest',
        'title' => 'Payout Campaign',
        'brief' => '<p>Brief</p>',
        'requirements' => [],
        'required_hashtags' => [],
        'target_regions' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'completed',
        'published_at' => now(),
    ]);

    $entry = Entry::create([
        'campaign_id' => $campaign->id,
        'creator_profile_id' => $creator->id,
        'type' => 'contest',
        'status' => 'won',
        'tags' => [],
    ]);

    return Payout::create([
        'entry_id' => $entry->id,
        'creator_profile_id' => $creator->id,
        'campaign_id' => $campaign->id,
        'gross_amount' => '100.00',
        'platform_fee' => '15.00',
        'net_amount' => '85.00',
        'payout_type' => 'contest_prize',
        'status' => 'pending',
        'retry_count' => 0,
        ...$attributes,
    ]);
}

function stripeAccount(string $id, bool $submitted, string $transfers): Account
{
    return Account::constructFrom([
        'id' => $id,
        'object' => 'account',
        'details_submitted' => $submitted,
        'capabilities' => ['transfers' => $transfers],
    ]);
}

it('holds a payout instead of failing it when the creator has no payout account', function () {
    $creator = payoutCreator(['pending_earnings' => 85]);
    $payout = payoutFor($creator);

    app(PayoutService::class)->executeTransfer($payout);
    app(PayoutService::class)->executeTransfer($payout->fresh());

    $payout->refresh();
    expect($payout->status)->toBe('pending')
        ->and($payout->retry_count)->toBe(0)
        ->and($payout->failure_reason)->toBe(Payout::AWAITING_ACCOUNT_REASON)
        ->and((float) $creator->fresh()->pending_earnings)->toBe(85.0);
});

it('releases held payouts and restores legacy failures when the account becomes active', function () {
    Queue::fake();

    $creator = payoutCreator(['stripe_connect_id' => 'acct_123', 'pending_earnings' => 85]);
    $held = payoutFor($creator, ['failure_reason' => Payout::AWAITING_ACCOUNT_REASON]);
    $legacy = payoutFor($creator, [
        'status' => 'failed',
        'retry_count' => 2,
        'failure_reason' => Payout::LEGACY_INACTIVE_ACCOUNT_REASON,
    ]);

    $status = app(StripeConnectService::class)
        ->applyAccountStatus($creator, stripeAccount('acct_123', true, 'active'));

    expect($status)->toBe('active')
        ->and($legacy->fresh()->status)->toBe('pending')
        ->and($legacy->fresh()->retry_count)->toBe(0)
        // The legacy failure had been subtracted from pending_earnings — it is added back.
        ->and((float) $creator->fresh()->pending_earnings)->toBe(170.0);

    Queue::assertPushed(ProcessPayoutJob::class, 2);
    Queue::assertPushed(ProcessPayoutJob::class, fn ($job) => $job->payoutId === $held->id);
});

it('marks an account restricted while Stripe still needs details', function () {
    $creator = payoutCreator(['stripe_connect_id' => 'acct_456']);

    $status = app(StripeConnectService::class)
        ->applyAccountStatus($creator, stripeAccount('acct_456', true, 'inactive'));

    expect($status)->toBe('restricted')
        ->and($creator->fresh()->stripe_connect_status)->toBe('restricted');
});

it('builds wallet figures that match the payout rows', function () {
    $creator = payoutCreator();
    payoutFor($creator, ['status' => 'paid', 'net_amount' => '85.00', 'paid_at' => now()]);
    payoutFor($creator, ['status' => 'pending', 'net_amount' => '42.50']);
    payoutFor($creator, ['status' => 'failed', 'net_amount' => '10.00']);

    $summary = app(CreatorWalletService::class)->summary($creator);

    expect($summary->totalEarned)->toBe('85.00')
        ->and($summary->pending)->toBe('42.50')
        ->and($summary->awaitingAccount)->toBe('42.50')
        ->and($summary->failed)->toBe('10.00')
        ->and($summary->paidCount)->toBe(1)
        ->and($summary->pendingCount)->toBe(1);
});

it('shows the same figures on the wallet page', function () {
    $creator = payoutCreator();
    payoutFor($creator, ['status' => 'paid', 'paid_at' => now()]);
    payoutFor($creator, ['status' => 'pending', 'failure_reason' => Payout::AWAITING_ACCOUNT_REASON]);

    $this->actingAs($creator->user)
        ->get('/wallet')
        ->assertInertia(fn ($page) => $page
            ->component('creator/earnings')
            ->where('total_earned', '85.00')
            ->where('pending_earnings', '85.00')
            ->where('awaiting_account', '85.00')
            ->where('stripe_connect_status', null)
            ->where('payouts.data', fn ($rows) => collect($rows)->firstWhere('status', 'pending')['awaiting_account'] === true
                && collect($rows)->firstWhere('status', 'paid')['awaiting_account'] === false));
});

it('lets an onboarded creator open the payout account settings page', function () {
    $creator = payoutCreator();

    $this->actingAs($creator->user)
        ->get('/settings/payout-account')
        ->assertInertia(fn ($page) => $page
            ->component('settings/payout-account')
            ->where('account.connected', false)
            ->where('account.status', null));
});

it('updates the account from a signed Connect webhook', function () {
    Queue::fake();
    config(['services.stripe.connect_webhook_secret' => 'whsec_test']);

    $creator = payoutCreator(['stripe_connect_id' => 'acct_789']);
    payoutFor($creator, ['failure_reason' => Payout::AWAITING_ACCOUNT_REASON]);

    $payload = json_encode([
        'id' => 'evt_1',
        'object' => 'event',
        'type' => 'account.updated',
        'data' => ['object' => [
            'id' => 'acct_789',
            'object' => 'account',
            'details_submitted' => true,
            'capabilities' => ['transfers' => 'active'],
        ]],
    ]);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

    $this->call('POST', '/stripe/connect/webhook', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload)->assertOk();

    expect($creator->fresh()->stripe_connect_status)->toBe('active');
    Queue::assertPushed(ProcessPayoutJob::class, 1);
});

it('rejects a Connect webhook with a bad signature', function () {
    config(['services.stripe.connect_webhook_secret' => 'whsec_test']);

    $this->call('POST', '/stripe/connect/webhook', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => 't=1,v1=bad',
        'CONTENT_TYPE' => 'application/json',
    ], '{}')->assertStatus(400);
});

function payoutAdmin(): User
{
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('admin');

    return $admin;
}

/** Ask for a code as the admin and return the one that was emailed. */
function requestPayoutCode(User $admin, Payout $payout): string
{
    test()->actingAs($admin)
        ->post("/admin/payouts/{$payout->id}/send-code")
        ->assertSessionHasNoErrors();

    return Notification::sent($admin, PayoutSendCodeIssued::class)->last()->code;
}

function wrongPayoutCode(string $code): string
{
    return $code === '000000' ? '111111' : '000000';
}

describe('admin sends a pending payout', function () {
    beforeEach(function () {
        Queue::fake();
        Notification::fake();
        $this->stripe = FakeStripe::install();
        $this->creator = payoutCreator([
            'stripe_connect_id' => 'acct_1',
            'stripe_connect_status' => 'active',
            'pending_earnings' => 85,
        ]);
        $this->admin = payoutAdmin();
    });

    afterEach(fn () => FakeStripe::uninstall());

    it('transfers it at once, even below the minimum payout', function () {
        PlatformSetting::current()->update(['min_creator_payout' => 500]);
        $payout = payoutFor($this->creator);
        $code = requestPayoutCode($this->admin, $payout);

        expect($this->stripe->calls)->toBeEmpty();

        $this->post("/admin/payouts/{$payout->id}/send", ['code' => $code])
            ->assertSessionHas('success');

        $transfers = $this->stripe->callsTo('/v1/transfers', 'POST');

        expect($payout->fresh()->status)->toBe('paid')
            ->and($transfers)->toHaveCount(1)
            ->and($transfers[0]['params']['amount'])->toBe(8500)
            ->and($transfers[0]['params']['destination'])->toBe('acct_1')
            ->and((float) $this->creator->fresh()->pending_earnings)->toBe(0.0);
    });

    it('never pays the same payout twice', function () {
        $payout = payoutFor($this->creator);
        $code = requestPayoutCode($this->admin, $payout);

        $this->post("/admin/payouts/{$payout->id}/send", ['code' => $code]);
        $this->post("/admin/payouts/{$payout->id}/send", ['code' => $code])
            ->assertSessionHas('error');

        expect($this->stripe->callsTo('/v1/transfers', 'POST'))->toHaveCount(1);
    });

    it('shows why Stripe refused it, keeps the automatic retry and uses up the code', function () {
        $this->stripe->replyOnce('/v1/transfers', ['error' => [
            'type' => 'invalid_request_error',
            'message' => 'Insufficient funds.',
        ]], 400);
        $payout = payoutFor($this->creator);
        $code = requestPayoutCode($this->admin, $payout);

        $this->post("/admin/payouts/{$payout->id}/send", ['code' => $code])
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Insufficient funds.'));

        expect($payout->fresh()->status)->toBe('pending');
        Queue::assertPushed(ProcessPayoutJob::class, 1);

        $this->post("/admin/payouts/{$payout->id}/send", ['code' => $code])
            ->assertSessionHasErrors('code');

        expect($this->stripe->callsTo('/v1/transfers', 'POST'))->toHaveCount(1);
    });

    it('does nothing when the creator has no active payout account', function () {
        $this->creator->update(['stripe_connect_status' => 'restricted']);
        $payout = payoutFor($this->creator);

        $this->actingAs($this->admin)
            ->post("/admin/payouts/{$payout->id}/send-code")
            ->assertSessionHasErrors('code');
        $this->post("/admin/payouts/{$payout->id}/send", ['code' => '123456'])
            ->assertSessionHas('error');

        Notification::assertNothingSent();
        expect($payout->fresh()->status)->toBe('pending')
            ->and($this->stripe->calls)->toBeEmpty();
    });

    it('is only for admins', function () {
        $payout = payoutFor($this->creator);

        foreach (['send-code', 'send'] as $action) {
            $this->actingAs($this->creator->user)
                ->post("/admin/payouts/{$payout->id}/{$action}", ['code' => '123456'])
                ->assertForbidden();
        }

        Notification::assertNothingSent();
        expect($payout->fresh()->status)->toBe('pending');
    });

    it('sends nothing without the right code', function () {
        $payout = payoutFor($this->creator);
        $wrong = wrongPayoutCode(requestPayoutCode($this->admin, $payout));

        foreach ([[], ['code' => $wrong]] as $data) {
            $this->post("/admin/payouts/{$payout->id}/send", $data)
                ->assertSessionHasErrors('code');
        }

        expect($payout->fresh()->status)->toBe('pending')
            ->and($this->stripe->calls)->toBeEmpty();
    });

    it('rejects a code issued for another payout or another admin', function () {
        $payout = payoutFor($this->creator);
        $other = Payout::create([
            ...$payout->only(['creator_profile_id', 'campaign_id', 'gross_amount', 'platform_fee', 'net_amount', 'status', 'retry_count']),
            'payout_type' => 'referral_bonus',
        ]);
        $code = requestPayoutCode($this->admin, $payout);

        $this->post("/admin/payouts/{$other->id}/send", ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->actingAs(payoutAdmin())
            ->post("/admin/payouts/{$payout->id}/send", ['code' => $code])
            ->assertSessionHasErrors('code');

        expect($this->stripe->calls)->toBeEmpty();
    });

    it('rejects an expired code', function () {
        $payout = payoutFor($this->creator);
        $code = requestPayoutCode($this->admin, $payout);

        $this->travel(11)->minutes();

        $this->post("/admin/payouts/{$payout->id}/send", ['code' => $code])
            ->assertSessionHasErrors('code');

        expect($this->stripe->calls)->toBeEmpty();
    });

    it('stops accepting a code after five wrong guesses', function () {
        $payout = payoutFor($this->creator);
        $code = requestPayoutCode($this->admin, $payout);

        foreach (range(1, 5) as $ignored) {
            $this->post("/admin/payouts/{$payout->id}/send", ['code' => wrongPayoutCode($code)]);
        }

        $this->post("/admin/payouts/{$payout->id}/send", ['code' => $code])
            ->assertSessionHasErrors('code');

        expect($this->stripe->calls)->toBeEmpty();
    });

    it('limits how many codes an admin can request', function () {
        $payout = payoutFor($this->creator);

        foreach (range(1, 5) as $ignored) {
            requestPayoutCode($this->admin, $payout);
        }

        $this->post("/admin/payouts/{$payout->id}/send-code")
            ->assertSessionHasErrors('code');

        Notification::assertSentToTimes($this->admin, PayoutSendCodeIssued::class, 5);
    });
});

describe('admin retries a failed payout', function () {
    beforeEach(function () {
        Queue::fake();
        Notification::fake();
        $this->admin = payoutAdmin();
        $this->creator = payoutCreator(['stripe_connect_id' => 'acct_1', 'stripe_connect_status' => 'active']);
        $this->payout = payoutFor($this->creator, ['status' => 'failed', 'retry_count' => 2, 'failure_reason' => 'Insufficient funds']);
    });

    it('queues it again once the emailed code is entered', function () {
        $code = requestPayoutCode($this->admin, $this->payout);

        $this->post("/admin/payouts/{$this->payout->id}/retry", ['code' => $code])
            ->assertSessionHas('success');

        expect($this->payout->fresh()->status)->toBe('pending')
            ->and((float) $this->creator->fresh()->pending_earnings)->toBe(85.0);
        Queue::assertPushed(ProcessPayoutJob::class, 1);
    });

    it('does nothing without the right code', function () {
        $wrong = wrongPayoutCode(requestPayoutCode($this->admin, $this->payout));

        foreach ([[], ['code' => $wrong]] as $data) {
            $this->post("/admin/payouts/{$this->payout->id}/retry", $data)
                ->assertSessionHasErrors('code');
        }

        expect($this->payout->fresh()->status)->toBe('failed');
        Queue::assertNothingPushed();
    });

    it('still works when the creator has no active payout account', function () {
        $this->creator->update(['stripe_connect_status' => 'restricted']);
        $code = requestPayoutCode($this->admin, $this->payout);

        $this->post("/admin/payouts/{$this->payout->id}/retry", ['code' => $code])
            ->assertSessionHas('success');

        expect($this->payout->fresh()->failure_reason)->toBe(Payout::AWAITING_ACCOUNT_REASON);
    });
});
