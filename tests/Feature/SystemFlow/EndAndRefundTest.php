<?php

declare(strict_types=1);

use App\Models\Payout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

/*
| System flow — "End & refund" on a campaign that already stopped. The brand
| gets unused money back, but never money creators are still waiting for.
*/

uses(RefreshDatabase::class);

beforeEach(fn () => Flow::boot($this));
afterEach(fn () => FakeStripe::uninstall());

const CONTEST_UNDECIDED = 'This contest has ended and creators are waiting for a result. Pick a winner, or reject the remaining entries to get your prize money back.';

it('refuses to refund an ended contest while entries wait for a result', function (string $status, int $deadlineInDays) {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    $entry = Flow::submitEntry(Flow::creator(), $campaign);
    $campaign->update(['status' => $status, 'deadline' => now()->addDays($deadlineInDays)]);

    $this->actingAs($brand)->get(route('campaigns.brand.show', $campaign))
        ->assertInertia(fn ($page) => $page->where('cancelBlockedReason', CONTEST_UNDECIDED));
    Flow::expectAbort(403, CONTEST_UNDECIDED, fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));
    expect($campaign->fresh()->status)->toBe($status)
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('0.00');

    // Once every creator has an answer, the prize can go back.
    $this->actingAs($brand)
        ->post(route('entries.brand.reject', [$campaign, $entry]), ['rejection_reason' => 'Off brief.'])
        ->assertSessionHas('success');
    Flow::cancel($brand, $campaign);

    $escrow = $campaign->escrowTransaction()->first();
    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and($escrow->total_refunded)->toBe($escrow->total_held);
})->with([
    'closed early' => ['closed', 5],
    'closed after the deadline' => ['closed', -1],
    'past the deadline, not closed yet' => ['active', -1],
]);

it('still lets a brand cancel a running contest that has entries', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'contest');
    Flow::submitEntry(Flow::creator(), $campaign);

    Flow::cancel($brand, $campaign);

    expect($campaign->fresh()->status)->toBe('cancelled');
});

it('ends a closed pitch campaign and keeps the accepted bid in escrow', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'pitch');
    Flow::acceptBid($brand, Flow::placeBid($brand, Flow::creator(), $campaign, '300'));
    Flow::close($brand, $campaign);

    $this->actingAs($brand)->get(route('campaigns.brand.show', $campaign))
        ->assertInertia(fn ($page) => $page->where('cancelBlockedReason', null));
    Flow::cancel($brand, $campaign);

    $escrow = $campaign->escrowTransaction()->first();
    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and(bcsub($escrow->total_held, $escrow->total_refunded, 2))->toBe('300.00');
});

it('refuses to end a ripple campaign during its earning period', function () {
    config(['features.ripple_closing_refund' => true]);
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    Flow::close($brand, $campaign);
    $reason = 'Creators keep earning until '.now()->addDays(14)->toFormattedDayDateString().'. This campaign then ends by itself and your unused budget is refunded.';

    $this->actingAs($brand)->get(route('campaigns.brand.show', $campaign))
        ->assertInertia(fn ($page) => $page->where('cancelBlockedReason', $reason));
    Flow::expectAbort(403, $reason, fn () => $this->actingAs($brand)
        ->post(route('campaigns.brand.cancel', $campaign)));

    expect($campaign->fresh()->status)->toBe('closed')
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('0.00');
});

it('lets a brand end a ripple campaign that was closed before earning periods existed', function () {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple');
    Flow::close($brand, $campaign);
    config(['features.ripple_closing_refund' => true]);

    Flow::cancel($brand, $campaign);

    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe('1000.00');
});

it('pays views reached since the last sync before refunding a ripple campaign', function (int|string $reading, int $milestones, string $refunded) {
    $brand = Flow::brand();
    $campaign = Flow::launch($brand, 'ripple', ['max_payout_per_creator' => null]);
    $creator = Flow::creator();
    Flow::connectSocial($creator, 'tiktok');
    $entry = Flow::submitEntry($creator, $campaign);
    Flow::approveRipple($brand, $entry);
    Flow::markLive($creator, $entry);
    Flow::fakeTikTokViews($reading);

    Flow::cancel($brand, $campaign);

    expect($campaign->fresh()->status)->toBe('cancelled')
        ->and(Payout::where('payout_type', 'ripple_milestone')->count())->toBe($milestones)
        ->and($campaign->escrowTransaction()->first()->total_refunded)->toBe($refunded);
})->with([
    'two milestones reached' => [250_000, 2, '550.00'],
    'platform not answering' => ['error', 0, '950.00'],
]);
