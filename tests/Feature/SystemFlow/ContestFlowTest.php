<?php

declare(strict_types=1);

use App\Jobs\ResolveContestDeadlineJob;
use App\Models\Campaign;
use App\Models\Entry;
use App\Models\Payout;
use App\Notifications\EntryEditRequested;
use App\Notifications\EntryLive;
use App\Notifications\EntryNotSelected;
use App\Notifications\EntryRejected;
use App\Notifications\EntrySubmitted;
use App\Notifications\EntryWon;
use App\Notifications\PayoutProcessed;
use App\Services\ContestWinnerWindowService;
use App\Services\EntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

/*
| System flow — Contest: creators submit privately → brand picks a winner
| (runner-up prize to the next entry) → winner posts publicly → prizes paid.
*/

uses(RefreshDatabase::class);

beforeEach(fn () => Flow::boot($this));
afterEach(fn () => FakeStripe::uninstall());

it('runs a contest end to end: entries → winner & runner-up paid → winner posts', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $ava = Flow::creator('Ava Winner');
    $ben = Flow::creator('Ben Runnerup');
    $cal = Flow::creator('Cal Third');

    $avaEntry = Flow::submitEntry($ava, $campaign);
    $benEntry = Flow::submitEntry($ben, $campaign);
    $calEntry = Flow::submitEntry($cal, $campaign);

    // Entries arrive privately for review.
    expect($avaEntry->status)->toBe('pending_review')
        ->and($avaEntry->submitted_at)->not->toBeNull()
        ->and($avaEntry->requirements_acknowledged)->toBeTrue()
        ->and($avaEntry->platforms()->pluck('slug')->all())->toBe(['tiktok'])
        ->and(Storage::disk('public')->exists($avaEntry->video_url))->toBeTrue();
    Notification::assertSentToTimes($brand, EntrySubmitted::class, 3);

    $this->actingAs($brand)->get(route('entries.brand.index', $campaign))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('entries/brand/index')
            ->has('entries.data', 3)
            ->where('counts.all', 3)
            ->where('counts.pending_review', 3));

    // The brand picks Ava.
    Flow::selectWinner($brand, $avaEntry);

    $campaign->refresh();
    expect($campaign->status)->toBe('completed')
        ->and($campaign->contestDetails->winner_entry_id)->toBe($avaEntry->id)
        ->and($campaign->contestDetails->winner_selected_at)->not->toBeNull()
        ->and($avaEntry->fresh()->status)->toBe('won')
        ->and($benEntry->fresh()->status)->toBe('not_selected')
        ->and($calEntry->fresh()->status)->toBe('not_selected');

    // Prize and runner-up prize, 15% platform fee, transferred straight away.
    $prize = Payout::where('payout_type', 'contest_prize')->sole();
    $runnerUp = Payout::where('payout_type', 'contest_runner_up')->sole();

    expect($prize->entry_id)->toBe($avaEntry->id)
        ->and([$prize->gross_amount, $prize->platform_fee, $prize->net_amount])->toBe(['1000.00', '150.00', '850.00'])
        ->and($prize->status)->toBe('paid')
        ->and($prize->stripe_transfer_id)->toStartWith('tr_fake_')
        ->and($prize->paid_at)->not->toBeNull()
        ->and($runnerUp->entry_id)->toBe($benEntry->id)
        ->and([$runnerUp->gross_amount, $runnerUp->platform_fee, $runnerUp->net_amount])->toBe(['250.00', '37.50', '212.50'])
        ->and($runnerUp->status)->toBe('paid')
        ->and(Payout::count())->toBe(2);

    $transfers = FakeStripe::current()->callsTo('/v1/transfers', 'POST');
    expect($transfers)->toHaveCount(2)
        ->and($transfers[0]['params']['amount'])->toBe(85000)
        ->and($transfers[0]['params']['currency'])->toBe('usd')
        ->and($transfers[0]['params']['destination'])->toBe($ava->stripe_connect_id)
        ->and($transfers[0]['params']['transfer_group'])->toBe($campaign->id)
        ->and($transfers[0]['params']['metadata']['payout_id'])->toBe($prize->id)
        ->and(FakeStripe::idempotencyKey($transfers[0]))->toBe("payout_transfer_{$prize->id}_1")
        ->and($transfers[1]['params']['amount'])->toBe(21250)
        ->and($transfers[1]['params']['destination'])->toBe($ben->stripe_connect_id);

    expect($campaign->escrowTransaction->total_released)->toBe('1250.00')
        ->and($ava->fresh()->total_earned)->toBe('850.00')
        ->and($ava->fresh()->pending_earnings)->toBe('0.00')
        ->and($ben->fresh()->total_earned)->toBe('212.50')
        ->and($cal->fresh()->total_earned)->toBe('0.00');

    Notification::assertSentTo($ava->user, EntryWon::class);
    Notification::assertSentTo($ava->user, PayoutProcessed::class);
    Notification::assertSentTo($ben->user, PayoutProcessed::class);
    Notification::assertSentTo($cal->user, EntryNotSelected::class);
    Notification::assertNotSentTo($ava->user, EntryNotSelected::class);

    // The winner now posts publicly — no second prize is paid.
    Flow::markLive($ava, $avaEntry);

    $live = $avaEntry->fresh();
    expect($live->status)->toBe('live')
        ->and($live->live_at)->not->toBeNull()
        ->and($live->platforms()->first()->pivot->posted_url)->toBe(Flow::TIKTOK_URL)
        ->and(Payout::count())->toBe(2)
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(2);
    Notification::assertSentTo($brand, EntryLive::class);

    // The winner's dashboard adds up.
    $this->actingAs($ava->user)->get(route('entries.creator.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('entries/creator/index')
            ->where('summary.total_earned', '850.00')
            ->where('summary.pending_earnings', '0.00')
            ->where('counts.live', 1));
});

it('awards a contest with no runner-up prize to the winner only', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest', ['runner_up_prize' => null]);
    $winner = Flow::submitEntry(Flow::creator('Ava'), $campaign);
    Flow::submitEntry(Flow::creator('Ben'), $campaign);

    Flow::selectWinner($brand, $winner);

    expect(Payout::pluck('payout_type')->all())->toBe(['contest_prize'])
        ->and($campaign->escrowTransaction()->first()->total_held)->toBe('1000.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('1000.00');
});

it('lets the brand pick a winner after closing the contest', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $entry = Flow::submitEntry(Flow::creator(), $campaign);
    Flow::close($brand, $campaign);

    Flow::selectWinner($brand, $entry);

    expect($campaign->fresh()->status)->toBe('completed')
        ->and($entry->fresh()->status)->toBe('won')
        ->and(Payout::where('payout_type', 'contest_prize')->sole()->status)->toBe('paid');
});

it('allows only one winner per contest', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $first = Flow::submitEntry(Flow::creator('Ava'), $campaign);
    $second = Flow::submitEntry(Flow::creator('Ben'), $campaign);

    Flow::selectWinner($brand, $first);

    Flow::expectAbort(403, 'Campaign must be active or closed to select a winner.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.select-winner', [$campaign, $second])));
    Flow::expectAbort(403, 'Campaign must be active or closed to select a winner.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.select-winner', [$campaign, $first])));

    expect(Payout::where('payout_type', 'contest_prize')->count())->toBe(1)
        ->and($second->fresh()->status)->toBe('not_selected');
});

it('refuses a second winner pick that loaded the contest before the first pick completed it', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $ava = Flow::submitEntry(Flow::creator('Ava'), $campaign);
    $ben = Flow::submitEntry(Flow::creator('Ben'), $campaign);

    // A second request (a double click, a teammate) loaded the contest and
    // Ben's entry while both were still open.
    $staleCampaign = Campaign::find($campaign->id);
    $staleBen = Entry::find($ben->id);

    Flow::selectWinner($brand, $ava);

    Flow::expectAbort(403, 'Campaign must be active or closed to select a winner.', fn () => app(EntryService::class)
        ->selectContestWinner($staleCampaign, $staleBen));

    expect(Payout::where('payout_type', 'contest_prize')->sole()->entry_id)->toBe($ava->id)
        ->and($campaign->contestDetails()->first()->winner_entry_id)->toBe($ava->id)
        ->and($ben->fresh()->status)->toBe('not_selected');
});

it('rejects an entry with a reason the creator is told about', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);

    $this->actingAs($brand)
        ->post(route('entries.brand.reject', [$campaign, $entry]), ['rejection_reason' => ''])
        ->assertSessionHasErrors('rejection_reason');
    expect($entry->fresh()->status)->toBe('pending_review');

    $this->actingAs($brand)
        ->post(route('entries.brand.reject', [$campaign, $entry]), ['rejection_reason' => 'The product is not shown.'])
        ->assertRedirect()
        ->assertSessionHas('success', 'Entry rejected.');

    expect($entry->fresh()->status)->toBe('rejected')
        ->and($entry->fresh()->rejection_reason)->toBe('The product is not shown.');
    Notification::assertSentTo($creator->user, EntryRejected::class);

    Flow::expectAbort(403, 'Only pending entries can be rejected.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.reject', [$campaign, $entry]), ['rejection_reason' => 'Again']));
    Flow::expectAbort(403, 'Only pending entries can be selected as winners.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.select-winner', [$campaign, $entry])));
    Flow::expectAbort(403, 'Only approved or winning entries can go live.', fn () => $this->actingAs($creator->user)
        ->post(route('entries.creator.live', $entry), ['platform_urls' => []]));
});

it('sends an entry back for edits, takes the resubmission and can still crown it', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);
    $firstVideo = $entry->video_url;

    $this->actingAs($brand)
        ->post(route('entries.brand.request-edit', [$campaign, $entry]), ['notes' => ''])
        ->assertSessionHasErrors('notes');

    $this->actingAs($brand)
        ->post(route('entries.brand.request-edit', [$campaign, $entry]), ['notes' => 'Show the SPF label up close.'])
        ->assertSessionHas('success', 'Edit request sent to the creator.');

    $editRequest = $entry->editRequests()->sole();
    expect($entry->fresh()->status)->toBe('draft')
        ->and($editRequest->status)->toBe('pending')
        ->and($editRequest->notes)->toBe('Show the SPF label up close.')
        ->and($editRequest->requested_by_user_id)->toBe($brand->id);
    Notification::assertSentTo($creator->user, EntryEditRequested::class);

    // Drafts drop out of the brand's review queue.
    $this->actingAs($brand)->get(route('entries.brand.index', $campaign))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 0)->where('counts.all', 0));

    // The creator resubmits with a new cut; the old upload is cleaned up.
    $this->actingAs($creator->user)
        ->post(route('entries.creator.resubmit', $campaign), Flow::entryPayload($campaign, [
            'caption' => 'Now with the SPF label up close',
            'video' => UploadedFile::fake()->create('recut.mp4', 640, 'video/mp4'),
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('entries.creator.show', $entry));

    $entry->refresh();
    expect($entry->status)->toBe('pending_review')
        ->and($entry->caption)->toBe('Now with the SPF label up close')
        ->and($entry->video_url)->not->toBe($firstVideo)
        ->and(Storage::disk('public')->exists($entry->video_url))->toBeTrue()
        ->and(Storage::disk('public')->exists($firstVideo))->toBeFalse()
        ->and($editRequest->fresh()->status)->toBe('addressed')
        ->and($editRequest->fresh()->addressed_at)->not->toBeNull();

    // Edit requests are only for entries awaiting review…
    Flow::selectWinner($brand, $entry);
    Flow::expectAbort(403, 'Edit requests can only be made on pending entries.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.request-edit', [$campaign, $entry]), ['notes' => 'One more change']));

    // …and only a draft can be resubmitted.
    $this->actingAs($creator->user)
        ->post(route('entries.creator.resubmit', $campaign), Flow::entryPayload($campaign))
        ->assertNotFound();
    expect($entry->fresh()->status)->toBe('won');
});

it('keeps entries and awards inside the owning brand and creator', function () {
    $brand = Flow::brand();
    $rival = Flow::brand(company: 'Rival Co');
    $campaign = Flow::launch($brand, 'contest');
    $otherCampaign = Flow::launch($rival, 'contest');
    $creator = Flow::creator('Ava');
    $stranger = Flow::creator('Stranger');
    $entry = Flow::submitEntry($creator, $campaign);
    $foreignEntry = Flow::submitEntry($stranger, $otherCampaign);

    Flow::expectAbort(403, 'You do not own this campaign.', fn () => $this->actingAs($rival)
        ->post(route('entries.brand.select-winner', [$campaign, $entry])));
    Flow::expectAbort(403, 'You do not own this campaign.', fn () => $this->actingAs($rival)
        ->get(route('entries.brand.show', [$campaign, $entry])));
    Flow::expectAbort(404, 'Entry does not belong to this campaign.', fn () => app(EntryService::class)
        ->selectContestWinner($campaign, $foreignEntry));
    $this->actingAs($brand)->post(route('entries.brand.select-winner', [$campaign, $foreignEntry]))->assertNotFound();
    $this->actingAs($brand)->get(route('entries.brand.show', [$campaign, $foreignEntry]))->assertNotFound();

    Flow::expectAbort(403, 'You do not own this entry.', fn () => $this->actingAs($stranger->user)
        ->get(route('entries.creator.show', $entry)));
    Flow::expectAbort(403, 'You do not own this entry.', fn () => $this->actingAs($stranger->user)
        ->post(route('entries.creator.live', $entry), ['platform_urls' => []]));

    // Roles: creators cannot review, brands cannot enter.
    $this->actingAs($creator->user)->post(route('entries.brand.select-winner', [$campaign, $entry]))->assertForbidden();
    $this->actingAs($brand)->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign))->assertForbidden();

    expect($entry->fresh()->status)->toBe('pending_review')
        ->and(Payout::count())->toBe(0);
});

it('lets only a won (or approved) entry go live, and only once', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $ava = Flow::creator('Ava');
    $ben = Flow::creator('Ben');
    $avaEntry = Flow::submitEntry($ava, $campaign);
    $benEntry = Flow::submitEntry($ben, $campaign);

    Flow::expectAbort(403, 'Only approved or winning entries can go live.', fn () => $this->actingAs($ava->user)
        ->post(route('entries.creator.live', $avaEntry), ['platform_urls' => []]));

    Flow::selectWinner($brand, $avaEntry);

    Flow::expectAbort(403, 'Only approved or winning entries can go live.', fn () => $this->actingAs($ben->user)
        ->post(route('entries.creator.live', $benEntry), ['platform_urls' => []]));

    Flow::markLive($ava, $avaEntry);

    Flow::expectAbort(403, 'Only approved or winning entries can go live.', fn () => $this->actingAs($ava->user)
        ->post(route('entries.creator.live', $avaEntry), ['platform_urls' => []]));
});

it('validates the posted links and ignores links for platforms the entry does not use', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::selectWinner($brand, $entry);
    $tiktok = Flow::platform('tiktok')->id;
    $instagram = Flow::platform('instagram')->id;

    $this->actingAs($creator->user)
        ->post(route('entries.creator.live', $entry), ['platform_urls' => [$tiktok => 'not a link']])
        ->assertSessionHasErrors("platform_urls.{$tiktok}");
    expect($entry->fresh()->status)->toBe('won');

    Flow::markLive($creator, $entry, [
        'tiktok' => Flow::TIKTOK_URL,
        'instagram' => 'https://www.instagram.com/reel/C0ffee/',
    ]);

    expect($entry->platforms()->pluck('platforms.id')->all())->toBe([$tiktok])
        ->and($entry->platforms()->first()->pivot->posted_url)->toBe(Flow::TIKTOK_URL)
        ->and($entry->platforms()->where('platforms.id', $instagram)->exists())->toBeFalse();
});

it('validates the entry wizard before anything reaches the brand', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    $store = fn (array $overrides) => $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, $overrides));

    $store(['video' => null])->assertSessionHasErrors(['video' => 'A video is required to submit your entry.']);
    $store(['video' => UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf')])->assertSessionHasErrors('video');
    $store(['platform_ids' => []])->assertSessionHasErrors('platform_ids');
    $store(['platform_ids' => ['01JNOTAREALPLATFORM0000000']])->assertSessionHasErrors('platform_ids.0');
    $store(['requirements_acknowledged' => null])->assertSessionHasErrors('requirements_acknowledged');
    $store(['content_type_id' => '01JNOTAREALCONTENTTYPE0000'])->assertSessionHasErrors('content_type_id');

    Flow::expectAbort(422, 'You must acknowledge all requirements before submitting.', fn () => $store(['requirements_acknowledged' => '0']));

    expect(Entry::count())->toBe(0);
    Notification::assertNotSentTo($brand, EntrySubmitted::class);
});

it('saves a draft that stays private until the creator submits it', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();

    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), [
            'save_draft' => '1',
            'caption' => 'First take',
            'video' => UploadedFile::fake()->create('take1.mp4', 300, 'video/mp4'),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('entries.creator.create', $campaign))
        ->assertSessionHas('success', 'Draft saved.');

    $draft = Entry::sole();
    expect($draft->status)->toBe('draft')
        ->and($draft->submitted_at)->toBeNull()
        ->and($draft->video_url)->not->toBeNull();
    Notification::assertNotSentTo($brand, EntrySubmitted::class);

    $this->actingAs($brand)->get(route('entries.brand.index', $campaign))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 0));

    // The wizard reopens on the draft…
    $this->actingAs($creator->user)->get(route('entries.creator.create', $campaign))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('entries/creator/submit')->where('entry.id', $draft->id));

    // …and submitting reuses the draft's video.
    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, ['video' => null]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('entries.creator.show', $draft));

    expect($draft->fresh()->status)->toBe('pending_review')
        ->and($draft->fresh()->video_url)->toBe($draft->video_url)
        ->and(Entry::count())->toBe(1);
    Notification::assertSentTo($brand, EntrySubmitted::class);

    // Once submitted, the wizard sends the creator to the entry instead.
    $this->actingAs($creator->user)->get(route('entries.creator.create', $campaign))
        ->assertRedirect(route('entries.creator.show', $draft))
        ->assertSessionHas('error', 'You already have an entry for this campaign.');
});

it('turns entries away from campaigns that are not live', function (string $state) {
    $brand = Flow::brand();
    $campaign = match ($state) {
        'draft' => Flow::createCampaign($brand, Flow::payload('contest')),
        'cancelled' => tap(Flow::launch($brand, 'contest'), fn ($c) => Flow::cancel($brand, $c)),
        'completed' => tap(Flow::launch($brand, 'contest'), function ($c) use ($brand) {
            Flow::selectWinner($brand, Flow::submitEntry(Flow::creator('Earlier Ed'), $c));
        }),
    };

    Flow::expectAbort(403, 'This campaign is not accepting entries.', fn () => $this->actingAs(Flow::creator('Late Lou')->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign)));
})->with(['draft', 'cancelled', 'completed']);

it('stops taking new creators once max_creators is reached, and frees the slot on rejection', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest', ['max_creators' => 1]);
    $first = Flow::submitEntry(Flow::creator('Ava'), $campaign);
    $ben = Flow::creator('Ben');

    Flow::expectAbort(403, 'This campaign has reached its maximum number of creators.', fn () => $this->actingAs($ben->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign)));

    $this->actingAs($brand)
        ->post(route('entries.brand.reject', [$campaign, $first]), ['rejection_reason' => 'Off brief'])
        ->assertSessionHas('success');

    Flow::submitEntry($ben, $campaign);
    expect($campaign->entries()->where('status', 'pending_review')->count())->toBe(1);
});

it('only enforces a passed deadline on new entries when deadline enforcement is on', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $campaign->update(['deadline' => now()->subDay()]);

    // Flag off (the default): late entries are still accepted.
    Flow::submitEntry(Flow::creator('Late but fine'), $campaign);

    config(['features.deadline_enforcement' => true]);
    Flow::expectAbort(403, 'The deadline for this campaign has passed.', fn () => $this->actingAs(Flow::creator('Too late')->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign)));

    expect($campaign->entries()->count())->toBe(1);
});

it('closes a contest at its deadline without choosing a winner, leaving the pick to the brand', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $entry = Flow::submitEntry(Flow::creator(), $campaign);
    $campaign->update(['deadline' => now()->subHour()]);

    ResolveContestDeadlineJob::dispatchSync($campaign->id);

    expect($campaign->fresh()->status)->toBe('closed')
        ->and($entry->fresh()->status)->toBe('pending_review')
        ->and(Payout::count())->toBe(0)
        ->and($campaign->escrowTransaction()->first()->status)->toBe('held');

    // Running again is harmless; the brand can still award the prize.
    ResolveContestDeadlineJob::dispatchSync($campaign->id);
    Flow::selectWinner($brand, $entry);

    expect($campaign->fresh()->status)->toBe('completed')
        ->and(Payout::where('payout_type', 'contest_prize')->sole()->status)->toBe('paid');

    ResolveContestDeadlineJob::dispatchSync($campaign->id);
    expect(Payout::count())->toBe(1);
});

it('leaves a contest cancelled when it was cancelled before its deadline job ran', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    Flow::submitEntry(Flow::creator(), $campaign);

    // The brand cancels while the contest is still running (once it has ended,
    // waiting entries block that), then the deadline passes.
    Flow::cancel($brand, $campaign);
    $this->travel(15)->days();
    ResolveContestDeadlineJob::dispatchSync($campaign->id);

    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and(Payout::count())->toBe(0);
});

it('never closes or splits the prize of a contest that was cancelled after it was loaded', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $entries = [Flow::submitEntry(Flow::creator('Ava'), $campaign), Flow::submitEntry(Flow::creator('Ben'), $campaign)];

    // The winner-window sweep works from a copy loaded before the brand
    // cancelled, which was just before the deadline.
    $stale = Campaign::with('contestDetails')->find($campaign->id);
    Flow::cancel($brand, $campaign);
    $this->travel(15)->days();

    $windows = app(ContestWinnerWindowService::class);
    $windows->process($stale);
    $windows->splitPrize($stale);

    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and(Payout::count())->toBe(0)
        ->and($campaign->contestDetails()->first()->prize_split_at)->toBeNull()
        ->and(array_map(fn (Entry $entry) => $entry->fresh()->status, $entries))->toBe(['pending_review', 'pending_review'])
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('1250.00');
});

// ── Prizes, notices and entry checks ─────────────────────────────────────

it('refunds an unused runner-up prize to the brand when the contest completes', function () {
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand, 'pi_test_contest');
    $campaign = Flow::launch($brand, 'contest'); // $1,000 + $250 runner-up

    // Only one entry, so nobody can take the runner-up prize.
    Flow::selectWinner($brand, Flow::submitEntry(Flow::creator(), $campaign));

    $escrow = $campaign->escrowTransaction()->first();
    $refunds = $stripe->callsTo('/v1/refunds', 'POST');
    expect($escrow->total_released)->toBe('1000.00')
        ->and($escrow->total_refunded)->toBe('250.00')
        ->and($escrow->status)->toBe('fully_released')
        ->and($escrow->stripe_refund_id)->toStartWith('re_fake_')
        ->and($refunds)->toHaveCount(1)
        ->and($refunds[0]['params']['payment_intent'])->toBe('pi_test_contest')
        ->and($refunds[0]['params']['amount'])->toBe(25000);
});

it('tells the winner by email what they won, before and after the platform fee', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::selectWinner($brand, $entry);

    $mail = (new EntryWon($entry->fresh()))->toMail($creator->user);

    expect($mail->introLines)->toContain('Your prize of $1,000.00 ($850.00 after the platform fee) will be transferred to your account.');
});

it('takes entries only on the platforms and content types the campaign asks for', function () {
    $campaign = Flow::launch(Flow::brand(), 'contest'); // TikTok + Instagram, GRWM
    $creator = Flow::creator();
    $store = fn (array $overrides) => $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, $overrides));

    $store(['platform_ids' => [Flow::platform('youtube')->id]])
        ->assertSessionHasErrors(['platform_ids' => 'Choose only platforms this campaign accepts.']);
    $store(['platform_ids' => [Flow::platform('tiktok')->id, Flow::platform('youtube')->id]])
        ->assertSessionHasErrors('platform_ids');
    $store(['content_type_id' => Flow::contentType('unboxing')->id])
        ->assertSessionHasErrors(['content_type_id' => 'Choose a content type this campaign accepts.']);
    expect(Entry::count())->toBe(0);

    $entry = Flow::submitEntry($creator, $campaign, ['platform_ids' => [Flow::platform('instagram')->id]]);
    expect($entry->platforms()->pluck('slug')->all())->toBe(['instagram'])
        ->and($entry->contentType->slug)->toBe('grwm');
});

it('keeps the brand’s edit request open while the creator only saves a draft', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);
    $this->actingAs($brand)
        ->post(route('entries.brand.request-edit', [$campaign, $entry]), ['notes' => 'Show the label'])
        ->assertSessionHas('success');

    $this->actingAs($creator->user)
        ->post(route('entries.creator.resubmit', $campaign), Flow::entryPayload($campaign, ['save_draft' => '1']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Draft saved.');

    expect($entry->editRequests()->sole()->status)->toBe('pending')
        ->and($entry->fresh()->status)->toBe('draft');

    // Submitting from the wizard (which posts the entry form) answers it.
    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, ['video' => null]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('entries.creator.show', $entry));

    $editRequest = $entry->editRequests()->sole();
    expect($editRequest->status)->toBe('addressed')
        ->and($editRequest->addressed_at)->not->toBeNull()
        ->and($entry->fresh()->status)->toBe('pending_review');
    $this->actingAs($brand)->get(route('entries.brand.index', $campaign))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 1));
});

it('stores no upload when a submission is refused', function () {
    $campaign = Flow::launch(Flow::brand(), 'contest', ['max_creators' => 1]);
    $creator = Flow::creator();
    $videos = fn () => Storage::disk('public')->allFiles('entries/videos');

    Flow::expectAbort(422, 'You must acknowledge all requirements before submitting.', fn () => $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, ['requirements_acknowledged' => '0'])));
    expect($videos())->toBeEmpty();

    Flow::submitEntry(Flow::creator('First In'), $campaign); // takes the only place

    Flow::expectAbort(403, 'This campaign has reached its maximum number of creators.', fn () => $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign)));

    expect(Entry::count())->toBe(1)
        ->and($videos())->toHaveCount(1);
});
