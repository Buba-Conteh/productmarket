<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Models\EscrowTransaction;
use App\Notifications\CampaignCancelled;
use App\Notifications\CampaignClosed;
use App\Services\CampaignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

/*
| System flow — campaign lifecycle (brand side): create → publish/escrow →
| edit → close / reopen / cancel, plus what creators can see.
*/

uses(RefreshDatabase::class);

beforeEach(fn () => Flow::boot($this));
afterEach(fn () => FakeStripe::uninstall());

// ── Creation ─────────────────────────────────────────────────────────────

it('creates a draft of each campaign type with its own terms and a fee snapshot', function (string $type, array $terms) {
    $brand = Flow::brand();

    $campaign = Flow::createCampaign($brand, Flow::payload($type));

    expect($campaign->status)->toBe('draft')
        ->and($campaign->type)->toBe($type)
        ->and($campaign->platform_fee_pct)->toBe('15.00')
        ->and($campaign->published_at)->toBeNull()
        ->and($campaign->platforms()->pluck('slug')->sort()->values()->all())->toBe(['instagram', 'tiktok'])
        ->and($campaign->contentTypes()->pluck('slug')->all())->toBe(['grwm'])
        ->and($campaign->requirements)->toHaveCount(2)
        ->and($campaign->required_hashtags)->toBe(['#AcmeGlow'])
        ->and(EscrowTransaction::count())->toBe(0);

    $details = match ($type) {
        'contest' => $campaign->contestDetails,
        'ripple' => $campaign->rippleDetails,
        'pitch' => $campaign->pitchDetails,
    };

    foreach ($terms as $column => $value) {
        expect($details->{$column})->toBe($value);
    }
})->with([
    'contest' => ['contest', ['prize_amount' => '1000.00', 'runner_up_prize' => '250.00']],
    'ripple' => ['ripple', [
        'initial_fee' => '50.00',
        'rpm_rate' => '2.00',
        'milestone_interval' => 100000,
        'max_payout_per_creator' => '500.00',
        'total_budget' => '1000.00',
        'budget_spent' => '0.00',
    ]],
    'pitch' => ['pitch', [
        'product_name' => 'Glow Serum',
        'budget_cap' => '1000.00',
        'min_bid' => '100.00',
        'max_bid' => '500.00',
    ]],
]);

it('rejects incomplete or inconsistent campaign terms', function (string $type, array $overrides, string $field) {
    $this->actingAs(Flow::brand())
        ->post(route('campaigns.brand.store'), Flow::payload($type, $overrides))
        ->assertSessionHasErrors($field);

    expect(Campaign::count())->toBe(0);
})->with([
    'contest without a prize' => ['contest', ['prize_amount' => null], 'prize_amount'],
    'contest prize under $1' => ['contest', ['prize_amount' => '0'], 'prize_amount'],
    'negative runner-up prize' => ['contest', ['runner_up_prize' => '-5'], 'runner_up_prize'],
    'ripple without a budget' => ['ripple', ['total_budget' => null], 'total_budget'],
    'ripple RPM of zero' => ['ripple', ['rpm_rate' => '0'], 'rpm_rate'],
    'ripple milestone under 1,000 views' => ['ripple', ['milestone_interval' => '500'], 'milestone_interval'],
    'pitch without a product' => ['pitch', ['product_name' => ''], 'product_name'],
    'pitch max bid below min bid' => ['pitch', ['min_bid' => '300', 'max_bid' => '100'], 'max_bid'],
    'pitch product link that is not a URL' => ['pitch', ['product_url' => 'not a link'], 'product_url'],
    'no platform selected' => ['contest', ['platform_ids' => []], 'platform_ids'],
    'unknown platform' => ['contest', ['platform_ids' => ['01JUNKNOWNPLATFORM00000000']], 'platform_ids.0'],
    'deadline in the past' => ['contest', ['deadline' => '2020-01-01'], 'deadline'],
    'missing brief' => ['ripple', ['brief' => ''], 'brief'],
    'unknown campaign type' => ['contest', ['type' => 'raffle'], 'type'],
]);

it('sends a brand without a subscription to billing instead of creating a campaign', function () {
    $this->actingAs(Flow::brand(plan: null))
        ->post(route('campaigns.brand.store'), Flow::payload('contest'))
        ->assertRedirect(route('billing.brand.index'))
        ->assertSessionHas('error', 'You need an active subscription to access this feature.');

    expect(Campaign::count())->toBe(0);
});

it('enforces the plan’s active campaign limit when creating a campaign', function () {
    $brand = Flow::brand(plan: 'starter');

    foreach (range(1, 3) as $i) {
        Flow::launch($brand, 'contest', ['title' => "Live contest {$i}"]);
    }

    $this->actingAs($brand)
        ->post(route('campaigns.brand.store'), Flow::payload('contest', ['title' => 'One too many']))
        ->assertRedirect(route('billing.brand.index'))
        ->assertSessionHas('error', "You have reached your plan's limit of 3 active campaigns. Upgrade to create more.");

    expect(Campaign::count())->toBe(3);
});

it('enforces the plan’s active campaign limit and an active subscription when publishing', function () {
    $brand = Flow::brand(plan: 'starter'); // 3 active campaigns
    $drafts = collect(range(1, 4))->map(fn (int $i) => Flow::createCampaign($brand, Flow::payload('contest', ['title' => "Draft {$i}"])));
    $drafts->take(3)->each(fn (Campaign $draft) => Flow::publish($brand, $draft));

    $this->actingAs($brand)
        ->post(route('campaigns.brand.publish', $drafts[3]))
        ->assertRedirect(route('billing.brand.index'))
        ->assertSessionHas('error', "You have reached your plan's limit of 3 active campaigns. Upgrade to create more.");
    expect($drafts[3]->fresh()->status)->toBe('draft');

    // Reopening a closed campaign counts as well.
    Flow::close($brand, $drafts[0]);
    Flow::publish($brand, $drafts[3]);
    $this->actingAs($brand)
        ->post(route('campaigns.brand.republish', $drafts[0]))
        ->assertRedirect(route('billing.brand.index'));
    expect($drafts[0]->fresh()->status)->toBe('closed')
        ->and(Campaign::where('status', 'active')->count())->toBe(3);

    // A lapsed subscriber cannot publish at all.
    $lapsed = Flow::brand(plan: 'starter', company: 'Lapsed Co');
    $draft = Flow::createCampaign($lapsed, Flow::payload('ripple'));
    $lapsed->subscriptions()->update(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);

    $this->actingAs($lapsed->fresh())
        ->post(route('campaigns.brand.publish', $draft))
        ->assertRedirect(route('billing.brand.index'))
        ->assertSessionHas('error', 'You need an active subscription to access this feature.');
    expect($draft->fresh()->status)->toBe('draft')
        ->and(EscrowTransaction::where('campaign_id', $draft->id)->exists())->toBeFalse();
});

// ── Publishing & escrow ──────────────────────────────────────────────────

it('publishes a draft as a live campaign with the full budget held in escrow', function (string $type, string $held) {
    $campaign = Flow::launch(Flow::brand(), $type);
    $escrow = $campaign->escrowTransaction;

    expect($campaign->status)->toBe('active')
        ->and($campaign->published_at)->not->toBeNull()
        ->and($escrow->status)->toBe('held')
        ->and($escrow->total_held)->toBe($held)
        ->and($escrow->total_released)->toBe('0.00')
        ->and($escrow->total_refunded)->toBe('0.00')
        ->and($escrow->stripe_payment_intent_id)->toStartWith('pending_')
        ->and($escrow->held_at)->not->toBeNull()
        ->and(FakeStripe::current()->calls)->toBeEmpty();
})->with([
    'contest: prize + runner-up' => ['contest', '1250.00'],
    'ripple: total budget' => ['ripple', '1000.00'],
    'pitch: budget cap' => ['pitch', '1000.00'],
]);

it('refuses to publish a campaign that is not ready or already live', function () {
    $brand = Flow::brand();

    $noBudget = Flow::createCampaign($brand, Flow::payload('pitch', ['budget_cap' => null]));
    Flow::expectAbort(422, 'Campaign budget must be greater than zero.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.publish', $noBudget)));

    $noPlatforms = Flow::createCampaign($brand, Flow::payload('contest'));
    $noPlatforms->platforms()->detach();
    Flow::expectAbort(422, 'At least one platform must be selected.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.publish', $noPlatforms)));

    $live = Flow::launch($brand, 'ripple');
    Flow::expectAbort(403, 'Only draft campaigns can be published.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.publish', $live)));

    expect($noBudget->fresh()->status)->toBe('draft')
        ->and($noPlatforms->fresh()->status)->toBe('draft')
        ->and(EscrowTransaction::count())->toBe(1);
});

it('charges the brand’s card into escrow on publish and refunds that payment on cancel (real Stripe mode)', function () {
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand, 'pi_test_escrow_1');

    $campaign = Flow::launch($brand, 'contest');
    $charges = $stripe->callsTo('/v1/payment_intents', 'POST');

    expect($charges)->toHaveCount(1)
        ->and($charges[0]['params']['amount'])->toBe(125000)
        ->and($charges[0]['params']['currency'])->toBe('usd')
        ->and($charges[0]['params']['customer'])->toBe('cus_test_brand')
        ->and($charges[0]['params']['payment_method'])->toBe('pm_test_visa')
        // The Stripe SDK form-encodes booleans as strings.
        ->and($charges[0]['params']['off_session'])->toBe('true')
        ->and($charges[0]['params']['metadata']['campaign_id'])->toBe($campaign->id)
        ->and($campaign->escrowTransaction->stripe_payment_intent_id)->toBe('pi_test_escrow_1');

    Flow::cancel($brand, $campaign);

    $refunds = $stripe->callsTo('/v1/refunds', 'POST');
    expect($refunds)->toHaveCount(1)
        ->and($refunds[0]['params']['payment_intent'])->toBe('pi_test_escrow_1')
        ->and($refunds[0]['params']['amount'])->toBe(125000)
        ->and($campaign->escrowTransaction()->first()->stripe_refund_id)->toStartWith('re_fake_');
});

it('keeps the campaign in draft when the escrow card charge is declined (real Stripe mode)', function () {
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand);
    $stripe->replyOnce('/v1/payment_intents', [
        'error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.'],
    ], 402);
    $campaign = Flow::createCampaign($brand, Flow::payload('contest'));

    Flow::expectAbort(422, 'Escrow payment failed. Please check your payment method and try again.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.publish', $campaign)));

    expect($campaign->fresh()->status)->toBe('draft')
        ->and(EscrowTransaction::count())->toBe(0);
});

it('asks for a payment method before publishing when the brand has none (real Stripe mode)', function () {
    $brand = Flow::brand();
    $campaign = Flow::createCampaign($brand, Flow::payload('ripple'));
    config(['escrow.stub_mode' => false]);

    // No Stripe customer at all.
    Flow::expectAbort(422, 'Brand user missing Stripe ID.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.publish', $campaign)));

    // A Stripe customer, but no default card and no card on the subscription.
    $brand->forceFill(['stripe_id' => 'cus_test_nocard'])->save();
    FakeStripe::current()
        ->replyAlways('/v1/customers/cus_test_nocard', [
            'id' => 'cus_test_nocard', 'object' => 'customer', 'default_source' => null,
            'invoice_settings' => ['default_payment_method' => null],
        ])
        ->replyAlways('/v1/subscriptions/', ['id' => 'sub_test', 'object' => 'subscription', 'default_payment_method' => null]);

    Flow::expectAbort(422, 'Add a billing payment method before publishing this campaign.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.publish', $campaign)));

    expect($campaign->fresh()->status)->toBe('draft')
        ->and(EscrowTransaction::count())->toBe(0)
        ->and(FakeStripe::current()->callsTo('/v1/payment_intents'))->toBeEmpty();
});

// ── Ownership ────────────────────────────────────────────────────────────

it('keeps every campaign action private to the brand that owns it', function () {
    $owner = Flow::brand();
    $rival = Flow::brand(company: 'Rival Co');
    $live = Flow::launch($owner, 'contest');
    $draft = Flow::createCampaign($owner, Flow::payload('ripple'));

    $this->actingAs($rival)->get(route('campaigns.brand.show', $live))->assertForbidden();
    $this->actingAs($rival)->get(route('campaigns.brand.edit', $live))->assertForbidden();
    $this->actingAs($rival)->put(route('campaigns.brand.update', $live), ['title' => 'Hijacked'])->assertForbidden();
    $this->actingAs($rival)->post(route('campaigns.brand.publish', $draft))->assertForbidden();
    $this->actingAs($rival)->post(route('campaigns.brand.close', $live))->assertForbidden();
    $this->actingAs($rival)->post(route('campaigns.brand.cancel', $live))->assertForbidden();
    $this->actingAs($rival)->get(route('entries.brand.index', $live))->assertForbidden();

    // Creators cannot reach brand routes at all.
    $this->actingAs(Flow::creator()->user)->get(route('campaigns.brand.show', $live))->assertForbidden();

    expect($live->fresh()->status)->toBe('active')
        ->and($live->fresh()->title)->toBe('Summer Glow Contest')
        ->and($draft->fresh()->status)->toBe('draft');
});

// ── Editing ──────────────────────────────────────────────────────────────

it('lets a brand edit a draft’s financial terms', function () {
    $brand = Flow::brand();
    $campaign = Flow::createCampaign($brand, Flow::payload('contest'));

    $this->actingAs($brand)
        ->put(route('campaigns.brand.update', $campaign), ['prize_amount' => '1500', 'runner_up_prize' => '300'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('campaigns.brand.edit', $campaign));

    expect($campaign->contestDetails()->first()->prize_amount)->toBe('1500.00');
    expect(Flow::publish($brand, $campaign)->escrowTransaction->total_held)->toBe('1800.00');
});

it('lets a brand edit a live campaign’s content but never its financial terms', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');

    $this->actingAs($brand)
        ->put(route('campaigns.brand.update', $campaign), [
            'title' => 'Summer Glow Contest — extended',
            'prize_amount' => '99999',
            'runner_up_prize' => '0',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('campaigns.brand.edit', $campaign));

    $campaign->refresh();
    expect($campaign->title)->toBe('Summer Glow Contest — extended')
        ->and($campaign->contestDetails->prize_amount)->toBe('1000.00')
        ->and($campaign->contestDetails->runner_up_prize)->toBe('250.00')
        ->and($campaign->escrowTransaction->total_held)->toBe('1250.00');
});

// ── Close, reopen, cancel ────────────────────────────────────────────────

it('closes a live campaign: entrants are told, new creators are kept out, drafts can still be finished', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $submitted = Flow::creator('Submitted Sam');
    Flow::submitEntry($submitted, $campaign);
    $drafter = Flow::creator('Drafting Dee');
    $this->actingAs($drafter->user)
        ->post(route('entries.creator.store', $campaign), ['save_draft' => '1', 'caption' => 'Work in progress'])
        ->assertRedirect();
    $latecomer = Flow::creator('Late Lou');

    Flow::close($brand, $campaign);

    expect($campaign->fresh()->status)->toBe('closed');
    Notification::assertSentTo($submitted->user, CampaignClosed::class);
    Notification::assertNotSentTo($drafter->user, CampaignClosed::class);

    $this->actingAs($latecomer->user)->get(route('campaigns.creator.index'))
        ->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 0));
    $this->actingAs($latecomer->user)->get(route('campaigns.creator.show', $campaign))->assertNotFound();

    Flow::expectAbort(403, 'This campaign is closed and not accepting new entries.', fn () => $this->actingAs($latecomer->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign)));

    $this->actingAs($drafter->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($campaign->entries()->where('status', 'pending_review')->count())->toBe(2);
});

it('reopens a closed campaign without taking a second escrow deposit', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    Flow::close($brand, $campaign);

    $this->actingAs($brand)->post(route('campaigns.brand.republish', $campaign))
        ->assertRedirect(route('campaigns.brand.show', $campaign));

    expect($campaign->fresh()->status)->toBe('active')
        ->and(EscrowTransaction::where('campaign_id', $campaign->id)->count())->toBe(1);
});

it('cancels a live campaign, refunds the untouched escrow and tells entrants', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    Flow::submitEntry($creator, $campaign);

    Flow::cancel($brand, $campaign);

    $escrow = $campaign->escrowTransaction()->first();
    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and($escrow->status)->toBe('refunded')
        ->and($escrow->total_refunded)->toBe('1250.00')
        ->and($escrow->refunded_at)->not->toBeNull()
        // Stub deposit: there is no Stripe payment to refund.
        ->and(FakeStripe::current()->callsTo('/v1/refunds'))->toBeEmpty();
    Notification::assertSentTo($creator->user, CampaignCancelled::class);

    // It cannot be closed or cancelled again, and creators no longer see it.
    Flow::expectAbort(403, 'Only active campaigns can be closed.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.close', $campaign)));
    Flow::expectAbort(403, 'This campaign cannot be cancelled.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));
    $this->actingAs($creator->user)->get(route('campaigns.creator.show', $campaign))->assertNotFound();
});

it('takes a fresh escrow deposit when a cancelled campaign is republished', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    Flow::cancel($brand, $campaign);

    $this->actingAs($brand)->post(route('campaigns.brand.republish', $campaign))
        ->assertRedirect(route('campaigns.brand.show', $campaign));

    $deposits = EscrowTransaction::where('campaign_id', $campaign->id)->orderBy('id')->get();
    expect($campaign->fresh()->status)->toBe('active')
        ->and($deposits->pluck('status')->all())->toBe(['refunded', 'held'])
        ->and($deposits->pluck('total_held')->all())->toBe(['1000.00', '1000.00']);

    // Only closed or cancelled campaigns can be republished.
    Flow::expectAbort(403, 'Only closed or cancelled campaigns can be republished.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.republish', $campaign)));
});

it('refunds the latest deposit on cancel → republish → cancel, whatever order the database returns them in', function () {
    // Without this index SQLite scans the table, as PostgreSQL does on small tables.
    DB::statement('DROP INDEX escrow_transactions_campaign_id_status_index');
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand, 'pi_test_deposit_1', 'pi_test_deposit_2');
    $campaign = Flow::launch($brand, 'contest');

    Flow::cancel($brand, $campaign);
    $this->actingAs($brand)->post(route('campaigns.brand.republish', $campaign))->assertRedirect();
    Flow::cancel($brand, $campaign);

    $deposits = EscrowTransaction::where('campaign_id', $campaign->id)->orderBy('id')->get();
    $refunds = $stripe->callsTo('/v1/refunds', 'POST');
    expect($refunds)->toHaveCount(2)
        ->and(array_map(fn (array $refund) => $refund['params']['payment_intent'], $refunds))->toBe(['pi_test_deposit_1', 'pi_test_deposit_2'])
        ->and($deposits->pluck('status')->all())->toBe(['refunded', 'refunded'])
        ->and($deposits->pluck('total_refunded')->all())->toBe(['1250.00', '1250.00']);
});

it('keeps the campaign live and its escrow untouched when Stripe refuses the cancel refund (real Stripe mode)', function () {
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand, 'pi_test_escrow_1');
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    Flow::submitEntry($creator, $campaign);
    $stripe->replyOnce('/v1/refunds', ['error' => [
        'type' => 'invalid_request_error',
        'code' => 'balance_insufficient',
        'message' => 'Your Stripe balance is too low to refund this payment.',
    ]], 400);

    Flow::expectAbort(422, "We couldn't refund the campaign budget, so the campaign has not been cancelled. Please try again in a few minutes.", fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));

    $escrow = $campaign->escrowTransaction()->first();
    expect($campaign->fresh()->status)->toBe('active')
        ->and($escrow->status)->toBe('held')
        ->and($escrow->total_refunded)->toBe('0.00')
        ->and($escrow->refunded_at)->toBeNull()
        ->and($escrow->stripe_refund_id)->toBeNull();
    Notification::assertNotSentTo($creator->user, CampaignCancelled::class);

    // The brand tries again and Stripe accepts the refund.
    Flow::cancel($brand, $campaign);

    $escrow->refresh();
    $refunds = $stripe->callsTo('/v1/refunds', 'POST');
    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and($escrow->status)->toBe('refunded')
        ->and($escrow->total_refunded)->toBe('1250.00')
        ->and($escrow->stripe_refund_id)->toStartWith('re_fake_')
        ->and($refunds)->toHaveCount(2)
        ->and($refunds[1]['params']['amount'])->toBe(125000);
    Notification::assertSentTo($creator->user, CampaignCancelled::class);
});

it('refunds a campaign once when a second cancel loaded it before the first one finished (real Stripe mode)', function () {
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand, 'pi_test_escrow_1');
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    Flow::submitEntry($creator, $campaign);

    // A double click: both requests loaded the campaign while it was live.
    $first = Campaign::find($campaign->id);
    $second = Campaign::find($campaign->id);
    $campaigns = app(CampaignService::class);

    $campaigns->cancel($first);
    Flow::expectAbort(403, 'This campaign cannot be cancelled.', fn () => $campaigns->cancel($second));

    expect($stripe->callsTo('/v1/refunds', 'POST'))->toHaveCount(1)
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('1250.00')
        ->and($campaign->fresh()->status)->toBe('cancelled');
    Notification::assertSentToTimes($creator->user, CampaignCancelled::class, 1);
});

it('charges only what earlier deposits no longer cover when a part-refunded campaign is republished (real Stripe mode)', function () {
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand, 'pi_test_deposit_1', 'pi_test_deposit_2');
    $campaign = Flow::launch($brand, 'ripple', ['initial_fee' => '400']); // $1,000 budget
    $creator = Flow::creator('No Bank Yet', payoutReady: false);
    Flow::approveRipple($brand, Flow::submitEntry($creator, $campaign)); // $400 fee owed: no payout account

    // Cancelling keeps the $400 owed in escrow and refunds the other $600.
    Flow::cancel($brand, $campaign);
    expect($stripe->callsTo('/v1/refunds', 'POST')[0]['params']['amount'])->toBe(60000);

    $this->actingAs($brand)->post(route('campaigns.brand.republish', $campaign))
        ->assertRedirect(route('campaigns.brand.show', $campaign));

    // The $400 still counts against the $1,000 budget, so only $600 is charged.
    $charges = $stripe->callsTo('/v1/payment_intents', 'POST');
    $deposits = EscrowTransaction::where('campaign_id', $campaign->id)->orderBy('id')->get();
    expect(array_map(fn (array $charge) => $charge['params']['amount'], $charges))->toBe([100000, 60000])
        ->and($deposits->pluck('total_held')->all())->toBe(['1000.00', '600.00'])
        ->and($deposits->pluck('status')->all())->toBe(['refunded', 'held'])
        ->and($campaign->fresh()->status)->toBe('active');
});

it('cancels a draft without any escrow movement', function () {
    $brand = Flow::brand();
    $draft = Flow::createCampaign($brand, Flow::payload('ripple'));

    Flow::cancel($brand, $draft);

    expect($draft->fresh()->status)->toBe('cancelled')
        ->and(EscrowTransaction::count())->toBe(0);
});

it('refunds unused escrow when a closed campaign is cancelled while keeping owed payouts covered (real Stripe mode)', function () {
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand, 'pi_test_closed_refund');
    $campaign = Flow::launch($brand, 'ripple', ['initial_fee' => '300']); // $1,000 budget
    $creator = Flow::creator('No Bank Yet', payoutReady: false);
    Flow::approveRipple($brand, Flow::submitEntry($creator, $campaign)); // $300 owed

    Flow::close($brand, $campaign);
    expect($campaign->fresh()->status)->toBe('closed');

    // If Stripe rejects the refund, the campaign rolls back to closed.
    $stripe->replyOnce('/v1/refunds', ['error' => [
        'type' => 'invalid_request_error',
        'code' => 'balance_insufficient',
        'message' => 'Your Stripe balance is too low to refund this payment.',
    ]], 400);
    Flow::expectAbort(422, "We couldn't refund the campaign budget, so the campaign has not been cancelled. Please try again in a few minutes.", fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));

    $escrow = $campaign->escrowTransaction()->first();
    expect($campaign->fresh()->status)->toBe('closed')
        ->and($escrow->status)->toBe('held')
        ->and($escrow->total_refunded)->toBe('0.00');

    // Once Stripe accepts, the unspent $700 is refunded and $300 owed stays in escrow.
    Flow::cancel($brand, $campaign);

    $escrow->refresh();
    $refunds = $stripe->callsTo('/v1/refunds', 'POST');
    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and($escrow->status)->toBe('refunded')
        ->and($escrow->total_refunded)->toBe('700.00')
        ->and($escrow->stripe_refund_id)->toStartWith('re_fake_')
        ->and($refunds)->toHaveCount(2)
        ->and($refunds[1]['params']['amount'])->toBe(70000);
    Notification::assertSentTo($creator->user, CampaignCancelled::class);
});

// ── What creators see ────────────────────────────────────────────────────

it('shows creators only live campaigns and filters them by type', function () {
    $brand = Flow::brand();
    Flow::launch($brand, 'contest');
    Flow::launch($brand, 'ripple');
    $pitch = Flow::launch($brand, 'pitch');
    Flow::createCampaign($brand, Flow::payload('contest', ['title' => 'Still a draft']));
    $closed = Flow::launch($brand, 'ripple', ['title' => 'Closed already']);
    Flow::close($brand, $closed);
    $cancelled = Flow::launch($brand, 'contest', ['title' => 'Called off']);
    Flow::cancel($brand, $cancelled);

    $creator = Flow::creator();

    $this->actingAs($creator->user)->get(route('campaigns.creator.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('campaigns/creator/index')->has('campaigns.data', 3));

    $this->actingAs($creator->user)->get(route('campaigns.creator.index', ['type' => 'pitch']))
        ->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 1)->where('campaigns.data.0.id', $pitch->id));
});

it('lets creators search live campaigns by title or brief, in any letter case', function () {
    $brand = Flow::brand();
    $glow = Flow::launch($brand, 'contest'); // "Summer Glow Contest", a morning-routine brief
    Flow::launch($brand, 'ripple', ['title' => 'Winter Hydration', 'brief' => '<p>Show your evening routine.</p>']);
    $creator = Flow::creator();
    $search = fn (string $term) => $this->actingAs($creator->user)
        ->get(route('campaigns.creator.index', ['search' => $term]));

    $search('glow')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 1)->where('campaigns.data.0.id', $glow->id));
    $search('MORNING ROUTINE')
        ->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 1)->where('campaigns.data.0.id', $glow->id));
    $search('routine')->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 2));
    $search('sunscreen')->assertInertia(fn (Assert $page) => $page->has('campaigns.data', 0));
});

it('shows creators that escrow is funded without exposing payment details', function () {
    $campaign = Flow::launch(Flow::brand(), 'contest');

    $this->actingAs(Flow::creator()->user)->get(route('campaigns.creator.show', $campaign))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaigns/creator/show')
            ->where('campaign.escrow_transaction.status', 'held')
            ->missing('campaign.escrow_transaction.stripe_payment_intent_id')
            ->missing('campaign.escrow_transaction.total_held'));
});
