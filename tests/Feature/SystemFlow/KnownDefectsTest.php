<?php

declare(strict_types=1);

use App\Jobs\ReleaseHeldPayoutsJob;
use App\Jobs\ResolveContestDeadlineJob;
use App\Jobs\SyncAllLiveEntriesJob;
use App\Models\Campaign;
use App\Models\Entry;
use App\Models\EntryRippleEarning;
use App\Models\EscrowTransaction;
use App\Models\Payout;
use App\Models\PlatformSetting;
use App\Models\ViewSyncLog;
use App\Notifications\EntryNotSelected;
use App\Notifications\EntrySubmitted;
use App\Notifications\EntryWon;
use App\Notifications\PayoutProcessed;
use App\Services\PayoutService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

/*
|--------------------------------------------------------------------------
| Known defects found by the full system flow run (see
| context/full-system-flow-test-report.md).
|--------------------------------------------------------------------------
|
| Each test reproduces a defect through the real flow and asserts what the
| app does TODAY, so the suite stays green while the bug is open. The
| docblock says what should happen instead. When a defect is fixed, its test
| will fail: rewrite it to assert the expected behaviour and move it into
| the matching flow test file.
|
| Run only these:   ./vendor/bin/pest --group=known-defects
| Skip these:       ./vendor/bin/pest --exclude-group=known-defects
*/

uses(RefreshDatabase::class)->group('known-defects');

beforeEach(fn () => Flow::boot($this));
afterEach(fn () => FakeStripe::uninstall());

/**
 * BUG-01 (Critical). Expected: a Pitch entry is paid exactly once.
 * Today: posting pays the accepted bid automatically (EntryService::markLive),
 * and the brand's "Confirm post & pay" button — shown on every live Pitch
 * entry — creates and transfers another payout on every click.
 */
it('BUG-01: pays a pitch again every time the brand confirms the post', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '300');
    Flow::acceptBid($brand, $entry);
    Flow::markLive($creator, $entry);

    expect(Payout::count())->toBe(1);

    $confirmPostAndPay = fn () => $this->actingAs($brand)
        ->post(route('entries.brand.confirm-live', [$campaign, $entry]))
        ->assertSessionHas('success', 'Post confirmed. Payout has been queued.');
    $confirmPostAndPay();
    $confirmPostAndPay();

    expect(Payout::where('payout_type', 'pitch_payment')->where('status', 'paid')->count())->toBe(3)
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(3)
        ->and($creator->fresh()->total_earned)->toBe('765.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('900.00');
});

/**
 * BUG-02 (High). Expected: a Pitch payment is released only after the brand
 * confirms the content is live (spec 4.8 / 6.6), or at least only with a
 * posted link to check. Today: the creator's own "Mark as live", with no link
 * at all, releases the money.
 */
it('BUG-02: releases the pitch payment on the creator’s word, with no posted link', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '300');
    Flow::acceptBid($brand, $entry);

    $this->actingAs($creator->user)
        ->post(route('entries.creator.live', $entry))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('entries.creator.show', $entry));

    expect($entry->fresh()->status)->toBe('live')
        ->and($entry->platforms()->first()->pivot->posted_url)->toBeNull()
        ->and(Payout::sole()->status)->toBe('paid')
        ->and(Payout::sole()->net_amount)->toBe('255.00');
});

/**
 * BUG-03 (Critical). Expected: once an entry has been submitted, posting the
 * entry form again is refused (the wizard's GET page already redirects).
 * Today: a direct POST resets an approved entry to review, and approving it
 * again pays the Ripple upfront fee a second time.
 */
it('BUG-03: lets a creator resubmit an approved entry and be paid the upfront fee twice', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);

    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('entries.creator.show', $entry));

    expect($entry->fresh()->status)->toBe('pending_review');
    Notification::assertSentToTimes($brand, EntrySubmitted::class, 2);

    Flow::approveRipple($brand, $entry);

    expect(Payout::where('payout_type', 'ripple_initial_fee')->where('status', 'paid')->count())->toBe(2)
        ->and(EntryRippleEarning::where('type', 'initial_fee')->count())->toBe(2)
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('100.00')
        ->and($creator->fresh()->total_earned)->toBe('85.00');
});

/**
 * BUG-04 (Critical). Expected: a failed platform API call is logged as a
 * failed sync and leaves the stored view count alone. Today: TikTok/YouTube
 * providers return 0 on an HTTP error, the 0 is saved as a successful sync,
 * and the next good sync pays every milestone again.
 */
it('BUG-04: pays the same milestones again after a failed TikTok sync', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['max_payout_per_creator' => null, 'total_budget' => '5000']);
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);
    Flow::fakeTikTokViews(250_000, 'error', 250_000);

    SyncAllLiveEntriesJob::dispatchSync();   // 2 milestones — correct
    SyncAllLiveEntriesJob::dispatchSync();   // API down
    SyncAllLiveEntriesJob::dispatchSync();   // 250k again

    $failedSync = ViewSyncLog::orderBy('synced_at')->orderBy('id')->get()[1];
    expect($failedSync->success)->toBeTrue()
        ->and($failedSync->view_count)->toBe(0)
        ->and(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(4)
        ->and(EntryRippleEarning::where('type', 'milestone')->orderBy('id')->pluck('milestone_number')->all())->toBe([1, 2, 1, 2])
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('850.00');
});

/**
 * BUG-05a (High). Expected: cancelling refunds only what is not owed —
 * held/pending payouts stay reserved (or are cancelled). Today: the refund is
 * total_held − total_released, so a payout still held for the creator is
 * refunded to the brand AND later paid to the creator.
 */
it('BUG-05a: refunds money that is still owed to a creator, then pays the creator too', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator('No Bank Yet', payoutReady: false);
    Flow::approveRipple($brand, Flow::submitEntry($creator, $campaign));

    Flow::cancel($brand, $campaign);
    $creator = Flow::connectPayoutAccount($creator);
    app(PayoutService::class)->releaseHeldPayouts($creator);

    $escrow = $campaign->escrowTransaction()->first();
    expect(Payout::sole()->status)->toBe('paid')
        ->and($escrow->total_held)->toBe('1000.00')
        ->and($escrow->total_refunded)->toBe('1000.00')
        ->and($escrow->total_released)->toBe('50.00');
});

/**
 * BUG-05b (High). Expected: a cancelled campaign stops all payouts. Today: an
 * accepted Pitch can still be marked live after the brand cancelled (and was
 * refunded), and the creator is paid.
 */
it('BUG-05b: pays an accepted pitch that goes live after the campaign was cancelled and refunded', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '300');
    Flow::acceptBid($brand, $entry);

    Flow::cancel($brand, $campaign);
    Flow::markLive($creator, $entry);

    $escrow = $campaign->escrowTransaction()->first();
    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and(Payout::sole()->status)->toBe('paid')
        ->and($escrow->total_refunded)->toBe('1000.00')
        ->and($escrow->total_released)->toBe('300.00');
});

/**
 * BUG-05c (High). Expected: view syncs stop paying milestones once a campaign
 * is cancelled. Today: SyncAllLiveEntriesJob ignores the campaign status.
 */
it('BUG-05c: keeps paying ripple milestones after the campaign was cancelled and refunded', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);

    Flow::cancel($brand, $campaign);
    Flow::fakeTikTokViews(250_000);
    SyncAllLiveEntriesJob::dispatchSync();

    $escrow = $campaign->escrowTransaction()->first();
    expect(Payout::where('payout_type', 'ripple_milestone')->where('status', 'paid')->count())->toBe(2)
        ->and($escrow->total_refunded)->toBe('950.00')
        ->and($escrow->total_released)->toBe('450.00');
});

/**
 * BUG-05d (High). Expected: entries on a cancelled campaign cannot be
 * approved. Today: approving a pending Ripple entry after cancelling pays the
 * upfront fee out of escrow that was already refunded.
 */
it('BUG-05d: pays the ripple upfront fee when the brand approves after cancelling', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $entry = Flow::submitEntry(Flow::creator(), $campaign);

    Flow::cancel($brand, $campaign);
    Flow::approveRipple($brand, $entry);

    expect(Payout::sole()->status)->toBe('paid')
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('1000.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('50.00');
});

/**
 * BUG-06 (High, latent on PostgreSQL; real Stripe mode). Expected: cancelling
 * a republished campaign refunds the new deposit. Today:
 * Campaign::escrowTransaction() is a plain hasOne with no ordering, so which
 * deposit row cancel() (and every payout's total_released update) gets is up
 * to the database's query plan. SQLite happens to use the (campaign_id,
 * status) index, which sorts 'held' before 'refunded', so the normal flow
 * works locally. With a table scan — what PostgreSQL does on small tables —
 * the second cancel finds the first, already-refunded deposit and the second
 * card charge is never refunded. Dropping the index here (rolled back with
 * the test) reproduces that plan.
 */
it('BUG-06: never refunds the second deposit after cancel → republish → cancel (table-scan plan)', function () {
    DB::statement('DROP INDEX escrow_transactions_campaign_id_status_index');
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand, 'pi_test_deposit_1', 'pi_test_deposit_2');
    $campaign = Flow::launch($brand, 'contest');

    Flow::cancel($brand, $campaign);
    $this->actingAs($brand)->post(route('campaigns.brand.republish', $campaign))->assertRedirect();
    Flow::cancel($brand, $campaign);

    $deposits = EscrowTransaction::where('campaign_id', $campaign->id)->orderBy('id')->get();
    expect($campaign->escrowTransaction()->toRawSql())->not->toContain('order by')
        ->and($stripe->callsTo('/v1/payment_intents', 'POST'))->toHaveCount(2)
        ->and($stripe->callsTo('/v1/refunds', 'POST'))->toHaveCount(1)
        ->and($stripe->callsTo('/v1/refunds', 'POST')[0]['params']['payment_intent'])->toBe('pi_test_deposit_1')
        ->and($campaign->fresh()->status)->toBe('cancelled')
        ->and($deposits->pluck('stripe_payment_intent_id')->all())->toBe(['pi_test_deposit_1', 'pi_test_deposit_2'])
        ->and($deposits->pluck('status')->all())->toBe(['refunded', 'held']);
});

/**
 * BUG-07 (High). Expected: a Ripple fee cannot exceed the budget, and
 * approvals stop when the remaining budget cannot cover another fee.
 * Today: neither is checked, so payouts exceed the escrowed budget.
 */
it('BUG-07: approves ripple upfront fees beyond the campaign budget', function () {
    $brand = Flow::brand();

    // A fee larger than the whole budget is accepted.
    Flow::createCampaign($brand, Flow::payload('ripple', ['initial_fee' => '500', 'total_budget' => '100']));

    $campaign = Flow::launch($brand, 'ripple', ['initial_fee' => '60', 'total_budget' => '100', 'max_payout_per_creator' => null]);
    Flow::approveRipple($brand, Flow::submitEntry(Flow::creator('Ava'), $campaign));
    Flow::approveRipple($brand, Flow::submitEntry(Flow::creator('Ben'), $campaign));

    expect(Payout::where('status', 'paid')->sum('gross_amount'))->toEqual(120)
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('120.00')
        ->and($campaign->escrowTransaction()->first()->total_held)->toBe('100.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('120.00');
});

/**
 * BUG-08 (Critical). Expected: a Pitch bid must sit inside the brand's
 * min/max range (as applications are checked) and accepted bids must fit the
 * budget cap. Today: an entry can bid any amount, the brand can accept it,
 * and the payout exceeds the escrowed budget.
 */
it('BUG-08: accepts and pays a pitch bid far above the brand’s max bid and budget', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch'); // bids $100–$500, budget cap $1,000
    $creator = Flow::creator();
    Flow::approveApplication($brand, Flow::apply($creator, $campaign, ['proposed_rate' => '300']));

    $entry = Flow::submitEntry($creator, $campaign, ['proposed_bid' => '5000']);
    Flow::acceptBid($brand, $entry);
    Flow::markLive($creator, $entry);

    expect($entry->pitchDetails()->first()->accepted_bid)->toBe('5000.00')
        ->and(Payout::sole()->gross_amount)->toBe('5000.00')
        ->and(Payout::sole()->status)->toBe('paid')
        ->and($campaign->escrowTransaction()->first()->total_held)->toBe('1000.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('5000.00');
});

/**
 * BUG-09 (Medium). Expected: a $0 upfront fee creates no payout (as Pitch
 * markLive already skips $0). Today: a $0 payout is created and a Stripe
 * transfer is attempted for it — with no amount at all, because
 * PayoutService builds the request with array_filter(), which drops the 0.
 * Real Stripe rejects that ("Missing required param: amount"), so the payout
 * fails twice and alerts every admin.
 */
it('BUG-09: creates a $0 payout and sends Stripe a transfer with no amount', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['initial_fee' => '0']);
    Flow::approveRipple($brand, Flow::submitEntry(Flow::creator(), $campaign));

    $transfers = FakeStripe::current()->callsTo('/v1/transfers');
    expect(Payout::sole()->gross_amount)->toBe('0.00')
        ->and($transfers)->toHaveCount(1)
        ->and($transfers[0]['params'])->not->toHaveKey('amount')
        ->and($transfers[0]['params']['destination'])->toStartWith('acct_test_');
});

/**
 * BUG-10 (High). Expected: milestones count the entry's total verified views
 * across platforms (the variables are even named $…TotalViews). Today: each
 * platform is compared with its own previous count, so cross-platform views
 * never add up and milestone numbers repeat.
 */
it('BUG-10: counts milestones per platform instead of on total views', function () {
    $brand = Flow::brand();
    $tiktok = Flow::platform('tiktok')->id;
    $youtube = Flow::platform('youtube')->id;
    $campaign = Flow::launch($brand, 'ripple', ['platform_ids' => [$tiktok, $youtube], 'max_payout_per_creator' => null]);
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    Flow::connectSocial($creator, 'youtube');
    $entry = Flow::submitEntry($creator, $campaign, ['platform_ids' => [$tiktok, $youtube]]);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry, ['tiktok' => Flow::TIKTOK_URL, 'youtube' => Flow::YOUTUBE_URL]);
    Flow::fakeTikTokViews(60_000, 150_000);
    Flow::fakeYouTubeViews(60_000, 150_000);

    // 120,000 views in total — should be milestone 1.
    SyncAllLiveEntriesJob::dispatchSync();
    expect(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(0);

    // 300,000 views in total — should be milestones 1–3.
    SyncAllLiveEntriesJob::dispatchSync();
    expect(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(2)
        ->and(EntryRippleEarning::where('type', 'milestone')->pluck('milestone_number')->all())->toBe([1, 1]);
});

/**
 * BUG-11 (Medium). Expected: the plan's active-campaign limit and an active
 * subscription are checked when publishing (EnsureBrandCampaignLimit's own
 * docblock says "create or publish"). Today: only creation is checked, and
 * drafts do not count, so a Starter brand can run any number of campaigns
 * and a lapsed subscriber can keep publishing.
 */
it('BUG-11: lets a brand publish past its plan limit, and without a subscription', function () {
    $brand = Flow::brand(plan: 'starter'); // 3 active campaigns
    $drafts = collect(range(1, 4))->map(fn (int $i) => Flow::createCampaign($brand, Flow::payload('contest', ['title' => "Draft {$i}"])));
    $drafts->each(fn (Campaign $draft) => Flow::publish($brand, $draft));

    expect(Campaign::where('status', 'active')->count())->toBe(4);

    $lapsed = Flow::brand(plan: 'starter', company: 'Lapsed Co');
    $draft = Flow::createCampaign($lapsed, Flow::payload('ripple'));
    $lapsed->subscriptions()->update(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);

    Flow::publish($lapsed, $draft);
    expect($draft->fresh()->status)->toBe('active');
});

/**
 * BUG-12 (Medium). Expected: an unused runner-up prize is refunded when the
 * contest completes. Today: with a single entry the runner-up prize stays in
 * escrow, and a completed campaign can be neither cancelled nor republished.
 */
it('BUG-12: keeps an unused runner-up prize in escrow with no way to get it back', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest'); // $1,000 + $250 runner-up
    Flow::selectWinner($brand, Flow::submitEntry(Flow::creator(), $campaign));

    $escrow = $campaign->escrowTransaction()->first();
    expect($escrow->total_held)->toBe('1250.00')
        ->and($escrow->total_released)->toBe('1000.00')
        ->and($escrow->total_refunded)->toBe('0.00');

    Flow::expectAbort(403, 'This campaign cannot be cancelled.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));
    Flow::expectAbort(403, 'Only closed or cancelled campaigns can be republished.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.republish', $campaign)));
});

/**
 * BUG-13 (Medium). Expected: the "You won" email states the prize. Today:
 * it reads a relation that does not exist (contestDetail), so it says $0.
 */
it('BUG-13: tells the winner by email that their prize is $0', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::selectWinner($brand, $entry);

    $mail = (new EntryWon($entry->fresh()))->toMail($creator->user);

    expect($mail->introLines)->toContain('Prize: $0 will be transferred to your account.');
});

/**
 * BUG-14 (Medium). Expected: an entry may only target the campaign's allowed
 * platforms and content types. Today: any platform or content type passes,
 * so a TikTok/Instagram campaign accepts a YouTube "unboxing" entry.
 */
it('BUG-14: accepts entries on platforms and content types the campaign does not allow', function () {
    $campaign = Flow::launch(Flow::brand(), 'contest'); // TikTok + Instagram, GRWM

    $entry = Flow::submitEntry(Flow::creator(), $campaign, [
        'platform_ids' => [Flow::platform('youtube')->id],
        'content_type_id' => Flow::contentType('unboxing')->id,
    ]);

    expect($entry->platforms()->pluck('slug')->all())->toBe(['youtube'])
        ->and($entry->contentType->slug)->toBe('unboxing');
});

/**
 * BUG-15 (Medium). Expected: once a creator's balance reaches the minimum
 * payout, every held payout is sent. Today: only the payout that crossed
 * the threshold is sent; the earlier ones stay pending, and the hourly
 * ReleaseHeldPayoutsJob skips them because the remaining balance is under
 * the minimum again.
 */
it('BUG-15: strands small payouts held under the minimum payout threshold', function () {
    PlatformSetting::current()->update(['min_creator_payout' => '100.00']);
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);           // $42.50 net, held
    Flow::markLive($creator, $entry);
    Flow::fakeTikTokViews(100_000);
    SyncAllLiveEntriesJob::dispatchSync();          // $170 net milestone → balance $212.50
    ReleaseHeldPayoutsJob::dispatchSync();

    expect(Payout::where('payout_type', 'ripple_milestone')->sole()->status)->toBe('paid')
        ->and(Payout::where('payout_type', 'ripple_initial_fee')->sole()->status)->toBe('pending')
        ->and($creator->fresh()->pending_earnings)->toBe('42.50');
});

/**
 * BUG-16 (Low). Expected: platform fee + creator net always equals gross.
 * Today: fee and net are rounded separately, so for many amounts they add up
 * to one cent more than the gross.
 */
it('BUG-16: books a fee and net that add up to a cent more than the gross', function (string $gross, string $fee, string $net) {
    $amounts = app(PayoutService::class)->calculateAmounts($gross, '15.00');

    expect([$amounts->fee, $amounts->net])->toBe([$fee, $net])
        ->and(bcadd($amounts->fee, $amounts->net, 2))->toBe(bcadd($gross, '0.01', 2));
})->with([
    ['0.10', '0.02', '0.09'],
    ['1.10', '0.17', '0.94'],
    ['12.30', '1.85', '10.46'],
    ['99.90', '14.99', '84.92'],
]);

/**
 * BUG-17 (Low). Expected: escrow moves to partially_released / fully_released
 * (with fully_released_at) as payouts go out. Today: it stays "held" even
 * when every cent has been paid out.
 */
it('BUG-17: leaves escrow marked as held after it has been fully paid out', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest', ['runner_up_prize' => null]);
    Flow::selectWinner($brand, Flow::submitEntry(Flow::creator(), $campaign));

    $escrow = $campaign->escrowTransaction()->first();
    expect($escrow->total_released)->toBe($escrow->total_held)
        ->and($escrow->status)->toBe('held')
        ->and($escrow->fully_released_at)->toBeNull();
});

/**
 * BUG-18 (Low). Expected: saving a draft while addressing an edit request
 * leaves the request pending. Today: the request is marked "addressed" while
 * the entry stays a draft the brand cannot see.
 */
it('BUG-18: marks an edit request addressed when the creator only saved a draft', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);
    $this->actingAs($brand)
        ->post(route('entries.brand.request-edit', [$campaign, $entry]), ['notes' => 'Show the label'])
        ->assertSessionHas('success');

    $this->actingAs($creator->user)
        ->post(route('entries.creator.resubmit', $campaign), Flow::entryPayload($campaign, ['save_draft' => '1']))
        ->assertSessionHasNoErrors();

    expect($entry->editRequests()->sole()->status)->toBe('addressed')
        ->and($entry->fresh()->status)->toBe('draft');
    $this->actingAs($brand)->get(route('entries.brand.index', $campaign))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 0));
});

/**
 * BUG-19 (Medium). Expected: campaign search works on every supported
 * database. Today: discovery search uses PostgreSQL-only `ilike`, so it
 * crashes on SQLite — the local and CI database — and cannot be tested.
 */
it('BUG-19: crashes campaign discovery search on SQLite', function () {
    Flow::launch(Flow::brand(), 'contest');
    $creator = Flow::creator();

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($creator->user)->get(route('campaigns.creator.index', ['search' => 'glow'])))
        ->toThrow(QueryException::class);
});

/**
 * BUG-20 (Low). Expected: a refused submission leaves no file behind.
 * Today: the video is stored before the submission is checked, so every
 * refused attempt (unticked requirements, closed campaign, full campaign,
 * no approved application) leaves an orphaned upload in storage.
 */
it('BUG-20: keeps the uploaded video when a submission is refused', function () {
    $campaign = Flow::launch(Flow::brand(), 'contest');
    $creator = Flow::creator();

    Flow::expectAbort(422, 'You must acknowledge all requirements before submitting.', fn () => $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, ['requirements_acknowledged' => '0'])));

    expect(Entry::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles('entries/videos'))->toHaveCount(1);
});

/**
 * GAP-01 (product decision). The brand can accept a Pitch at any lower price
 * without the creator agreeing; the creator is paid the new price on posting.
 */
it('GAP-01: lets the brand cut an accepted pitch price without the creator agreeing', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    $creator = Flow::creator();
    $entry = Flow::placeBid($brand, $creator, $campaign, '400');

    Flow::acceptBid($brand, $entry, ['accepted_bid' => '1']);
    Flow::markLive($creator, $entry);

    expect($entry->pitchDetails()->first()->proposed_bid)->toBe('400.00')
        ->and(Payout::sole()->net_amount)->toBe('0.85');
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
 * only go live after winning), and a closed contest cannot be cancelled — so
 * if the brand never picks, the prize stays in escrow indefinitely.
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
    Flow::expectAbort(403, 'This campaign cannot be cancelled.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));
});

/**
 * GAP-06 (product decision). Ripple campaigns never end on their own:
 * milestones keep being paid after the deadline and after the brand closes
 * the campaign, and a closed campaign cannot be cancelled to recover the
 * unspent budget (it has to be republished first).
 */
it('GAP-06: keeps paying ripple milestones after the deadline and after closing', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['max_payout_per_creator' => null]);
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);
    Flow::fakeTikTokViews(100_000, 200_000);

    $campaign->update(['deadline' => now()->subDay()]);
    SyncAllLiveEntriesJob::dispatchSync();
    expect(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(1);

    Flow::close($brand, $campaign);
    SyncAllLiveEntriesJob::dispatchSync();
    expect(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(2);

    Flow::expectAbort(403, 'This campaign cannot be cancelled.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));
});
