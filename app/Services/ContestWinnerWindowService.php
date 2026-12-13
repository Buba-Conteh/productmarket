<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\ProcessPayoutJob;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CampaignContestDetail;
use App\Models\Entry;
use App\Models\Payout;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\ContestPrizeShared;
use App\Notifications\WinnerSelectionReminder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * After a contest ends the brand has a fixed window to pick a winner:
 *
 *  - reminders at the start, middle and last day of the window;
 *  - at `winner_selection_days` growth actions on the brand account lock;
 *  - at `winner_fallback_days` the prize is split between every entry the
 *    brand hasn't rejected, and the lock lifts.
 *
 * Both lengths are platform settings. The window starts the first time the
 * platform sees the ended contest (not the deadline itself), so contests that
 * ended before enforcement was switched on still get the full window.
 */
final readonly class ContestWinnerWindowService
{
    public function __construct(
        private PayoutService $payoutService,
        private EscrowService $escrow,
    ) {}

    /**
     * Advance one ended, undecided contest through the window.
     */
    public function process(Campaign $campaign): void
    {
        $details = $campaign->contestDetails;

        if ($details === null || ! $details->isUndecided() || ! $this->hasEligibleEntries($campaign)) {
            return;
        }

        if ($details->winner_window_started_at === null) {
            $details->update(['winner_window_started_at' => now()]);
        }

        // Stop new entries once the contest is over. Only a contest that is
        // still active is closed, so a cancel that committed after this
        // campaign was loaded isn't overwritten.
        if ($campaign->status === 'active') {
            Campaign::whereKey($campaign->id)->where('status', 'active')->update(['status' => 'closed']);
        }

        $settings = PlatformSetting::current();
        $selectionDays = $settings->days('winner_selection_days');
        $fallbackDays = $settings->days('winner_fallback_days');
        $elapsed = (int) floor($details->winner_window_started_at->diffInDays(now()));

        if ($elapsed >= $fallbackDays) {
            $this->splitPrize($campaign);

            return;
        }

        if ($elapsed >= $selectionDays) {
            $this->lock($campaign, $details);

            return;
        }

        $this->sendDueReminder($campaign, $details, $elapsed, $selectionDays);
    }

    /**
     * Split the prize pool (prize + runner-up) equally between every entry
     * still awaiting review. Any cent left over goes to the earliest entry.
     */
    public function splitPrize(Campaign $campaign): void
    {
        /** @var array{payouts: Payout[], shares: array<string, string>}|null $result */
        $result = DB::transaction(function () use ($campaign): ?array {
            $details = CampaignContestDetail::where('campaign_id', $campaign->id)
                ->lockForUpdate()
                ->first();

            if ($details === null || ! $details->isUndecided()) {
                return null;
            }

            // A cancelled contest's prize has gone back to the brand. Read
            // under the lock: the campaign passed in may be from before a
            // cancel committed.
            if (! in_array(Campaign::whereKey($campaign->id)->value('status'), ['active', 'closed'], true)) {
                return null;
            }

            $entries = $campaign->entries()
                ->where('status', 'pending_review')
                ->orderBy('submitted_at')
                ->orderBy('id')
                ->get();

            if ($entries->isEmpty()) {
                return null;
            }

            $pool = bcadd((string) $details->prize_amount, (string) ($details->runner_up_prize ?? '0'), 2);
            $count = (string) $entries->count();
            $share = bcdiv($pool, $count, 2);
            $remainder = bcsub($pool, bcmul($share, $count, 2), 2);

            $payouts = [];
            $shares = [];

            foreach ($entries as $index => $entry) {
                $gross = $index === 0 ? bcadd($share, $remainder, 2) : $share;
                $shares[$entry->id] = $gross;

                if (bccomp($gross, '0', 2) > 0) {
                    $payouts[] = $this->payoutService->createPayout($entry, 'contest_prize', $gross);
                }

                $entry->update(['status' => 'won']);
            }

            $details->update(['prize_split_at' => now()]);
            $campaign->update(['status' => 'completed']);

            return ['payouts' => $payouts, 'shares' => $shares];
        });

        if ($result === null) {
            return;
        }

        foreach ($result['payouts'] as $payout) {
            ProcessPayoutJob::dispatch($payout->id);
        }

        // Whatever the split did not award goes back to the brand.
        $this->escrow->refundUnawardedPrize($campaign);

        Entry::whereIn('id', array_keys($result['shares']))
            ->with('creator.user', 'campaign')
            ->get()
            ->each(function (Entry $entry) use ($result): void {
                $entry->creator?->user?->notify(new ContestPrizeShared($entry, $result['shares'][$entry->id]));
            });

        $campaign->loadMissing('brand.user');
        $campaign->brand?->user?->notify(
            new WinnerSelectionReminder($campaign, WinnerSelectionReminder::STAGE_SPLIT)
        );
    }

    /**
     * The contest blocking this brand's growth actions, if any.
     */
    public function lockingContest(BrandProfile $brand): ?Campaign
    {
        return $this->undecidedContests($brand)
            ->whereHas('contestDetails', fn ($q) => $q->whereNotNull('account_locked_at'))
            ->first();
    }

    /**
     * What the brand banner shows: the most urgent ended contest still
     * waiting for a winner, with its lock and split dates.
     *
     * @return array{campaign_id: string, title: string, locked: bool, locks_at: string, splits_at: string}|null
     */
    public function bannerFor(BrandProfile $brand): ?array
    {
        $campaign = $this->undecidedContests($brand)
            ->with('contestDetails')
            ->get()
            ->sortBy(fn (Campaign $c) => $c->contestDetails->winner_window_started_at)
            ->first();

        if ($campaign === null) {
            return null;
        }

        $settings = PlatformSetting::current();
        $start = $campaign->contestDetails->winner_window_started_at;

        return [
            'campaign_id' => $campaign->id,
            'title' => $campaign->title,
            'locked' => $campaign->contestDetails->account_locked_at !== null,
            'locks_at' => $start->copy()->addDays($settings->days('winner_selection_days'))->toIso8601String(),
            'splits_at' => $start->copy()->addDays($settings->days('winner_fallback_days'))->toIso8601String(),
        ];
    }

    /**
     * @return Builder<Campaign>
     */
    private function undecidedContests(BrandProfile $brand): Builder
    {
        return Campaign::query()
            ->where('brand_profile_id', $brand->id)
            ->where('type', 'contest')
            ->whereIn('status', ['active', 'closed'])
            ->whereHas('contestDetails', fn ($q) => $q
                ->whereNotNull('winner_window_started_at')
                ->whereNull('winner_entry_id')
                ->whereNull('prize_split_at'));
    }

    private function hasEligibleEntries(Campaign $campaign): bool
    {
        return $campaign->entries()->where('status', 'pending_review')->exists();
    }

    private function lock(Campaign $campaign, CampaignContestDetail $details): void
    {
        if ($details->account_locked_at !== null) {
            return;
        }

        $details->update(['account_locked_at' => now()]);

        $splitsAt = $details->winner_window_started_at->copy()
            ->addDays(PlatformSetting::current()->days('winner_fallback_days'));

        $campaign->loadMissing('brand.user');
        $campaign->brand?->user?->notify(
            new WinnerSelectionReminder($campaign, WinnerSelectionReminder::STAGE_LOCKED, $splitsAt)
        );

        User::role('admin')->each(
            fn (User $admin) => $admin->notify(
                new WinnerSelectionReminder($campaign, WinnerSelectionReminder::STAGE_ADMIN_LOCKED, $splitsAt)
            )
        );
    }

    /**
     * Reminders on the first day, the middle and the last day of the window
     * (days 0, 3 and 6 with the default 7-day window). Missed runs catch up
     * with a single reminder rather than a burst.
     */
    private function sendDueReminder(Campaign $campaign, CampaignContestDetail $details, int $elapsed, int $selectionDays): void
    {
        $schedule = array_values(array_unique([0, intdiv($selectionDays, 2), max(0, $selectionDays - 1)]));
        $due = count(array_filter($schedule, fn (int $day): bool => $elapsed >= $day));

        if ($details->winner_reminders_sent >= $due) {
            return;
        }

        $details->update(['winner_reminders_sent' => $due]);

        $locksAt = $details->winner_window_started_at->copy()->addDays($selectionDays);

        $campaign->loadMissing('brand.user');
        $campaign->brand?->user?->notify(
            new WinnerSelectionReminder($campaign, WinnerSelectionReminder::STAGE_REMINDER, $locksAt)
        );
    }
}
