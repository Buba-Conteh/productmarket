<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\CampaignContestDetail;
use App\Services\EscrowService;
use App\Services\PayoutService;
use App\Services\Social\ViewSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

final class ResolveContestDeadlineJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $campaignId) {}

    public function handle(ViewSyncService $sync, PayoutService $payouts, EscrowService $escrow): void
    {
        $campaign = Campaign::query()
            ->with(['contestDetails', 'entries.platforms', 'entries.creator'])
            ->find($this->campaignId);

        if (! $campaign || $campaign->type !== 'contest') {
            return;
        }

        // A completed contest is settled and a cancelled one refunded.
        if (! in_array($campaign->status, ['active', 'closed'], true)) {
            return;
        }

        $syncEnabled = (bool) config('social_oauth.sync.enabled', true);

        foreach ($campaign->entries as $entry) {
            if ($syncEnabled && $entry->status === 'live') {
                $sync->syncEntry($entry);
            }
        }

        $ranked = $campaign->entries()
            ->where('status', 'live')
            ->with('platforms')
            ->get()
            ->sortByDesc(fn ($entry) => $entry->platforms->sum('pivot.verified_view_count'))
            ->values();

        if ($ranked->isEmpty()) {
            // Only a contest that is still active is closed: the syncs above
            // take time, and a cancel or a winner pick may have committed.
            Campaign::whereKey($campaign->id)->where('status', 'active')->update(['status' => 'closed']);

            return;
        }

        $createdPayouts = DB::transaction(function () use ($campaign, $ranked, $payouts): ?array {
            // Locking the contest terms serialises this with the brand's own
            // winner pick, the prize split and a cancel. The status and the
            // pick are read again under the lock, because the campaign was
            // loaded before the syncs.
            $details = CampaignContestDetail::where('campaign_id', $campaign->id)
                ->lockForUpdate()
                ->first();

            $status = Campaign::whereKey($campaign->id)->value('status');

            if (! in_array($status, ['active', 'closed'], true) || ($details !== null && ! $details->isUndecided())) {
                return null;
            }

            $winner = $ranked->first();
            $runnerUp = $ranked->get(1);
            $collected = [];

            if ($details !== null) {
                $details->update([
                    'winner_entry_id' => $winner->id,
                    'winner_selected_at' => now(),
                ]);
            }

            $winner->update(['status' => 'won']);

            $campaign->entries()
                ->where('id', '!=', $winner->id)
                ->where('status', 'live')
                ->update(['status' => 'not_selected']);

            $prizeGross = (float) ($details?->prize_amount ?? 0);
            if ($prizeGross > 0) {
                $collected[] = $payouts->createPayout(
                    $winner,
                    'contest_prize',
                    number_format($prizeGross, 2, '.', ''),
                );
            }

            if ($runnerUp && $details && (float) $details->runner_up_prize > 0) {
                $collected[] = $payouts->createPayout(
                    $runnerUp,
                    'contest_runner_up',
                    number_format((float) $details->runner_up_prize, 2, '.', ''),
                );
            }

            $campaign->update(['status' => 'completed']);

            return $collected;
        });

        // Already decided, or no longer running: nothing was paid here.
        if ($createdPayouts === null) {
            return;
        }

        foreach ($createdPayouts as $payout) {
            ProcessPayoutJob::dispatch($payout->id);
        }

        // e.g. a runner-up prize with no second entry goes back to the brand.
        $escrow->refundUnawardedPrize($campaign);
    }
}
