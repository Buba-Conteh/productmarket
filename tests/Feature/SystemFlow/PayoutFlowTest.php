<?php

declare(strict_types=1);

use App\Jobs\ProcessPayoutJob;
use App\Jobs\ReleaseHeldPayoutsJob;
use App\Jobs\SyncAllLiveEntriesJob;
use App\Models\Payout;
use App\Models\PlatformSetting;
use App\Notifications\PayoutFailureAlert;
use App\Notifications\PayoutProcessed;
use App\Notifications\PayoutSendCodeIssued;
use App\Services\PayoutSendCodeService;
use App\Services\PayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

/*
| System flow — payouts: fee snapshot, transfers to Stripe Connect, held
| payouts, retries and admin recovery.
*/

uses(RefreshDatabase::class);

beforeEach(fn () => Flow::boot($this));
afterEach(fn () => FakeStripe::uninstall());

/** What the admin settings form posts, with one value changed. */
function adminSettings(array $overrides = []): array
{
    return [
        'platform_fee_pct' => '15',
        'contest_split_first' => '50',
        'contest_split_second' => '25',
        'contest_split_third' => '15',
        'contest_split_pool' => '10',
        'min_creator_payout' => '0',
        'referral_creator_bonus' => '10',
        'referral_brand_credit' => '50',
        ...$overrides,
    ];
}

it('keeps the fee a campaign was created with when the admin changes the platform fee', function () {
    $brand = Flow::brand();
    $before = Flow::launch($brand, 'contest', ['title' => 'Created at 15%']);

    $this->actingAs(Flow::admin())
        ->put(route('admin.settings.update'), adminSettings(['platform_fee_pct' => '20']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Platform settings saved.');
    expect(PlatformSetting::current()->platform_fee_pct)->toBe('20.00');

    $after = Flow::launch($brand, 'contest', ['title' => 'Created at 20%']);

    Flow::selectWinner($brand, Flow::submitEntry(Flow::creator('Ava'), $before));
    Flow::selectWinner($brand, Flow::submitEntry(Flow::creator('Ben'), $after));

    $old = Payout::where('campaign_id', $before->id)->where('payout_type', 'contest_prize')->sole();
    $new = Payout::where('campaign_id', $after->id)->where('payout_type', 'contest_prize')->sole();

    expect($before->fresh()->platform_fee_pct)->toBe('15.00')
        ->and([$old->platform_fee, $old->net_amount])->toBe(['150.00', '850.00'])
        ->and($after->fresh()->platform_fee_pct)->toBe('20.00')
        ->and([$new->platform_fee, $new->net_amount])->toBe(['200.00', '800.00']);
});

it('holds a winner’s prize until they connect a payout account, then sends it', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest', ['runner_up_prize' => null]);
    $creator = Flow::creator('No Bank Yet', payoutReady: false);
    $entry = Flow::submitEntry($creator, $campaign);

    Flow::selectWinner($brand, $entry);

    $payout = Payout::sole();
    expect($payout->status)->toBe('pending')
        ->and($payout->failure_reason)->toBe(Payout::AWAITING_ACCOUNT_REASON)
        ->and($creator->fresh()->pending_earnings)->toBe('850.00')
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toBeEmpty();

    $this->actingAs($creator->user)->get(route('creator.earnings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('creator/earnings')
            ->where('awaiting_account', '850.00')
            ->where('pending_earnings', '850.00')
            ->where('stripe_connect_status', null)
            ->where('payouts.data.0.awaiting_account', true));

    // The hourly release job leaves it alone: there is still nowhere to send it.
    ReleaseHeldPayoutsJob::dispatchSync();
    expect($payout->fresh()->status)->toBe('pending');

    // The creator finishes Stripe onboarding; held payouts are released.
    $creator = Flow::connectPayoutAccount($creator);
    expect(app(PayoutService::class)->releaseHeldPayouts($creator))->toBe(1);

    expect($payout->fresh()->status)->toBe('paid')
        ->and($payout->fresh()->failure_reason)->toBeNull()
        ->and($creator->fresh()->pending_earnings)->toBe('0.00')
        ->and($creator->fresh()->total_earned)->toBe('850.00')
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(1)
        ->and(FakeStripe::current()->callsTo('/v1/transfers')[0]['params']['destination'])->toBe($creator->stripe_connect_id);
    Notification::assertSentTo($creator->user, PayoutProcessed::class);
});

it('holds payouts below the minimum payout and pays larger ones straight away', function () {
    PlatformSetting::current()->update(['min_creator_payout' => '100.00']);
    $brand = Flow::brand();

    // $50 Ripple fee → $42.50 net: below the $100 minimum, held.
    $ripple = Flow::launch($brand, 'ripple');
    $small = Flow::creator('Small Sam');
    Flow::approveRipple($brand, Flow::submitEntry($small, $ripple));

    $held = Payout::sole();
    expect($held->status)->toBe('pending')
        ->and($held->failure_reason)->toBeNull()
        ->and($small->fresh()->pending_earnings)->toBe('42.50')
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toBeEmpty();

    ReleaseHeldPayoutsJob::dispatchSync();
    expect($held->fresh()->status)->toBe('pending');

    // $1,000 prize → $850 net: paid at once.
    $contest = Flow::launch($brand, 'contest', ['runner_up_prize' => null]);
    Flow::selectWinner($brand, Flow::submitEntry(Flow::creator('Big Bea'), $contest));

    expect(Payout::where('payout_type', 'contest_prize')->sole()->status)->toBe('paid')
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(1);
});

it('sends every held payout once the creator’s balance reaches the minimum payout', function () {
    PlatformSetting::current()->update(['min_creator_payout' => '100.00']);
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);            // $42.50 net: held
    Flow::markLive($creator, $entry);

    expect(Payout::sole()->status)->toBe('pending');

    Flow::fakeTikTokViews(100_000);
    SyncAllLiveEntriesJob::dispatchSync();          // $170 net milestone: balance $212.50

    expect(Payout::pluck('status')->unique()->all())->toBe(['paid'])
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(2)
        ->and($creator->fresh()->pending_earnings)->toBe('0.00')
        ->and($creator->fresh()->total_earned)->toBe('212.50');
});

it('sends a released payout on its automatic retry, even once the balance is back below the minimum', function () {
    PlatformSetting::current()->update(['min_creator_payout' => '100.00']);
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);            // $42.50 net: held
    Flow::markLive($creator, $entry);
    $held = Payout::sole();

    // The milestone's transfer goes through and releases the held fee, whose
    // first transfer is declined. Its retry comes after the milestone was
    // paid, when the balance ($42.50) is below the minimum again.
    FakeStripe::current()
        ->replyOnce('/v1/transfers', ['id' => 'tr_test_milestone', 'object' => 'transfer'])
        ->replyOnce('/v1/transfers', ['error' => ['type' => 'invalid_request_error', 'message' => 'Insufficient platform balance.']], 400);

    Flow::fakeTikTokViews(100_000);
    SyncAllLiveEntriesJob::dispatchSync();          // $170 net milestone: balance $212.50

    $held->refresh();
    expect($held->status)->toBe('paid')
        ->and($held->retry_count)->toBe(1)
        ->and($held->transfer_attempts)->toBe(2)
        ->and(Payout::pluck('status')->unique()->all())->toBe(['paid'])
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(3)
        ->and($creator->fresh()->pending_earnings)->toBe('0.00')
        ->and($creator->fresh()->total_earned)->toBe('212.50');
});

it('settles a $0 payout without a Stripe transfer, and always sends Stripe the amount', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest', ['runner_up_prize' => null]);
    $entry = Flow::submitEntry(Flow::creator(), $campaign);
    $zero = app(PayoutService::class)->createPayout($entry, 'contest_prize', '0.00');

    ProcessPayoutJob::dispatchSync($zero->id);

    expect($zero->fresh()->status)->toBe('paid')
        ->and($zero->fresh()->stripe_transfer_id)->toBeNull()
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toBeEmpty()
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('0.00');

    Flow::selectWinner($brand, $entry->fresh());
    $transfers = FakeStripe::current()->callsTo('/v1/transfers');
    expect($transfers)->toHaveCount(1)
        ->and($transfers[0]['params']['amount'])->toBe(85000);
});

it('moves escrow on to partially and then fully released as payouts go out', function () {
    $brand = Flow::brand();

    $ripple = Flow::launch($brand, 'ripple');
    Flow::approveRipple($brand, Flow::submitEntry(Flow::creator('Ava'), $ripple));
    expect($ripple->escrowTransaction()->first()->status)->toBe('partially_released')
        ->and($ripple->escrowTransaction()->first()->fully_released_at)->toBeNull();

    $contest = Flow::launch($brand, 'contest', ['runner_up_prize' => null]);
    Flow::selectWinner($brand, Flow::submitEntry(Flow::creator('Ben'), $contest));

    $escrow = $contest->escrowTransaction()->first();
    expect($escrow->total_released)->toBe($escrow->total_held)
        ->and($escrow->status)->toBe('fully_released')
        ->and($escrow->fully_released_at)->not->toBeNull();
});

it('retries a failed transfer once, then marks it failed, alerts admins and lets an admin retry it', function () {
    $admin = Flow::admin();
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest', ['runner_up_prize' => null]);
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);

    $declined = ['error' => ['type' => 'invalid_request_error', 'message' => 'Insufficient platform balance.']];
    FakeStripe::current()->replyOnce('/v1/transfers', $declined, 400)->replyOnce('/v1/transfers', $declined, 400);

    // The sync queue runs the 15-minute retry immediately, so both attempts happen here.
    Flow::selectWinner($brand, $entry);

    $payout = Payout::sole();
    expect($payout->status)->toBe('failed')
        ->and($payout->retry_count)->toBe(2)
        ->and($payout->transfer_attempts)->toBe(2)
        ->and($payout->failure_reason)->toBe('Insufficient platform balance.')
        ->and($creator->fresh()->pending_earnings)->toBe('0.00')
        ->and($creator->fresh()->total_earned)->toBe('0.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('0.00');
    Notification::assertSentTo($admin, PayoutFailureAlert::class);
    Notification::assertNotSentTo($creator->user, PayoutProcessed::class);

    $attempts = FakeStripe::current()->callsTo('/v1/transfers');
    expect(array_map(FakeStripe::idempotencyKey(...), $attempts))
        ->toBe(["payout_transfer_{$payout->id}_1", "payout_transfer_{$payout->id}_2"]);

    // An admin retries it from the payouts screen, with the code emailed to them.
    $this->actingAs($admin)
        ->post(route('admin.payouts.send-code', $payout))
        ->assertSessionHasNoErrors();
    $code = Notification::sent($admin, PayoutSendCodeIssued::class)->sole()->code;
    $this->actingAs($admin)
        ->post(route('admin.payouts.retry', $payout), ['code' => $code])
        ->assertSessionHas('success', 'Payout queued for transfer.');

    $payout->refresh();
    expect($payout->status)->toBe('paid')
        ->and($payout->transfer_attempts)->toBe(3)
        ->and(FakeStripe::idempotencyKey(FakeStripe::current()->callsTo('/v1/transfers')[2]))->toBe("payout_transfer_{$payout->id}_3")
        ->and($creator->fresh()->total_earned)->toBe('850.00')
        ->and($creator->fresh()->pending_earnings)->toBe('0.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('1000.00');

    // Only failed payouts can be retried.
    $this->actingAs($admin)
        ->post(route('admin.payouts.retry', $payout), ['code' => $code])
        ->assertSessionHas('error', 'Only failed payouts can be retried.');
    $this->actingAs($brand)->post(route('admin.payouts.retry', $payout))->assertForbidden();
    expect(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(3);
});

/** A contest prize payout that Stripe refused twice, so it is failed. */
function failedPayout(): Payout
{
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest', ['runner_up_prize' => null]);
    $entry = Flow::submitEntry(Flow::creator(), $campaign);

    $declined = ['error' => ['type' => 'invalid_request_error', 'message' => 'Insufficient platform balance.']];
    FakeStripe::current()->replyOnce('/v1/transfers', $declined, 400)->replyOnce('/v1/transfers', $declined, 400);

    Flow::selectWinner($brand, $entry);

    return Payout::sole();
}

it('lets an admin retry a payout without a code when the emailed code is turned off', function () {
    config(['payouts.require_send_code' => false]);
    $admin = Flow::admin();
    $payout = failedPayout();

    $this->actingAs($admin)
        ->get(route('admin.payouts.index'))
        ->assertInertia(fn (Assert $page) => $page->where('code_required', false));

    $this->actingAs($admin)
        ->post(route('admin.payouts.retry', $payout))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Payout queued for transfer.');

    expect($payout->fresh()->status)->toBe('paid');
    Notification::assertNotSentTo($admin, PayoutSendCodeIssued::class);
});

it('still asks for the emailed code in production, even when it is turned off', function () {
    $codes = app(PayoutSendCodeService::class);

    config(['payouts.require_send_code' => true]);
    expect($codes->required())->toBeTrue();

    config(['payouts.require_send_code' => false]);
    expect($codes->required())->toBeFalse();

    // Switching the environment over HTTP would also switch CSRF back on,
    // so the production rule is checked on the service the controller uses.
    app()['env'] = 'production';
    expect($codes->required())->toBeTrue();
    app()['env'] = 'testing';
});

it('rejects a retry without a code while the emailed code is required', function () {
    $admin = Flow::admin();
    $payout = failedPayout();

    $this->actingAs($admin)
        ->post(route('admin.payouts.retry', $payout))
        ->assertSessionHasErrors('code');

    expect($payout->fresh()->status)->toBe('failed');
});

it('never transfers the same payout twice', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest', ['runner_up_prize' => null]);
    Flow::selectWinner($brand, Flow::submitEntry(Flow::creator(), $campaign));
    $payout = Payout::sole();

    ProcessPayoutJob::dispatchSync($payout->id);
    app(PayoutService::class)->executeTransfer($payout->fresh());
    app(PayoutService::class)->releaseHeldPayouts($payout->creator);

    expect(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(1)
        ->and($payout->fresh()->transfer_attempts)->toBe(1)
        ->and($payout->creator->fresh()->total_earned)->toBe('850.00');
});

it('splits gross into platform fee and creator net to the cent', function (string $gross, string $fee, string $net) {
    $amounts = app(PayoutService::class)->calculateAmounts($gross, '15.00');

    expect([$amounts->gross, $amounts->fee, $amounts->net])->toBe([$gross, $fee, $net])
        ->and(bcadd($amounts->fee, $amounts->net, 2))->toBe($gross);
})->with([
    ['1000.00', '150.00', '850.00'],
    ['250.00', '37.50', '212.50'],
    ['300.00', '45.00', '255.00'],
    ['200.00', '30.00', '170.00'],
    ['50.00', '7.50', '42.50'],
    ['333.33', '50.00', '283.33'],
    ['19.99', '3.00', '16.99'],
    ['0.01', '0.00', '0.01'],
    // A fee of exactly half a cent rounds up; the creator gets the rest.
    ['0.10', '0.02', '0.08'],
    ['1.10', '0.17', '0.93'],
    ['12.30', '1.85', '10.45'],
    ['99.90', '14.99', '84.91'],
]);
