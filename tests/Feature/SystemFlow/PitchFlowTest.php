<?php

declare(strict_types=1);

use App\Models\CampaignApplication;
use App\Models\Entry;
use App\Models\Payout;
use App\Notifications\ApplicationReviewed;
use App\Notifications\ApplicationSubmitted;
use App\Notifications\EntryApproved;
use App\Notifications\EntryLive;
use App\Notifications\EntrySubmitted;
use App\Notifications\PayoutProcessed;
use App\Services\EntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

/*
| System flow — Pitch: creator applies → brand approves the application →
| creator submits content with a bid → brand accepts the bid → creator posts
| → payment released.
*/

uses(RefreshDatabase::class);

beforeEach(fn () => Flow::boot($this));
afterEach(fn () => FakeStripe::uninstall());

it('runs a pitch end to end: apply → approved → bid → accepted → posted → paid', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator('Nova Pitcher');

    // 1. Apply.
    $application = Flow::apply($creator, $campaign, ['proposed_rate' => '300']);
    expect($application->status)->toBe('pending')
        ->and($application->proposed_rate)->toBe('300.00');
    Notification::assertSentTo($brand, ApplicationSubmitted::class);

    $this->actingAs($brand)->get(route('campaigns.applications.index', $campaign))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('campaigns/brand/applications')
            ->has('applications.data', 1)
            ->where('counts.pending', 1));

    // 2. The brand approves the application.
    Flow::approveApplication($brand, $application);
    expect($application->fresh()->status)->toBe('approved');
    Notification::assertSentTo($creator->user, ApplicationReviewed::class);

    // 3. The creator submits content with a bid.
    $entry = Flow::submitEntry($creator, $campaign, ['proposed_bid' => '300', 'pitch_text' => 'Demo + story']);
    expect($entry->status)->toBe('pending_review')
        ->and($entry->type)->toBe('pitch')
        ->and($entry->pitchDetails->proposed_bid)->toBe('300.00')
        ->and($entry->pitchDetails->pitch)->toBe('Demo + story')
        ->and($entry->pitchDetails->accepted_bid)->toBeNull();
    Notification::assertSentTo($brand, EntrySubmitted::class);

    // 4. The brand accepts the bid — nothing is paid yet.
    Flow::acceptBid($brand, $entry);
    $entry->refresh();
    expect($entry->status)->toBe('approved')
        ->and($entry->approved_at)->not->toBeNull()
        ->and($entry->pitchDetails->accepted_bid)->toBe('300.00')
        ->and($entry->pitchDetails->bid_accepted_at)->not->toBeNull()
        ->and(Payout::count())->toBe(0);
    Notification::assertSentTo($creator->user, EntryApproved::class);

    // 5. The creator posts: the accepted bid is paid, less the 15% fee.
    Flow::markLive($creator, $entry);

    $payout = Payout::sole();
    expect($entry->fresh()->status)->toBe('live')
        ->and($payout->payout_type)->toBe('pitch_payment')
        ->and([$payout->gross_amount, $payout->platform_fee, $payout->net_amount])->toBe(['300.00', '45.00', '255.00'])
        ->and($payout->status)->toBe('paid')
        ->and($payout->campaign_id)->toBe($campaign->id)
        ->and($payout->creator_profile_id)->toBe($creator->id);

    $transfers = FakeStripe::current()->callsTo('/v1/transfers', 'POST');
    expect($transfers)->toHaveCount(1)
        ->and($transfers[0]['params']['amount'])->toBe(25500)
        ->and($transfers[0]['params']['destination'])->toBe($creator->stripe_connect_id)
        ->and($transfers[0]['params']['metadata']['payout_type'])->toBe('pitch_payment');

    expect($campaign->escrowTransaction->total_released)->toBe('300.00')
        ->and($creator->fresh()->total_earned)->toBe('255.00')
        ->and($creator->fresh()->pending_earnings)->toBe('0.00');
    Notification::assertSentTo($brand, EntryLive::class);
    Notification::assertSentTo($creator->user, PayoutProcessed::class);
});

it('lets the brand accept a pitch at a different price than the bid', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '400');

    $this->actingAs($brand)
        ->post(route('entries.brand.approve-pitch', [$campaign, $entry]), ['accepted_bid' => '0'])
        ->assertSessionHasErrors('accepted_bid');
    $this->actingAs($brand)
        ->post(route('entries.brand.approve-pitch', [$campaign, $entry]), ['accepted_bid' => 'lots'])
        ->assertSessionHasErrors('accepted_bid');

    Flow::acceptBid($brand, $entry, ['accepted_bid' => '350']);
    Flow::markLive($creator, $entry);

    expect($entry->pitchDetails()->first()->proposed_bid)->toBe('400.00')
        ->and($entry->pitchDetails()->first()->accepted_bid)->toBe('350.00')
        ->and(Payout::sole()->gross_amount)->toBe('350.00')
        ->and(Payout::sole()->net_amount)->toBe('297.50');
});

it('validates applications against the brand’s bid range and campaign state', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $apply = fn (array $data) => $this->actingAs($creator->user)
        ->post(route('campaigns.applications.store', $campaign), $data);

    $apply(['proposed_rate' => '50'])->assertSessionHasErrors('proposed_rate');   // below min_bid 100
    $apply(['proposed_rate' => '900'])->assertSessionHasErrors('proposed_rate');  // above max_bid 500
    $apply(['proposed_rate' => 'abc'])->assertSessionHasErrors('proposed_rate');
    $apply(['pitch' => str_repeat('x', 2001)])->assertSessionHasErrors('pitch');
    expect(CampaignApplication::count())->toBe(0);

    // A rate is optional; the bid comes with the entry.
    $apply(['pitch' => 'Skincare reviewer'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Application submitted! The brand will review it shortly.');

    Flow::expectAbort(409, 'You have already applied to this campaign.', fn () => $apply(['pitch' => 'Again']));

    $contest = Flow::launch($brand, 'contest');
    Flow::expectAbort(403, 'Applications are only for Pitch campaigns.', fn () => $this->actingAs($creator->user)
        ->post(route('campaigns.applications.store', $contest), ['pitch' => 'Hi']));

    Flow::close($brand, $campaign);
    Flow::expectAbort(403, 'This campaign is not accepting applications.', fn () => $this->actingAs(Flow::creator('Late Lou')->user)
        ->post(route('campaigns.applications.store', $campaign), ['pitch' => 'Hi']));

    expect(CampaignApplication::count())->toBe(1);
});

it('requires an approved application before a creator can pitch content', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $submit = fn () => $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign));

    Flow::expectAbort(403, 'You need an approved application before submitting to this Pitch campaign.', $submit);

    $application = Flow::apply($creator, $campaign);
    Flow::expectAbort(403, 'You need an approved application before submitting to this Pitch campaign.', $submit);

    $this->actingAs($brand)
        ->post(route('campaigns.applications.reject', [$campaign, $application]))
        ->assertSessionHas('success', 'Application rejected.');
    expect($application->fresh()->status)->toBe('rejected');
    Flow::expectAbort(403, 'You need an approved application before submitting to this Pitch campaign.', $submit);

    expect(Entry::count())->toBe(0);
});

it('requires a bid on a pitch entry', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    Flow::approveApplication($brand, Flow::apply($creator, $campaign));

    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, ['proposed_bid' => null]))
        ->assertSessionHasErrors('proposed_bid');
    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, ['proposed_bid' => '0']))
        ->assertSessionHasErrors('proposed_bid');

    expect(Entry::count())->toBe(0);
});

it('keeps applications and bids inside the owning brand', function () {
    $brand = Flow::brand();
    $rival = Flow::brand(company: 'Rival Co');
    $campaign = Flow::launch($brand, 'pitch');
    $otherPitch = Flow::launch($rival, 'pitch');
    $creator = Flow::creator();
    $application = Flow::apply($creator, $campaign);

    Flow::expectAbort(403, 'You do not own this campaign.', fn () => $this->actingAs($rival)
        ->post(route('campaigns.applications.approve', [$campaign, $application])));
    Flow::expectAbort(403, 'You do not own this campaign.', fn () => $this->actingAs($rival)
        ->get(route('campaigns.applications.index', $campaign)));
    Flow::expectAbort(404, 'Application not found for this campaign.', fn () => $this->actingAs($rival)
        ->post(route('campaigns.applications.approve', [$otherPitch, $application])));

    Flow::approveApplication($brand, $application);
    $entry = Flow::submitEntry($creator, $campaign);

    Flow::expectAbort(403, 'You do not own this campaign.', fn () => $this->actingAs($rival)
        ->post(route('entries.brand.approve-pitch', [$campaign, $entry])));
    $this->actingAs($rival)->post(route('entries.brand.approve-pitch', [$otherPitch, $entry]))->assertNotFound();

    expect($entry->fresh()->status)->toBe('pending_review')
        ->and($application->fresh()->status)->toBe('approved');
});

it('guards each pitch step against the wrong entry type or state', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign);

    // The brand cannot confirm a post that has not happened.
    Flow::expectAbort(403, 'Entry must be live before confirming.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.confirm-live', [$campaign, $entry])));

    // Pitch entries are not Ripple entries or contest winners.
    Flow::expectAbort(403, 'This entry is not a Ripple entry.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-ripple', [$campaign, $entry])));
    Flow::expectAbort(403, 'Only contest campaigns have winners.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.select-winner', [$campaign, $entry])));

    Flow::acceptBid($brand, $entry);
    Flow::expectAbort(403, 'Only pending entries can be approved.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-pitch', [$campaign, $entry])));

    // Ripple and contest entries cannot take a bid.
    $ripple = Flow::launch($brand, 'ripple');
    $rippleEntry = Flow::submitEntry(Flow::creator('Ripple Rae'), $ripple);
    Flow::expectAbort(403, 'This entry is not a Pitch entry.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-pitch', [$ripple, $rippleEntry])));

    expect(Payout::count())->toBe(0);
});

it('rejects a pitch or sends it back for a better offer', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $ava = Flow::creator('Ava');
    $ben = Flow::creator('Ben');
    $avaEntry = Flow::placeBid($brand, $ava, $campaign, '450');
    $benEntry = Flow::placeBid($brand, $ben, $campaign, '200');

    $this->actingAs($brand)
        ->post(route('entries.brand.reject', [$campaign, $avaEntry]), ['rejection_reason' => 'Over our budget'])
        ->assertSessionHas('success');
    expect($avaEntry->fresh()->status)->toBe('rejected');
    Flow::expectAbort(403, 'Only pending entries can be approved.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-pitch', [$campaign, $avaEntry])));

    $this->actingAs($brand)
        ->post(route('entries.brand.request-edit', [$campaign, $benEntry]), ['notes' => 'Add a story slide'])
        ->assertSessionHas('success');

    $this->actingAs($ben->user)
        ->post(route('entries.creator.resubmit', $campaign), Flow::entryPayload($campaign, ['proposed_bid' => '250']))
        ->assertSessionHasNoErrors();

    expect($benEntry->fresh()->status)->toBe('pending_review')
        ->and($benEntry->pitchDetails()->first()->proposed_bid)->toBe('250.00');

    Flow::acceptBid($brand, $benEntry);
    Flow::markLive($ben, $benEntry);
    expect(Payout::sole()->gross_amount)->toBe('250.00');
});

// ── Paying a pitch exactly once, from money held in escrow ───────────────

it('pays a pitch exactly once: confirming the post after posting paid it is refused', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '300');
    Flow::acceptBid($brand, $entry);
    Flow::markLive($creator, $entry);

    Flow::expectAbort(403, 'This deal has already been paid.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.confirm-live', [$campaign, $entry])));

    expect(Payout::sole()->status)->toBe('paid')
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(1)
        ->and($creator->fresh()->total_earned)->toBe('255.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('300.00');

    // The brand's page gets the payment, so it hides "Confirm post & pay".
    $this->actingAs($brand)->get(route('entries.brand.show', [$campaign, $entry]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('entry.payouts', 1)
            ->where('entry.payouts.0.payout_type', 'pitch_payment'));
});

it('lets the brand pay a live pitch that has no payment yet, once', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '300');
    Flow::acceptBid($brand, $entry);
    // Went live before posting paid automatically.
    $entry->update(['status' => 'live', 'live_at' => now()]);
    $confirm = fn () => $this->actingAs($brand)->post(route('entries.brand.confirm-live', [$campaign, $entry]));

    $confirm()->assertSessionHas('success', 'Post confirmed. Payout has been queued.');
    Flow::expectAbort(403, 'This deal has already been paid.', $confirm);

    expect(Payout::sole()->gross_amount)->toBe('300.00')
        ->and(Payout::sole()->status)->toBe('paid')
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(1);
});

it('needs the link to the live post before a pitch is marked live and paid', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '300');
    Flow::acceptBid($brand, $entry);
    $tiktok = Flow::platform('tiktok')->id;

    foreach ([[], ['platform_urls' => [$tiktok => '']]] as $noLink) {
        $this->actingAs($creator->user)
            ->post(route('entries.creator.live', $entry), $noLink)
            ->assertSessionHasErrors(['platform_urls' => 'Add the link to your live post before marking it as live.']);
    }

    expect($entry->fresh()->status)->toBe('approved')
        ->and(Payout::count())->toBe(0);

    Flow::markLive($creator, $entry);

    expect($entry->fresh()->status)->toBe('live')
        ->and($entry->platforms()->first()->pivot->posted_url)->toBe(Flow::TIKTOK_URL)
        ->and(Payout::sole()->status)->toBe('paid');
});

it('keeps an accepted bid in escrow when the campaign is cancelled, so the creator is still paid for posting', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '300');
    Flow::acceptBid($brand, $entry);
    $waiting = Flow::placeBid($brand, Flow::creator('Still Waiting'), $campaign, '200');

    Flow::cancel($brand, $campaign);

    // Only the accepted $300 stays back; the bid not yet accepted never can be.
    $escrow = $campaign->escrowTransaction()->first();
    expect($escrow->status)->toBe('refunded')
        ->and($escrow->total_refunded)->toBe('700.00');
    Flow::expectAbort(403, 'This campaign is no longer running.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-pitch', [$campaign, $waiting])));

    Flow::markLive($creator, $entry);

    $escrow->refresh();
    expect(Payout::sole()->entry_id)->toBe($entry->id)
        ->and(Payout::sole()->status)->toBe('paid')
        ->and($escrow->status)->toBe('refunded')
        ->and($escrow->total_released)->toBe('300.00')
        ->and(bcadd($escrow->total_released, $escrow->total_refunded, 2))->toBe($escrow->total_held);
});

it('refuses to accept a bid that loaded the campaign before it was cancelled', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $entry = Flow::placeBid($brand, Flow::creator(), $campaign, '300');

    // The accept request loaded the entry, with the live campaign, just before the brand cancelled.
    $stale = Entry::with('campaign')->find($entry->id);
    Flow::cancel($brand, $campaign);

    Flow::expectAbort(403, 'This campaign is no longer running.', fn () => app(EntryService::class)->approvePitch($stale));

    expect($entry->fresh()->status)->toBe('pending_review')
        ->and($entry->pitchDetails()->first()->accepted_bid)->toBeNull()
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('1000.00');
});

it('refuses to pay a deal whose escrow was already refunded in full', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '300');
    Flow::acceptBid($brand, $entry);
    Flow::cancel($brand, $campaign);
    // Cancellations made before accepted bids were kept back refunded everything.
    $campaign->escrowTransaction()->first()->update(['total_refunded' => '1000.00']);

    Flow::expectAbort(403, 'This campaign was cancelled and its budget refunded, so this deal can no longer be paid.', fn () => $this->actingAs($creator->user)
        ->post(route('entries.creator.live', $entry), ['platform_urls' => [Flow::platform('tiktok')->id => Flow::TIKTOK_URL]]));

    expect($entry->fresh()->status)->toBe('approved')
        ->and(Payout::count())->toBe(0)
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toBeEmpty();
});

it('keeps bids inside the brand’s bid range and accepted bids inside the budget cap', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch'); // bids $100–$500, budget cap $1,000
    $creator = Flow::creator();
    Flow::approveApplication($brand, Flow::apply($creator, $campaign));
    $bid = fn (string $amount) => $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, ['proposed_bid' => $amount]));

    $bid('5000')->assertSessionHasErrors(['proposed_bid' => "Your bid can't be more than \$500.00, the campaign's maximum bid."]);
    $bid('50')->assertSessionHasErrors(['proposed_bid' => "Your bid must be at least \$100.00, the campaign's minimum bid."]);
    expect(Entry::count())->toBe(0);

    // The brand can only accept a price inside the same range…
    $entry = Flow::submitEntry($creator, $campaign, ['proposed_bid' => '450']);
    $accept = fn (string $price) => $this->actingAs($brand)
        ->post(route('entries.brand.approve-pitch', [$campaign, $entry]), ['accepted_bid' => $price]);

    $accept('600')->assertSessionHasErrors(['accepted_bid' => "The accepted bid can't be more than \$500.00, the campaign's maximum bid."]);
    $accept('99')->assertSessionHasErrors(['accepted_bid' => "The accepted bid must be at least \$100.00, the campaign's minimum bid."]);
    expect($entry->fresh()->status)->toBe('pending_review');

    // …and every accepted bid together must fit the budget cap held in escrow.
    Flow::acceptBid($brand, $entry);                                                    // $450
    Flow::acceptBid($brand, Flow::placeBid($brand, Flow::creator('Ben'), $campaign, '450')); // $900
    $third = Flow::placeBid($brand, Flow::creator('Cal'), $campaign, '200');

    $this->actingAs($brand)
        ->post(route('entries.brand.approve-pitch', [$campaign, $third]))
        ->assertSessionHasErrors(['accepted_bid' => 'Accepting this bid would go over the campaign budget: $100.00 is left.']);
    expect($third->fresh()->status)->toBe('pending_review');

    Flow::acceptBid($brand, $third, ['accepted_bid' => '100']);                         // $1,000: the whole cap
    expect($third->pitchDetails()->first()->accepted_bid)->toBe('100.00')
        ->and(Payout::count())->toBe(0);
});

it('keeps a bid inside the budget cap when the campaign sets no maximum bid', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch', ['max_bid' => null]); // budget cap $1,000
    $creator = Flow::creator();
    Flow::approveApplication($brand, Flow::apply($creator, $campaign));

    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, ['proposed_bid' => '1500']))
        ->assertSessionHasErrors(['proposed_bid' => "Your bid can't be more than \$1,000.00, the campaign's total budget."]);
    expect(Entry::count())->toBe(0);

    // The whole budget is still a valid bid.
    $entry = Flow::submitEntry($creator, $campaign, ['proposed_bid' => '1000']);
    expect($entry->pitchDetails()->first()->proposed_bid)->toBe('1000.00');
});
