<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\Entry;
use App\Models\PlatformSetting;
use App\Models\ProductFulfillment;
use App\Services\ContestWinnerWindowService;
use App\Services\EntryService;
use App\Services\ProductFulfillmentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hourly sweep of every platform time limit (lengths live in admin settings):
 *
 *  - unreviewed product requests expire;
 *  - missed shipping / delivery / content deadlines flag the job as late;
 *  - content the brand leaves unreviewed is approved automatically
 *    (product content, Ripple and Pitch entries);
 *  - ended contests move through the winner-selection window.
 *
 * Does nothing unless `features.deadline_enforcement` is on. Each item is
 * handled on its own so one failure never stops the sweep.
 */
final class EnforceDeadlinesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(
        ProductFulfillmentService $fulfillments,
        EntryService $entries,
        ContestWinnerWindowService $contests,
    ): void {
        if (! config('features.deadline_enforcement')) {
            return;
        }

        $settings = PlatformSetting::current();

        $this->expireProductRequests($fulfillments, $settings);
        $this->markLateProductJobs($fulfillments);
        $this->autoAcceptProductContent($fulfillments, $settings);
        $this->autoApproveEntries($entries, $settings);
        $this->advanceContestWindows($contests);
    }

    private function expireProductRequests(ProductFulfillmentService $service, PlatformSetting $settings): void
    {
        $cutoff = now()->subDays($settings->days('product_request_review_days'));

        $this->each(
            ProductFulfillment::where('status', ProductFulfillment::STATUS_REQUESTED)
                ->where('created_at', '<=', $cutoff),
            fn (ProductFulfillment $f) => $service->expireRequest($f),
        );
    }

    private function markLateProductJobs(ProductFulfillmentService $service): void
    {
        $lateCandidates = fn (): Builder => ProductFulfillment::where('status', ProductFulfillment::STATUS_APPROVED)
            ->whereNull('late_at')
            ->whereNull('problem_reported_at')
            ->whereNull('content_approved_at');

        $this->each(
            $lateCandidates()
                ->where('shipment_status', ProductFulfillment::SHIPMENT_READY_TO_SHIP)
                ->where('ship_due_at', '<=', now()),
            fn (ProductFulfillment $f) => $service->markLate($f, ProductFulfillment::LATE_SHIPPING),
        );

        $this->each(
            $lateCandidates()
                ->where('shipment_status', ProductFulfillment::SHIPMENT_SHIPPED)
                ->where('delivery_due_at', '<=', now()),
            fn (ProductFulfillment $f) => $service->markLate($f, ProductFulfillment::LATE_DELIVERY),
        );

        $this->each(
            $lateCandidates()
                ->where('shipment_status', ProductFulfillment::SHIPMENT_RECEIVED)
                ->where('content_due_at', '<=', now())
                ->where(fn (Builder $q) => $q
                    ->whereNull('entry_id')
                    ->orWhereHas('entry', fn (Builder $e) => $e->whereNull('submitted_at'))),
            fn (ProductFulfillment $f) => $service->markLate($f, ProductFulfillment::LATE_CONTENT),
        );
    }

    private function autoAcceptProductContent(ProductFulfillmentService $service, PlatformSetting $settings): void
    {
        $cutoff = now()->subDays($settings->days('content_review_days'));

        $this->each(
            ProductFulfillment::where('status', ProductFulfillment::STATUS_APPROVED)
                ->whereNull('content_approved_at')
                ->whereNull('problem_reported_at')
                ->whereHas('entry', fn (Builder $e) => $e
                    ->whereNotNull('submitted_at')
                    ->where('submitted_at', '<=', $cutoff)
                    ->whereNotIn('status', ['draft', 'rejected', 'disqualified'])),
            fn (ProductFulfillment $f) => $service->acceptContent($f, null, automatic: true),
        );
    }

    /**
     * Ripple and Pitch entries left in review past the window are approved
     * as if the brand had approved them (Pitch at the proposed bid).
     * Contest entries are handled by the winner-selection window instead.
     */
    private function autoApproveEntries(EntryService $service, PlatformSetting $settings): void
    {
        $cutoff = now()->subDays($settings->days('content_review_days'));

        $this->each(
            Entry::whereIn('type', ['ripple', 'pitch'])
                ->where('status', 'pending_review')
                ->whereNotNull('submitted_at')
                ->where('submitted_at', '<=', $cutoff)
                ->whereHas('campaign', fn (Builder $c) => $c->whereIn('status', ['active', 'closed'])),
            fn (Entry $entry) => $entry->type === 'ripple'
                ? $service->approveRipple($entry)
                : $service->approvePitch($entry),
        );
    }

    private function advanceContestWindows(ContestWinnerWindowService $service): void
    {
        $this->each(
            Campaign::where('type', 'contest')
                ->whereIn('status', ['active', 'closed'])
                ->whereNotNull('deadline')
                ->where('deadline', '<=', now())
                ->whereHas('contestDetails', fn (Builder $d) => $d
                    ->whereNull('winner_entry_id')
                    ->whereNull('prize_split_at'))
                ->with('contestDetails'),
            fn (Campaign $campaign) => $service->process($campaign),
        );
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): mixed  $callback
     */
    private function each(Builder $query, callable $callback): void
    {
        $query->chunkById(100, function ($models) use ($callback): void {
            foreach ($models as $model) {
                try {
                    $callback($model);
                } catch (Throwable $e) {
                    Log::error('Deadline enforcement failed', [
                        'model' => $model::class,
                        'id' => $model->getKey(),
                        'error' => $e->getMessage(),
                    ]);
                    report($e);
                }
            }
        });
    }
}
