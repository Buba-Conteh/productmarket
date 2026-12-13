<?php

declare(strict_types=1);

use App\Jobs\SyncAllLiveEntriesJob;
use App\Models\Entry;
use App\Models\EntryRippleEarning;
use App\Models\Payout;
use App\Models\ViewSyncLog;
use App\Notifications\EntryApproved;
use App\Notifications\EntrySubmitted;
use App\Notifications\PayoutProcessed;
use App\Services\EntryService;
use App\Services\PayoutService;
use App\Services\Social\ViewSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

/*
| System flow — Ripple: creator submits → brand approves (upfront fee paid)
| → creator posts → verified view syncs pay a milestone per N views until the
| per-creator cap or the campaign budget runs out.
|
| Campaign terms (SystemFlow::payload): $50 upfront fee, $2 RPM, a milestone
| every 100,000 views ($200 gross each), $500 cap per creator, $1,000 budget.
*/

uses(RefreshDatabase::class);

beforeEach(fn () => Flow::boot($this));
afterEach(fn () => FakeStripe::uninstall());

it('runs a ripple end to end: approved fee → posted → milestones up to the creator cap → unspent budget refunded', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator('Rae Ripple');
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);

    // Approval pays the upfront fee straight away.
    Flow::approveRipple($brand, $entry);

    $fee = Payout::sole();
    expect($entry->fresh()->status)->toBe('approved')
        ->and($fee->payout_type)->toBe('ripple_initial_fee')
        ->and([$fee->gross_amount, $fee->platform_fee, $fee->net_amount])->toBe(['50.00', '7.50', '42.50'])
        ->and($fee->status)->toBe('paid')
        ->and(FakeStripe::current()->callsTo('/v1/transfers')[0]['params']['amount'])->toBe(4250)
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('50.00');
    $initial = EntryRippleEarning::sole();
    expect($initial->type)->toBe('initial_fee')
        ->and($initial->milestone_number)->toBe(0)
        ->and($initial->payout_id)->toBe($fee->id);
    Notification::assertSentTo($creator->user, EntryApproved::class);

    // The creator posts; three scheduled syncs follow.
    Flow::markLive($creator, $entry);
    Flow::fakeTikTokViews(250_000, 260_000, 1_000_000);

    // Sync 1 — 250k views: milestones 1 and 2, $200 each.
    SyncAllLiveEntriesJob::dispatchSync();
    expect(Payout::where('payout_type', 'ripple_milestone')->pluck('gross_amount')->all())->toBe(['200.00', '200.00']);

    // Sync 2 — 260k views: no new milestone.
    SyncAllLiveEntriesJob::dispatchSync();
    expect(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(2);

    // Sync 3 — 1M views: only $50 left under the $500 creator cap, then it stops.
    SyncAllLiveEntriesJob::dispatchSync();

    $milestones = Payout::where('payout_type', 'ripple_milestone')->orderBy('id')->get();
    expect($milestones->pluck('gross_amount')->all())->toBe(['200.00', '200.00', '50.00'])
        ->and($milestones->pluck('net_amount')->all())->toBe(['170.00', '170.00', '42.50'])
        ->and($milestones->pluck('status')->unique()->all())->toBe(['paid'])
        ->and(EntryRippleEarning::where('type', 'milestone')->orderBy('milestone_number')->pluck('views_at_milestone')->all())
        ->toBe([100_000, 200_000, 300_000]);

    $pivot = $entry->platforms()->first()->pivot;
    expect((int) $pivot->verified_view_count)->toBe(1_000_000)
        ->and((int) $pivot->comment_count)->toBe(42)
        ->and(ViewSyncLog::where('success', true)->pluck('view_count')->all())->toBe([250_000, 260_000, 1_000_000]);

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://open.tiktokapis.com/v2/video/list/')
        && $request['filters']['video_ids'] === ['7300000000000000001']
        && $request->hasHeader('Authorization', 'Bearer token_tiktok'));

    // Totals: $500 gross to the creator ($425 net), $500 of escrow released.
    expect($campaign->rippleDetails()->first()->budget_spent)->toBe('500.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('500.00')
        ->and($creator->fresh()->total_earned)->toBe('425.00')
        ->and($creator->fresh()->pending_earnings)->toBe('0.00')
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toHaveCount(4);
    Notification::assertSentToTimes($creator->user, PayoutProcessed::class, 4);

    // Ending the campaign returns the unspent half of the budget.
    Flow::cancel($brand, $campaign);
    $escrow = $campaign->escrowTransaction()->first();
    expect($escrow->status)->toBe('refunded')
        ->and($escrow->total_refunded)->toBe('500.00');
});

it('stops milestone payouts when the campaign budget runs out', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['total_budget' => '300', 'max_payout_per_creator' => null]);
    $ava = Flow::creator('Ava');
    $ben = Flow::creator('Ben');
    Flow::connectSocial($ava, 'tiktok');
    Flow::connectSocial($ben, 'tiktok');
    $avaEntry = Flow::submitEntry($ava, $campaign);
    $benEntry = Flow::submitEntry($ben, $campaign);
    Flow::approveRipple($brand, $avaEntry);
    Flow::approveRipple($brand, $benEntry);
    Flow::markLive($ava, $avaEntry);
    Flow::markLive($ben, $benEntry);

    // Ava syncs first (150k → $200 milestone uses the last $200), then Ben (250k → nothing left).
    Flow::fakeTikTokViews(150_000, 250_000);
    SyncAllLiveEntriesJob::dispatchSync();

    expect(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(1)
        ->and(Payout::where('payout_type', 'ripple_milestone')->sole()->entry_id)->toBe($avaEntry->id)
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('300.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('300.00');
});

it('trims the last milestone to the budget that is left', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['total_budget' => '330', 'max_payout_per_creator' => null]);
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);

    Flow::fakeTikTokViews(900_000);
    SyncAllLiveEntriesJob::dispatchSync();

    // $50 fee + $200 + $80 (the rest of the $330 budget).
    expect(Payout::where('payout_type', 'ripple_milestone')->orderBy('id')->pluck('gross_amount')->all())->toBe(['200.00', '80.00'])
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('330.00');
});

it('pays milestones from YouTube views as well', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['platform_ids' => [Flow::platform('youtube')->id]]);
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'youtube');
    $entry = Flow::submitEntry($creator, $campaign, ['platform_ids' => [Flow::platform('youtube')->id]]);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry, ['youtube' => Flow::YOUTUBE_URL]);

    Flow::fakeYouTubeViews(150_000);
    SyncAllLiveEntriesJob::dispatchSync();

    expect(Payout::where('payout_type', 'ripple_milestone')->sole()->gross_amount)->toBe('200.00');
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://www.googleapis.com/youtube/v3/videos')
        && $request['id'] === 'dQw4w9WgXcQ'
        && $request['part'] === 'statistics');
});

it('logs a failed sync and pays nothing when the creator has no connected account for the platform', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);

    SyncAllLiveEntriesJob::dispatchSync();

    $log = ViewSyncLog::sole();
    expect($log->success)->toBeFalse()
        ->and($log->error_message)->toBe('No connected social account for this platform.')
        ->and(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(0);
    Http::assertNothingSent();
});

it('does not sync approved entries that have not been posted, or entries that were never approved', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $approved = Flow::creator('Approved Al');
    $pending = Flow::creator('Pending Pat');
    Flow::connectSocial($approved, 'tiktok');
    Flow::connectSocial($pending, 'tiktok');
    Flow::approveRipple($brand, Flow::submitEntry($approved, $campaign));
    Flow::submitEntry($pending, $campaign);

    SyncAllLiveEntriesJob::dispatchSync();

    expect(ViewSyncLog::count())->toBe(0)
        ->and(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(0);
    Http::assertNothingSent();
});

it('guards ripple approval against repeats and other entry types', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);

    Flow::approveRipple($brand, $entry);
    Flow::expectAbort(403, 'Only pending entries can be approved.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-ripple', [$campaign, $entry])));

    $contest = Flow::launch($brand, 'contest');
    $contestEntry = Flow::submitEntry(Flow::creator('Contest Cal'), $contest);
    Flow::expectAbort(403, 'This entry is not a Ripple entry.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-ripple', [$contest, $contestEntry])));

    $rejected = Flow::submitEntry(Flow::creator('Rejected Rex'), $campaign);
    $this->actingAs($brand)
        ->post(route('entries.brand.reject', [$campaign, $rejected]), ['rejection_reason' => 'Off brief'])
        ->assertSessionHas('success');
    Flow::expectAbort(403, 'Only pending entries can be approved.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-ripple', [$campaign, $rejected])));

    expect(Payout::where('payout_type', 'ripple_initial_fee')->count())->toBe(1);
});

// ── Paying each fee and milestone once, from the budget held in escrow ───

it('never takes a second submission of an entry that was already submitted', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);

    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign))
        ->assertRedirect(route('entries.creator.show', $entry))
        ->assertSessionHas('error', 'You already have an entry for this campaign.');

    expect($entry->fresh()->status)->toBe('approved')
        ->and(Storage::disk('public')->allFiles('entries/videos'))->toHaveCount(1);
    Notification::assertSentToTimes($brand, EntrySubmitted::class, 1);

    // Nor can a draft save turn it back into a draft.
    Flow::expectAbort(403, 'You have already submitted an entry for this campaign.', fn () => app(EntryService::class)
        ->saveDraft($creator, $campaign, ['caption' => 'Back to draft']));

    Flow::expectAbort(403, 'Only pending entries can be approved.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-ripple', [$campaign, $entry])));

    expect(Payout::where('payout_type', 'ripple_initial_fee')->count())->toBe(1)
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('50.00');
});

it('logs a failed or lower view reading without lowering the count, so milestones are never paid twice', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['max_payout_per_creator' => null, 'total_budget' => '5000']);
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);
    Flow::fakeTikTokViews(250_000, 'error', 200_000, 320_000);
    $storedViews = fn () => (int) $entry->platforms()->first()->pivot->verified_view_count;

    SyncAllLiveEntriesJob::dispatchSync();   // 250k: milestones 1 and 2
    SyncAllLiveEntriesJob::dispatchSync();   // API down
    SyncAllLiveEntriesJob::dispatchSync();   // 200k: a lower reading

    expect($storedViews())->toBe(250_000)
        ->and(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(2);

    SyncAllLiveEntriesJob::dispatchSync();   // 320k: milestone 3

    $logs = ViewSyncLog::orderBy('synced_at')->orderBy('id')->get();
    expect($logs->pluck('success')->all())->toBe([true, false, true, true])
        ->and($logs->pluck('view_count')->all())->toBe([250_000, 0, 200_000, 320_000])
        ->and($logs[1]->error_message)->toBe('View sync failed for [tiktok]. Service unavailable')
        ->and($storedViews())->toBe(320_000)
        ->and(EntryRippleEarning::where('type', 'milestone')->orderBy('milestone_number')->pluck('milestone_number')->all())->toBe([1, 2, 3])
        ->and(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(3)
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('650.00');
});

it('counts milestones on the entry’s total verified views across its platforms', function () {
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
    $milestones = fn () => EntryRippleEarning::where('type', 'milestone')->orderBy('milestone_number');

    // 120,000 views in total: milestone 1.
    SyncAllLiveEntriesJob::dispatchSync();
    expect($milestones()->pluck('milestone_number')->all())->toBe([1]);

    // 300,000 views in total: milestones 2 and 3.
    SyncAllLiveEntriesJob::dispatchSync();
    expect($milestones()->pluck('milestone_number')->all())->toBe([1, 2, 3])
        ->and($milestones()->pluck('views_at_milestone')->all())->toBe([100_000, 200_000, 300_000])
        ->and(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(3);
});

it('pays only the milestones still due on an entry synced before views were totalled', function () {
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

    // Before the fix each platform counted its own milestones, so 150k views
    // on each paid milestone 1 twice.
    $rippleDetailsId = $campaign->rippleDetails()->first()->id;
    foreach ([$tiktok, $youtube] as $platformId) {
        $entry->platforms()->updateExistingPivot($platformId, ['verified_view_count' => 150_000]);
        EntryRippleEarning::create([
            'entry_id' => $entry->id,
            'campaign_ripple_details_id' => $rippleDetailsId,
            'milestone_number' => 1,
            'views_at_milestone' => 100_000,
            'amount' => '200.00',
            'type' => 'milestone',
            'triggered_at' => now(),
        ]);
    }
    Flow::fakeTikTokViews(150_000);
    Flow::fakeYouTubeViews(150_000);

    // 300,000 views in total with two milestones paid: only one more is due.
    SyncAllLiveEntriesJob::dispatchSync();

    expect(EntryRippleEarning::where('type', 'milestone')->orderBy('milestone_number')->pluck('milestone_number')->all())->toBe([1, 1, 3])
        ->and(Payout::where('payout_type', 'ripple_milestone')->count())->toBe(1);
});

it('keeps upfront fees inside the campaign budget', function () {
    $brand = Flow::brand();
    $tooBig = "The upfront fee per creator can't be more than the total campaign budget.";

    // A fee larger than the whole budget is refused on the form…
    $this->actingAs($brand)
        ->post(route('campaigns.brand.store'), Flow::payload('ripple', ['initial_fee' => '500', 'total_budget' => '100']))
        ->assertSessionHasErrors(['initial_fee' => $tooBig]);
    $draft = Flow::createCampaign($brand, Flow::payload('ripple'));
    $this->actingAs($brand)
        ->put(route('campaigns.brand.update', $draft), ['initial_fee' => '2000', 'total_budget' => '1000'])
        ->assertSessionHasErrors(['initial_fee' => $tooBig]);

    // …and a draft saved before that check cannot be published.
    $draft->rippleDetails()->update(['initial_fee' => '2000']);
    Flow::expectAbort(422, $tooBig, fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.publish', $draft)));

    // Approvals stop when what is left cannot cover another fee.
    $campaign = Flow::launch($brand, 'ripple', ['initial_fee' => '60', 'total_budget' => '100', 'max_payout_per_creator' => null]);
    Flow::approveRipple($brand, Flow::submitEntry(Flow::creator('Ava'), $campaign));
    $ben = Flow::submitEntry(Flow::creator('Ben'), $campaign);

    Flow::expectAbort(422, 'There is not enough budget left in this campaign to pay another upfront fee.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-ripple', [$campaign, $ben])));

    expect($ben->fresh()->status)->toBe('pending_review')
        ->and(Payout::sole()->gross_amount)->toBe('60.00')
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('60.00')
        ->and($campaign->escrowTransaction()->first()->total_released)->toBe('60.00');
});

it('approves an entry with a $0 upfront fee without creating a payout', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['initial_fee' => '0']);
    $entry = Flow::submitEntry(Flow::creator(), $campaign);

    Flow::approveRipple($brand, $entry);

    expect($entry->fresh()->status)->toBe('approved')
        ->and(Payout::count())->toBe(0)
        ->and(EntryRippleEarning::count())->toBe(0)
        ->and(FakeStripe::current()->callsTo('/v1/transfers'))->toBeEmpty()
        ->and($campaign->rippleDetails()->first()->budget_spent)->toBe('0.00');
});

it('keeps a payout still owed to a creator in escrow when the campaign is cancelled', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator('No Bank Yet', payoutReady: false);
    Flow::approveRipple($brand, Flow::submitEntry($creator, $campaign)); // $50 fee held: no payout account

    Flow::cancel($brand, $campaign);

    $escrow = $campaign->escrowTransaction()->first();
    expect($escrow->total_refunded)->toBe('950.00');

    $creator = Flow::connectPayoutAccount($creator);
    app(PayoutService::class)->releaseHeldPayouts($creator);

    $escrow->refresh();
    expect(Payout::sole()->status)->toBe('paid')
        ->and($escrow->status)->toBe('refunded')
        ->and($escrow->total_released)->toBe('50.00')
        ->and(bcadd($escrow->total_released, $escrow->total_refunded, 2))->toBe($escrow->total_held);
});

it('stops approving entries and paying milestones once the campaign is cancelled', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);
    $pending = Flow::submitEntry(Flow::creator('Pending Pat'), $campaign);

    Flow::cancel($brand, $campaign);

    Flow::expectAbort(403, 'This campaign is no longer running.', fn () => $this->actingAs($brand)
        ->post(route('entries.brand.approve-ripple', [$campaign, $pending])));

    // Views are still recorded, but no milestone is paid.
    Flow::fakeTikTokViews(250_000);
    SyncAllLiveEntriesJob::dispatchSync();

    $escrow = $campaign->escrowTransaction()->first();
    expect((int) $entry->platforms()->first()->pivot->verified_view_count)->toBe(250_000)
        ->and(Payout::pluck('payout_type')->all())->toBe(['ripple_initial_fee'])
        ->and($pending->fresh()->status)->toBe('pending_review')
        ->and($escrow->total_refunded)->toBe('950.00')
        ->and($escrow->total_released)->toBe('50.00');
});

it('refuses an approval or a milestone that loaded the campaign before it was cancelled', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $live = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $live);
    Flow::markLive($creator, $live);
    $pending = Flow::submitEntry(Flow::creator('Pending Pat'), $campaign);

    // An approval request and a view sync loaded their entry, with the live
    // campaign, just before the brand cancelled.
    $staleLive = Entry::with('campaign')->find($live->id);
    $stalePending = Entry::with('campaign')->find($pending->id);
    Flow::cancel($brand, $campaign);

    Flow::expectAbort(403, 'This campaign is no longer running.', fn () => app(EntryService::class)->approveRipple($stalePending));

    Flow::fakeTikTokViews(250_000);
    app(ViewSyncService::class)->syncEntry($staleLive);

    $escrow = $campaign->escrowTransaction()->first();
    expect((int) $live->platforms()->first()->pivot->verified_view_count)->toBe(250_000)
        ->and(Payout::pluck('payout_type')->all())->toBe(['ripple_initial_fee'])
        ->and($pending->fresh()->status)->toBe('pending_review')
        ->and($escrow->total_refunded)->toBe('950.00')
        ->and($escrow->total_released)->toBe('50.00');
});
