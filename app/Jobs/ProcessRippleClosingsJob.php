<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Campaign;
use App\Services\RippleClosingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Hourly sweep that moves Ripple campaigns through their closing steps:
 * close at the deadline, remind the brand to review, end and refund.
 *
 * Only campaigns closed or published while `features.ripple_closing_refund`
 * was on have the dates this looks for. It runs with the feature off too, so
 * a refund already promised is still paid.
 */
final class ProcessRippleClosingsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(RippleClosingService $closing): void
    {
        // Ended, but Stripe has not taken the refund yet. First, so a refund
        // that fails in this run is tried again in the next one.
        $this->each(
            $this->ripples('completed')
                ->whereHas('rippleDetails', fn (Builder $d) => $d
                    ->whereNotNull('closing_refund_amount')
                    ->whereNull('closing_refunded_at')),
            fn (Campaign $campaign) => FinishRippleCampaignJob::dispatch($campaign->id),
        );

        $this->each(
            $this->ripples('active')
                ->whereNotNull('deadline')
                ->where('deadline', '<=', now())
                ->whereHas('rippleDetails', fn (Builder $d) => $d->where('auto_close_at_deadline', true)),
            fn (Campaign $campaign) => $closing->closeAtDeadline($campaign),
        );

        $this->each(
            $this->ripples('closed')
                ->whereHas('rippleDetails', fn (Builder $d) => $d
                    ->whereNull('review_reminder_sent_at')
                    ->where('earning_ends_at', '>', now())
                    ->where('earning_ends_at', '<=', now()->addDays(RippleClosingService::REVIEW_REMINDER_DAYS))),
            fn (Campaign $campaign) => $closing->remindToReview($campaign),
        );

        $this->each(
            $this->ripples('closed')
                ->whereHas('rippleDetails', fn (Builder $d) => $d->where('earning_ends_at', '<=', now())),
            fn (Campaign $campaign) => FinishRippleCampaignJob::dispatch($campaign->id),
        );
    }

    /**
     * @return Builder<Campaign>
     */
    private function ripples(string $status): Builder
    {
        return Campaign::where('type', 'ripple')
            ->where('status', $status)
            ->with('rippleDetails');
    }

    /**
     * One campaign that fails never stops the sweep.
     *
     * @param  Builder<Campaign>  $query
     * @param  callable(Campaign): mixed  $callback
     */
    private function each(Builder $query, callable $callback): void
    {
        $query->chunkById(100, function ($campaigns) use ($callback): void {
            foreach ($campaigns as $campaign) {
                try {
                    $callback($campaign);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
    }
}
