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
