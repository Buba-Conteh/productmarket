<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Campaign;
use App\Services\RippleClosingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Ends one closed Ripple campaign and refunds its unused budget.
 */
final class FinishRippleCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public readonly string $campaignId) {}

    public function handle(RippleClosingService $closing): void
    {
        $campaign = Campaign::with('rippleDetails')->find($this->campaignId);

        if ($campaign === null || $campaign->type !== 'ripple') {
            return;
        }

        $closing->finish($campaign);
    }
}
