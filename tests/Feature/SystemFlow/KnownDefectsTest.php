<?php

declare(strict_types=1);

use App\Jobs\ResolveContestDeadlineJob;
use App\Jobs\SyncAllLiveEntriesJob;
use App\Models\Payout;
use App\Notifications\EntryNotSelected;
use App\Notifications\PayoutProcessed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

/*
|--------------------------------------------------------------------------
| Open design gaps found by the full system flow run (see
| context/full-system-flow-test-report.md).
|--------------------------------------------------------------------------
|
| Each test shows behaviour that needs a product decision, asserting what
| the app does TODAY so the suite stays green until that decision is made.
| When one is decided and built, rewrite its test to assert the new
| behaviour and move it into the matching flow test file.
|
| The defects this run found (BUG-01 to BUG-20) are fixed; their tests now
| assert the expected behaviour in the flow test files.
|
| Run only these:   ./vendor/bin/pest --group=known-defects
| Skip these:       ./vendor/bin/pest --exclude-group=known-defects
*/

uses(RefreshDatabase::class)->group('known-defects');

beforeEach(fn () => Flow::boot($this));
afterEach(fn () => FakeStripe::uninstall());

/**
 * GAP-01 (product decision). The brand can accept a Pitch at any lower price
 * inside its bid range without the creator agreeing; the creator is paid the
 * new price on posting.
 */
it('GAP-01: lets the brand cut an accepted pitch price without the creator agreeing', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch'); // bids $100–$500
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '400');

    Flow::acceptBid($brand, $entry, ['accepted_bid' => '100']);
    Flow::markLive($creator, $entry);

    expect($entry->pitchDetails()->first()->proposed_bid)->toBe('400.00')
        ->and(Payout::sole()->net_amount)->toBe('85.00');
});

/**
 * GAP-02 (product decision). The runner-up prize goes automatically to the
 * earliest remaining entry, not one the brand picks — and that creator is
 * also told their entry was "not selected".
 */
it('GAP-02: picks the runner-up automatically and tells them they were not selected', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $ava = Flow::creator('Ava First');
    $avaEntry = Flow::submitEntry($ava, $campaign);
    Flow::submitEntry(Flow::creator('Ben Second'), $campaign);
    $calEntry = Flow::submitEntry(Flow::creator('Cal Winner'), $campaign);

    Flow::selectWinner($brand, $calEntry);

    expect(Payout::where('payout_type', 'contest_runner_up')->sole()->entry_id)->toBe($avaEntry->id)
        ->and($avaEntry->fresh()->status)->toBe('not_selected');
    Notification::assertSentTo($ava->user, EntryNotSelected::class);
    Notification::assertSentTo($ava->user, PayoutProcessed::class);
});

/**
 * GAP-03 (product decision; deadline enforcement off — the default). A
 * contest keeps taking entries after its deadline, the deadline job only
 * closes it (its view-ranking branch can never run, because contest entries
 * only go live after winning), and an ended contest cannot be cancelled while
 * entries await a decision — so if the brand never picks, the prize stays in
 * escrow indefinitely.
 */
it('GAP-03: holds a contest prize indefinitely when the brand never picks a winner', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    Flow::submitEntry(Flow::creator('On time'), $campaign);
    $campaign->update(['deadline' => now()->subDays(30)]);
    Flow::submitEntry(Flow::creator('A month late'), $campaign);

    ResolveContestDeadlineJob::dispatchSync($campaign->id);

    expect($campaign->fresh()->status)->toBe('closed')
        ->and($campaign->entries()->where('status', 'pending_review')->count())->toBe(2)
        ->and(Payout::count())->toBe(0)
        ->and($campaign->escrowTransaction()->first()->status)->toBe('held');
    Flow::expectAbort(403, 'This contest has ended and creators are waiting for a result. Pick a winner, or reject the remaining entries to get your prize money back.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));
});

/**
 * GAP-06 (product decision; ripple closing refund off — the default). Ripple
 * campaigns never end on their own: milestones keep being paid after the
 * deadline and after the brand closes the campaign, until the brand ends it.
 * Ending pays the views reached so far and refunds the rest at once. With the
 * feature on, see RippleClosingTest.
 */
it('GAP-06: keeps paying ripple milestones after the deadline and after closing', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['max_payout_per_creator' => null]);
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);
    Flow::fakeTikTokViews(100_000, 200_000, 300_000);

    $campaign->update(['deadline' => now()->subDay()]);
    SyncAllLiveEntriesJob::dispatchSync();
    expect(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(1);

    Flow::close($brand, $campaign);
    SyncAllLiveEntriesJob::dispatchSync();
    expect(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(2);

    // $50 upfront and three $200 milestones are the creator's; $350 is unused.
    Flow::cancel($brand, $campaign);
    $escrow = $campaign->escrowTransaction()->first();
    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(3)
        ->and($escrow->total_released)->toBe('650.00')
        ->and($escrow->total_refunded)->toBe('350.00');
});
