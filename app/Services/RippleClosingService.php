<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignRippleDetail;
use App\Models\Entry;
use App\Models\EscrowTransaction;
use App\Notifications\EntryNotSelected;
use App\Notifications\RippleClosingUpdate;
use App\Services\Social\ViewSyncService;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Stripe\Exception\ApiErrorException;

/**
 * Ends closed Ripple campaigns and refunds the budget nobody earned.
 *
 * Closing a Ripple campaign starts an earning period (CampaignService::close):
 * live posts keep earning until `earning_ends_at`. After that the campaign is
 * completed and what is left, minus the money owed to creators, goes back to
 * the brand.
 *
 * The refund amount is fixed when the campaign completes and sent afterwards.
 * If Stripe refuses it, or the process dies in between, the next run sends
 * that same amount with the same idempotency key.
 */
final readonly class RippleClosingService
{
    /** Days before the end when the brand is reminded of unreviewed entries. */
    public const int REVIEW_REMINDER_DAYS = 3;

    /**
     * How long a failing final view check may hold up the end. After that the
     * last verified views stand, so a disconnected account can't block the
     * brand's refund forever.
     */
    public const int FINAL_SYNC_GRACE_DAYS = 2;

    public function __construct(
        private CampaignService $campaigns,
        private EscrowService $escrow,
        private ProductFundingService $productFunding,
        private ViewSyncService $views,
    ) {}

    /**
     * Close a campaign whose deadline has passed and tell the brand.
     */
    public function closeAtDeadline(Campaign $campaign): void
    {
        $closed = $this->campaigns->close($campaign);

        $this->notifyBrand($closed, new RippleClosingUpdate(
            $closed,
            RippleClosingUpdate::STAGE_CLOSED,
            endsAt: $closed->rippleDetails?->earning_ends_at,
        ));
    }

    /**
     * Tell the brand once that entries still in review will be turned down
     * when the campaign ends.
     */
    public function remindToReview(Campaign $campaign): void
    {
        $pending = $campaign->entries()->where('status', 'pending_review')->count();

        if ($pending === 0) {
            return;
        }

        $claimed = CampaignRippleDetail::where('campaign_id', $campaign->id)
            ->whereNull('review_reminder_sent_at')
            ->update(['review_reminder_sent_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $this->notifyBrand($campaign, new RippleClosingUpdate(
            $campaign,
            RippleClosingUpdate::STAGE_REVIEW,
            endsAt: $campaign->rippleDetails?->earning_ends_at,
            pendingEntries: $pending,
        ));
    }

    /**
     * End a campaign whose earning period is over and refund the brand, or
     * send the refund again for one that has already ended.
     */
    public function finish(Campaign $campaign): void
    {
        if ($campaign->status === 'closed' && ! $this->end($campaign)) {
            return;
        }

        $this->sendRefund($campaign);
    }

    /**
     * Complete the campaign and fix the refund amount. Returns false when it
     * can't end yet.
     */
    private function end(Campaign $campaign): bool
    {
        $endsAt = $campaign->rippleDetails?->earning_ends_at;

        // A creator the brand hired and sent a product may still deliver after
        // the campaign closes, so it can't end before that job is settled.
        if ($endsAt === null || $endsAt->isFuture() || $campaign->hasOpenProductJobs()) {
            return false;
        }

        if (! $this->recordFinalViews($campaign, $endsAt) && $endsAt->copy()->addDays(self::FINAL_SYNC_GRACE_DAYS)->isFuture()) {
            return false;
        }

        /** @var list<string>|null $turnedDown */
        $turnedDown = DB::transaction(function () use ($campaign): ?array {
            // The terms lock serialises this with approvals, milestone
            // payouts and reopening. Everything is read again under it: the
            // view checks above take time.
            $details = CampaignRippleDetail::where('campaign_id', $campaign->id)
                ->lockForUpdate()
                ->first();

            $status = Campaign::whereKey($campaign->id)->lockForUpdate()->value('status');

            if (
                $status !== 'closed'
                || $details?->earning_ends_at === null
                || $details->earning_ends_at->isFuture()
                || $campaign->hasOpenProductJobs()
            ) {
                return null;
            }

            // Locked in the same order as EscrowService::release(). A payout
            // being marked paid moves its amount from owed to released: read
            // half-way through, it would be refunded to the brand as well.
            $deposit = EscrowTransaction::where('campaign_id', $campaign->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->last();

            $details->update([
                'closing_refund_amount' => $deposit === null
                    ? '0.00'
                    : $this->escrow->refundableOnCancel($campaign, $deposit),
            ]);

            $pending = Entry::where('campaign_id', $campaign->id)
                ->where('status', 'pending_review')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            Entry::whereIn('id', $pending)->update(['status' => 'not_selected']);
            Campaign::whereKey($campaign->id)->update(['status' => 'completed']);

            return $pending;
        });

        if ($turnedDown === null) {
            return false;
        }

        $campaign->refresh();

        Entry::whereIn('id', $turnedDown)
            ->with('creator.user', 'campaign')
            ->get()
            ->each(fn (Entry $entry) => $entry->creator?->user?->notify(new EntryNotSelected($entry)));

        return true;
    }

    /**
     * Send the refund fixed by end(). Safe to repeat: it is recorded once.
     */
    private function sendRefund(Campaign $campaign): void
    {
        $details = CampaignRippleDetail::where('campaign_id', $campaign->id)->first();

        if ($details?->closing_refund_amount === null || $details->closing_refunded_at !== null) {
            return;
        }

        $amount = (string) $details->closing_refund_amount;
        $deposit = $this->latestDeposit($campaign);
        $refundId = null;

        if ($deposit !== null && bccomp($amount, '0', 2) > 0) {
            try {
                $refundId = $this->escrow->refundToBrand($deposit, $amount, 'ripple_closing_refund_'.$deposit->id);
            } catch (ApiErrorException|RuntimeException $e) {
                Log::error('Ripple closing refund failed, it will be sent again', [
                    'escrow_id' => $deposit->id,
                    'campaign_id' => $campaign->id,
                    'amount' => $amount,
                    'error' => $e->getMessage(),
                ]);

                return;
            }
        }

        $recorded = DB::transaction(function () use ($details, $deposit, $amount, $refundId): bool {
            $locked = CampaignRippleDetail::whereKey($details->id)->lockForUpdate()->firstOrFail();

            if ($locked->closing_refunded_at !== null) {
                return false;
            }

            if ($deposit !== null && bccomp($amount, '0', 2) > 0) {
                $this->escrow->recordRefund($deposit, $amount, $refundId);
            }

            $locked->update(['closing_refunded_at' => now()]);

            return true;
        });

        if (! $recorded) {
            return;
        }

        // Product reimbursement money no creator was authorized to spend.
        $this->productFunding->refundAvailable($campaign);

        $this->notifyBrand($campaign, new RippleClosingUpdate(
            $campaign,
            RippleClosingUpdate::STAGE_ENDED,
            refund: $amount,
        ));
    }

    /**
     * Check the views of every live post once more after the earning period,
     * which also pays the milestones it reached. Returns whether every post
     * has a reading from after the end.
     */
    private function recordFinalViews(Campaign $campaign, CarbonInterface $endsAt): bool
    {
        if (! config('social_oauth.sync.enabled', true)) {
            return true;
        }

        Entry::whereIn('id', $this->entriesWithoutFinalViews($campaign, $endsAt)->pluck('entries.id'))
            ->with('creator')
            ->get()
            ->each(fn (Entry $entry) => $this->views->syncEntry($entry));

        return ! $this->entriesWithoutFinalViews($campaign, $endsAt)->exists();
    }

    private function entriesWithoutFinalViews(Campaign $campaign, CarbonInterface $endsAt): Builder
    {
        return DB::table('entry_platforms')
            ->join('entries', 'entries.id', '=', 'entry_platforms.entry_id')
            ->where('entries.campaign_id', $campaign->id)
            ->whereIn('entries.status', ['live', 'approved'])
            ->whereNotNull('entry_platforms.posted_url')
            ->where(fn (Builder $q) => $q
                ->whereNull('entry_platforms.last_synced_at')
                ->orWhere('entry_platforms.last_synced_at', '<', $endsAt));
    }

    private function latestDeposit(Campaign $campaign): ?EscrowTransaction
    {
        return EscrowTransaction::where('campaign_id', $campaign->id)
            ->orderByDesc('id')
            ->first();
    }

    private function notifyBrand(Campaign $campaign, RippleClosingUpdate $notification): void
    {
        $campaign->loadMissing('brand.user');
        $campaign->brand?->user?->notify($notification);
    }
}
