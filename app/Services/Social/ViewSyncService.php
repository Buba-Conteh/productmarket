<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Jobs\ProcessPayoutJob;
use App\Models\Campaign;
use App\Models\CampaignRippleDetail;
use App\Models\Entry;
use App\Models\EntryRippleEarning;
use App\Models\Platform;
use App\Models\SocialAccount;
use App\Models\ViewSyncLog;
use App\Services\PayoutService;
use App\Services\Social\Exceptions\PlatformConnectionException;
use App\Services\Social\Providers\TikTokProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class ViewSyncService
{
    public function __construct(
        private readonly PlatformProviderFactory $factory,
        private readonly SocialAccountService $accounts,
        private readonly PayoutService $payouts,
    ) {}

    /**
     * Sync all platforms attached to a single entry. Returns the total new views recorded.
     */
    public function syncEntry(Entry $entry): int
    {
        if (! in_array($entry->status, ['live', 'approved'], true)) {
            return 0;
        }

        // Pre-load platforms with pivot data (1 query)
        $platforms = $entry->platforms()->get();

        // Pre-index social accounts by platform_id (1 query)
        $userId = $entry->creator?->user_id;
        $accounts = $userId
            ? SocialAccount::where('user_id', $userId)
                ->whereIn('platform_id', $platforms->pluck('id'))
                ->get()
                ->keyBy('platform_id')
            : collect();

        $totalDelta = 0;

        foreach ($platforms as $platform) {
            $totalDelta += $this->syncEntryPlatform($entry, $platform, $accounts->get($platform->id));
        }

        // Once every platform is synced, so milestones count the entry's total.
        if ($entry->type === 'ripple') {
            $this->payDueMilestones($entry);
        }

        return $totalDelta;
    }

    /**
     * Sync a single (entry, platform) pair. Writes view_sync_logs row + updates pivot view count.
     * A view count never goes down: a lower reading is logged but not stored.
     * Ripple milestones are paid by syncEntry() once all platforms are synced.
     */
    public function syncEntryPlatform(Entry $entry, Platform $platform, ?SocialAccount $account = null): int
    {
        $pivot = $platform->pivot ?? $entry->platforms()
            ->where('platforms.id', $platform->id)
            ->first()?->pivot;

        if (! $pivot || empty($pivot->posted_url)) {
            return 0;
        }

        if ($account === null) {
            $userId = $entry->creator?->user_id;
            $account = $userId
                ? SocialAccount::where('user_id', $userId)
                    ->where('platform_id', $platform->id)
                    ->first()
                : null;
        }

        if (! $account) {
            $this->logSync($entry->id, $platform->id, 0, false, 'No connected social account for this platform.');

            return 0;
        }

        try {
            $this->accounts->refreshIfNeeded($account);

            $provider = $this->factory->make($platform->slug);
            $newCount = $provider->fetchViewCount($account, $pivot->posted_url);
        } catch (PlatformConnectionException|Throwable $e) {
            Log::warning('view_sync_failed', [
                'entry_id' => $entry->id,
                'platform_id' => $platform->id,
                'message' => $e->getMessage(),
            ]);

            $this->logSync($entry->id, $platform->id, 0, false, $e->getMessage());

            return 0;
        }

        $previousCount = (int) ($pivot->verified_view_count ?? 0);
        $delta = max(0, $newCount - $previousCount);

        $commentCount = $provider instanceof TikTokProvider ? $provider->getLastCommentCount() : null;

        DB::transaction(function () use ($entry, $platform, $newCount, $previousCount, $account, $commentCount): void {
            $pivotData = [
                // Verified views never go down; a lower reading (a platform
                // recount, a glitch) must not let milestones be paid twice.
                'verified_view_count' => max($previousCount, $newCount),
                'last_synced_at' => now(),
            ];

            if ($commentCount !== null) {
                $pivotData['comment_count'] = $commentCount;
            }

            $entry->platforms()->updateExistingPivot($platform->id, $pivotData);

            $account?->update(['last_synced_at' => now()]);

            // The log keeps what the platform actually reported.
            $this->logSync($entry->id, $platform->id, $newCount, true, null);
        });

        return $delta;
    }

    /**
     * Pay every Ripple milestone the entry has reached and not been paid for,
     * dispatching the payouts once they are committed.
     */
    private function payDueMilestones(Entry $entry): void
    {
        $payoutIds = DB::transaction(fn (): array => $this->detectAndQueueMilestones($entry));

        foreach ($payoutIds as $payoutId) {
            ProcessPayoutJob::dispatch($payoutId);
        }
    }

    /**
     * Record earnings and create payouts for milestones reached on the entry's
     * total verified views (all platforms) beyond the milestones already paid.
     * Returns the IDs of created payouts so the caller can dispatch jobs after the transaction.
     *
     * @return array<string>
     */
    private function detectAndQueueMilestones(Entry $entry): array
    {
        // Locking the terms serialises milestone payments for the campaign, so
        // overlapping syncs can't pay the same milestone or overspend the
        // budget, and a cancel can't refund the budget while they are paid.
        $rippleDetails = CampaignRippleDetail::where('campaign_id', $entry->campaign_id)
            ->lockForUpdate()
            ->first();

        if (! $rippleDetails instanceof CampaignRippleDetail) {
            return [];
        }

        // A cancelled campaign's budget has been refunded to the brand. Read
        // under the lock: the campaign loaded with the entry is from before
        // the platform API calls, and a cancel may have committed since.
        $status = Campaign::whereKey($entry->campaign_id)->value('status');

        if (! in_array($status, ['active', 'closed'], true)) {
            return [];
        }

        $interval = (int) $rippleDetails->milestone_interval;

        if ($interval <= 0) {
            return [];
        }

        $totalViews = (int) DB::table('entry_platforms')
            ->where('entry_id', $entry->id)
            ->sum('verified_view_count');

        $reachedMilestone = intdiv($totalViews, $interval);

        // Counted rather than the highest number: entries synced before
        // milestones were counted on total views can repeat a number
        // (e.g. [1, 1] for one per platform), and each row was paid.
        $paidMilestone = EntryRippleEarning::where('entry_id', $entry->id)
            ->where('type', 'milestone')
            ->count();

        if ($reachedMilestone <= $paidMilestone) {
            return [];
        }

        $rpmRate = (float) $rippleDetails->rpm_rate;
        $payoutIds = [];

        for ($milestoneNumber = $paidMilestone + 1; $milestoneNumber <= $reachedMilestone; $milestoneNumber++) {
            if ($this->rippleBudgetExhausted($rippleDetails)) {
                break;
            }

            if ($this->creatorPayoutCapReached($entry, $rippleDetails)) {
                break;
            }

            $grossAmount = $this->cappedMilestoneAmount(
                round($interval / 1000 * $rpmRate, 2),
                $rippleDetails,
                $entry,
            );

            if ($grossAmount <= 0) {
                break;
            }

            $gross = number_format($grossAmount, 2, '.', '');
            $payout = $this->payouts->createPayout($entry, 'ripple_milestone', $gross);

            EntryRippleEarning::create([
                'entry_id' => $entry->id,
                'campaign_ripple_details_id' => $rippleDetails->id,
                'milestone_number' => $milestoneNumber,
                'views_at_milestone' => $milestoneNumber * $interval,
                'amount' => $gross,
                'type' => 'milestone',
                'triggered_at' => now(),
                'payout_id' => $payout->id,
            ]);

            $rippleDetails->increment('budget_spent', $grossAmount);
            $rippleDetails->refresh();

            $payoutIds[] = $payout->id;
        }

        return $payoutIds;
    }

    private function cappedMilestoneAmount(float $rawAmount, CampaignRippleDetail $details, Entry $entry): float
    {
        $remainingBudget = (float) $details->total_budget - (float) $details->budget_spent;

        $amount = min($rawAmount, $remainingBudget);

        if ($details->max_payout_per_creator !== null) {
            $creatorPaid = (float) EntryRippleEarning::query()
                ->where('campaign_ripple_details_id', $details->id)
                ->whereHas('entry', fn ($q) => $q->where('creator_profile_id', $entry->creator_profile_id))
                ->sum('amount');

            $creatorRemaining = (float) $details->max_payout_per_creator - $creatorPaid;
            $amount = min($amount, max(0, $creatorRemaining));
        }

        return max(0, round($amount, 2));
    }

    private function rippleBudgetExhausted(CampaignRippleDetail $details): bool
    {
        return (float) $details->budget_spent >= (float) $details->total_budget;
    }

    private function creatorPayoutCapReached(Entry $entry, CampaignRippleDetail $details): bool
    {
        if ($details->max_payout_per_creator === null) {
            return false;
        }

        $paid = (float) EntryRippleEarning::query()
            ->where('campaign_ripple_details_id', $details->id)
            ->whereHas('entry', fn ($q) => $q->where('creator_profile_id', $entry->creator_profile_id))
            ->sum('amount');

        return $paid >= (float) $details->max_payout_per_creator;
    }

    private function logSync(
        string $entryId,
        string $platformId,
        int $viewCount,
        bool $success,
        ?string $errorMessage,
    ): void {
        ViewSyncLog::create([
            'entry_id' => $entryId,
            'platform_id' => $platformId,
            'view_count' => $viewCount,
            'synced_at' => now(),
            'success' => $success,
            // The column is a 255-character string; API errors can be longer.
            'error_message' => $errorMessage === null ? null : Str::limit($errorMessage, 250),
        ]);
    }
}
