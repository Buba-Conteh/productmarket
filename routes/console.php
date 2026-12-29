<?php

declare(strict_types=1);

use App\Jobs\AggregateCampaignAnalyticsJob;
use App\Jobs\AggregateCreatorAnalyticsJob;
use App\Jobs\EnforceDeadlinesJob;
use App\Jobs\ProcessRippleClosingsJob;
use App\Jobs\RefreshSocialTokensJob;
use App\Jobs\ReleaseHeldPayoutsJob;
use App\Jobs\ResolveContestDeadlineJob;
use App\Jobs\SyncAllLiveEntriesJob;
use App\Jobs\SyncSocialAccountStatsJob;
use App\Models\Campaign;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new AggregateCampaignAnalyticsJob)
    ->dailyAt('02:00')
    ->name('aggregate-campaign-analytics')
    ->withoutOverlapping();

Schedule::job(new AggregateCreatorAnalyticsJob)
    ->weeklyOn(1, '03:00') // every Monday at 3am
    ->name('aggregate-creator-analytics')
    ->withoutOverlapping();

Schedule::job(new ReleaseHeldPayoutsJob)
    ->hourly()
    ->name('release-held-payouts')
    ->withoutOverlapping();

if ((bool) config('social_oauth.sync.enabled', true)) {
    $frequencyHours = max(1, (int) config('social_oauth.sync.frequency_hours', 6));

    Schedule::job(new SyncAllLiveEntriesJob)
        ->cron("0 */{$frequencyHours} * * *")
        ->name('sync-live-entry-view-counts')
        ->withoutOverlapping();

    Schedule::job(new RefreshSocialTokensJob)
        ->hourly()
        ->name('refresh-expiring-social-tokens')
        ->withoutOverlapping();

    $statsFrequencyHours = max(1, (int) config('social_oauth.sync.stats_frequency_hours', 4));

    Schedule::job(new SyncSocialAccountStatsJob)
        ->cron("30 */{$statsFrequencyHours} * * *")
        ->name('sync-social-account-stats')
        ->withoutOverlapping();
}

// Contest deadlines used to be scheduled only when social sync was enabled,
// so contests never closed without it. They now also run under deadline
// enforcement.
if ((bool) config('social_oauth.sync.enabled', true) || (bool) config('features.deadline_enforcement')) {
    Schedule::call(function (): void {
        Campaign::query()
            ->where('type', 'contest')
            ->where('status', 'active')
            ->whereNotNull('deadline')
            ->where('deadline', '<=', now())
            ->select('id')
            ->chunkById(50, function ($campaigns): void {
                foreach ($campaigns as $campaign) {
                    ResolveContestDeadlineJob::dispatch($campaign->id);
                }
            });
    })
        ->hourly()
        ->name('dispatch-contest-deadline-resolutions')
        ->withoutOverlapping();
}

// Always scheduled: it only finds campaigns the ripple_closing_refund feature
// has touched, and refunds already promised must still be paid if it is
// switched off.
Schedule::job(new ProcessRippleClosingsJob)
    ->hourlyAt(45)
    ->name('process-ripple-closings')
    ->withoutOverlapping();

if ((bool) config('features.deadline_enforcement')) {
    Schedule::job(new EnforceDeadlinesJob)
        ->hourlyAt(15)
        ->name('enforce-deadlines')
        ->withoutOverlapping();
}
