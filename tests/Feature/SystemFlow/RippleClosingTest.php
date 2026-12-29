<?php

declare(strict_types=1);

use App\Jobs\ProcessRippleClosingsJob;
use App\Models\Campaign;
use App\Models\CampaignProductPolicy;
use App\Models\Payout;
use App\Models\PlatformSetting;
use App\Models\ProductFulfillment;
use App\Models\User;
use App\Notifications\CampaignClosed;
use App\Notifications\EntryNotSelected;
use App\Notifications\RippleClosingUpdate;
use App\Services\CampaignService;
use App\Services\PayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

/*
| System flow — closing a Ripple campaign: live posts keep earning for 14 days,
| then the campaign ends and the unused budget goes back to the brand.
|
| Campaign terms (SystemFlow::payload): $50 upfront fee, $200 per 100,000
| views, $1,000 budget, a deadline 14 days out.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    Flow::boot($this);
    config(['features.ripple_closing_refund' => true]);
});
afterEach(fn () => FakeStripe::uninstall());

/** A closed campaign with one live, approved entry ($50 spent). */
function closedRipple(User $brand, array $overrides = []): array
{
    $campaign = Flow::launch($brand, 'ripple', ['max_payout_per_creator' => null, ...$overrides]);
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);
    Flow::close($brand, $campaign);

    return [$campaign->fresh(), $creator, $entry];
}

function sweep(): void
{
    ProcessRippleClosingsJob::dispatchSync();
}

/** What the brand's campaign page says about a campaign that is closing. */
function expectClosingStage(User $brand, Campaign $campaign, ?string $stage, ?string $reason): void
{
    test()->actingAs($brand)->get(route('campaigns.brand.show', $campaign))
        ->assertInertia(fn ($page) => $page
            ->where('rippleClosingStage', $stage)
            ->where('cancelBlockedReason', $reason));
}

it('keeps paying during the earning period, then ends the campaign and refunds the rest', function () {
    $brand = Flow::brand();
    [$campaign, $creator] = closedRipple($brand);

    expect($campaign->status)->toBe('closed')
        ->and($campaign->rippleDetails->earning_ends_at->isSameDay(now()->addDays(14)))->toBeTrue();
    Notification::assertSentTo($creator->user, CampaignClosed::class, fn (CampaignClosed $n) => str_contains($n->toArray($creator->user)['message'], 'keep earning until'));

    // Nothing is refunded while creators can still earn.
    $this->travel(13)->days();
    sweep();
    expect($campaign->fresh()->status)->toBe('closed')
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('0.00');

    // The last view check still pays the milestone it finds.
    $this->travel(2)->days();
    Flow::fakeTikTokViews(120_000);
    sweep();

    $escrow = $campaign->escrowTransaction()->first();
    expect($campaign->fresh()->status)->toBe('completed')
        ->and(Payout::where('payout_type', 'ripple_milestone')->sole()->status)->toBe('paid')
        ->and($escrow->total_released)->toBe('250.00')
        ->and($escrow->total_refunded)->toBe('750.00')
        ->and($escrow->status)->toBe('fully_released');
    Notification::assertSentTo($brand, RippleClosingUpdate::class, fn (RippleClosingUpdate $n) => $n->stage === RippleClosingUpdate::STAGE_ENDED && $n->refund === '750.00');

    // Running again refunds nothing more.
    sweep();
    expect($campaign->escrowTransaction()->first()->total_refunded)->toBe('750.00');
    Notification::assertSentToTimes($brand, RippleClosingUpdate::class, 1);
});

it('keeps money still owed to a creator in escrow', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator('No Bank Yet', payoutReady: false);
    Flow::approveRipple($brand, Flow::submitEntry($creator, $campaign));
    Flow::close($brand, $campaign);

    $this->travel(15)->days();
    sweep();
    expect($campaign->escrowTransaction()->first()->total_refunded)->toBe('950.00');

    app(PayoutService::class)->releaseHeldPayouts(Flow::connectPayoutAccount($creator));
    $escrow = $campaign->escrowTransaction()->first();
    expect($escrow->total_released)->toBe('50.00')
        ->and($escrow->status)->toBe('fully_released');
});

it('sends the same refund again until Stripe accepts it, and only records it once', function () {
    $brand = Flow::brand();
    $stripe = Flow::useRealEscrow($brand, 'pi_ripple_close');
    $campaign = Flow::launch($brand, 'ripple');
    Flow::close($brand, $campaign);
    $stripe->replyOnce('/v1/refunds', ['error' => ['type' => 'api_error', 'message' => 'Try later']], 500);

    $this->travel(15)->days();
    sweep();
    expect($campaign->fresh()->status)->toBe('completed')
        ->and($campaign->rippleDetails()->first()->closing_refunded_at)->toBeNull()
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('0.00');
    Notification::assertNotSentTo($brand, RippleClosingUpdate::class);

    sweep();
    sweep();

    $calls = $stripe->callsTo('/v1/refunds', 'POST');
    $keys = array_unique(array_map(FakeStripe::idempotencyKey(...), $calls));
    expect($calls)->toHaveCount(2)
        ->and($keys)->toHaveCount(1)
        ->and($keys[0])->toStartWith('ripple_closing_refund_')
        ->and(array_column(array_column($calls, 'params'), 'amount'))->toBe([100_000, 100_000])
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('1000.00');
    Notification::assertSentToTimes($brand, RippleClosingUpdate::class, 1);
});

it('waits for a failing final view check, but not forever', function () {
    $brand = Flow::brand();
    [$campaign] = closedRipple($brand);

    $this->travel(14)->days();
    $this->travel(1)->hours();
    Flow::fakeTikTokViews('error', 'error');
    sweep();
    expect($campaign->fresh()->status)->toBe('closed');

    // The page no longer promises earnings until a date that has passed.
    $reason = 'The earning period has ended. We are checking the final views, then this campaign ends by itself and your unused budget is refunded.';
    expectClosingStage($brand, $campaign, 'finishing', $reason);
    Flow::expectAbort(403, $reason, fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));

    $this->travel(2)->days();
    sweep();
    expect($campaign->fresh()->status)->toBe('completed')
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('950.00');
    expectClosingStage($brand, $campaign, null, null);
});

it('reminds the brand once about unreviewed entries, then marks them not selected', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $creator = Flow::creator('Pending Pat');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::close($brand, $campaign);

    $this->travel(10)->days();
    sweep();
    Notification::assertNotSentTo($brand, RippleClosingUpdate::class);

    $this->travel(2)->days();
    sweep();
    sweep();
    Notification::assertSentToTimes($brand, RippleClosingUpdate::class, 1);
    Notification::assertSentTo($brand, RippleClosingUpdate::class, fn (RippleClosingUpdate $n) => $n->stage === RippleClosingUpdate::STAGE_REVIEW && $n->pendingEntries === 1);

    $this->travel(3)->days();
    sweep();
    expect($entry->fresh()->status)->toBe('not_selected')
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('1000.00');
    Notification::assertSentTo($creator->user, EntryNotSelected::class, fn (EntryNotSelected $n) => ! str_contains($n->toArray($creator->user)['message'], 'winner'));
});

it('closes at the deadline only campaigns published with the feature on', function () {
    $brand = Flow::brand();
    config(['features.ripple_closing_refund' => false]);
    $old = Flow::launch($brand, 'ripple');
    config(['features.ripple_closing_refund' => true]);
    $new = Flow::launch($brand, 'ripple');

    sweep();
    expect($new->fresh()->status)->toBe('active');

    $this->travel(15)->days();
    sweep();
    expect($old->fresh()->status)->toBe('active')
        ->and($new->fresh()->status)->toBe('closed')
        ->and($new->rippleDetails()->first()->earning_ends_at->isSameDay(now()->addDays(14)))->toBeTrue();
    Notification::assertSentTo($brand, RippleClosingUpdate::class, fn (RippleClosingUpdate $n) => $n->stage === RippleClosingUpdate::STAGE_CLOSED);

    // Reopening needs a new deadline, or it would close again at once.
    Flow::expectAbort(422, 'The deadline for this campaign has passed. Set a new deadline before republishing it.', fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.republish', $new)));
});

it('leaves campaigns closed without the feature alone', function () {
    config(['features.ripple_closing_refund' => false]);
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    Flow::close($brand, $campaign);
    config(['features.ripple_closing_refund' => true]);

    $this->travel(60)->days();
    sweep();

    expect($campaign->fresh()->status)->toBe('closed')
        ->and($campaign->rippleDetails()->first()->earning_ends_at)->toBeNull()
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('0.00');
});

it('still pays a promised refund after the feature is switched off', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    Flow::close($brand, $campaign);
    config(['features.ripple_closing_refund' => false]);

    $this->travel(15)->days();
    sweep();

    expect($campaign->escrowTransaction()->first()->total_refunded)->toBe('1000.00');
});

it('stops the countdown when the brand reopens, and never reopens an ended campaign', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['deadline' => now()->addDays(60)->toDateString()]);
    Flow::close($brand, $campaign);

    $this->travel(5)->days();
    $this->actingAs($brand)->post(route('campaigns.brand.republish', $campaign))->assertRedirect();
    $this->travel(20)->days();
    sweep();
    expect($campaign->fresh()->status)->toBe('active')
        ->and($campaign->rippleDetails()->first()->earning_ends_at)->toBeNull();

    // A reopen that loaded the campaign just before it ended.
    Flow::close($brand, $campaign);
    $stale = Campaign::find($campaign->id);
    $this->travel(15)->days();
    sweep();
    Flow::expectAbort(403, 'This campaign has ended and can no longer be republished.', fn () => app(CampaignService::class)->republish($stale));
    expect($campaign->fresh()->status)->toBe('completed');
});

it('waits for a hired creator who is still making content with the product', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    $job = ProductFulfillment::create([
        'campaign_id' => $campaign->id,
        'creator_profile_id' => Flow::creator()->id,
        'method' => CampaignProductPolicy::METHOD_BRAND_SHIPS,
        'status' => ProductFulfillment::STATUS_APPROVED,
        'shipment_status' => ProductFulfillment::SHIPMENT_RECEIVED,
        'terms' => ['product_name' => 'Glow Serum'],
        'terms_accepted_at' => now(),
    ]);
    Flow::close($brand, $campaign);
    expectClosingStage($brand, $campaign, 'earning', 'Creators keep earning until '.now()->addDays(14)->toFormattedDayDateString().'. This campaign then ends by itself and your unused budget is refunded.');

    $this->travel(20)->days();
    sweep();
    expect($campaign->fresh()->status)->toBe('closed');
    expectClosingStage($brand, $campaign, 'products', 'The earning period has ended, but a creator is still making content with your product. Once that job is settled, this campaign ends by itself and your unused budget is refunded.');

    $job->forceFill(['status' => ProductFulfillment::STATUS_CANCELLED])->save();
    sweep();
    expect($campaign->fresh()->status)->toBe('completed');
});

it('uses the earning period set by admins and tells the brand the date', function () {
    PlatformSetting::current()->update(['ripple_earning_days' => 30]);
    $brand = Flow::brand();
    [$campaign, $creator, $entry] = closedRipple($brand);

    expect($campaign->rippleDetails->earning_ends_at->isSameDay(now()->addDays(30)))->toBeTrue();

    $this->actingAs($brand)->get(route('campaigns.brand.show', $campaign))
        ->assertInertia(fn ($page) => $page
            ->where('rippleEarningDays', 30)
            ->has('campaign.ripple_details.earning_ends_at')
            ->has('campaign.ripple_details.closing_refunded_at'));

    // Creators see their end date, not the brand's refund.
    $this->actingAs($creator->user)->get(route('entries.creator.show', $entry))
        ->assertInertia(fn ($page) => $page
            ->has('entry.campaign.ripple_details.earning_ends_at')
            ->missing('entry.campaign.ripple_details.closing_refund_amount'));
});
