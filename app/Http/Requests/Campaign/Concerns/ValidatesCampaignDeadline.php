<?php

declare(strict_types=1);

namespace App\Http\Requests\Campaign\Concerns;

use App\Models\Campaign;
use App\Models\PlatformSetting;

/**
 * Platform time limits on a campaign's deadline (deadline enforcement only):
 * contests must have a deadline, and no campaign may run longer than the
 * admin-configured maximum.
 */
trait ValidatesCampaignDeadline
{
    /**
     * @return array<int, string>
     */
    protected function deadlineRules(?Campaign $campaign = null): array
    {
        $rules = ['nullable', 'date', 'after:today'];

        if (! config('features.deadline_enforcement')) {
            return $rules;
        }

        $type = $campaign?->type ?? $this->input('type');

        // New contests only — existing drafts without one still save.
        if ($campaign === null && $type === 'contest') {
            $rules[0] = 'required';
        }

        $start = $campaign?->published_at ?? $campaign?->created_at ?? now();
        $latest = $start->copy()->addDays(PlatformSetting::current()->days('max_campaign_days'));

        $rules[] = 'before_or_equal:'.$latest->toDateTimeString();

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function deadlineMessages(): array
    {
        return [
            'deadline.required' => 'Contests need a deadline.',
            'deadline.before_or_equal' => 'Campaigns can run for at most '
                .PlatformSetting::current()->days('max_campaign_days').' days.',
        ];
    }
}
