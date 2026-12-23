<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Entry;
use App\Models\SocialAccount;
use App\Services\Social\TikTokPostingService;
use App\Services\Social\TikTokPublishRecorder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Follows up on a TikTok post after PublishToTikTokJob stopped waiting:
 * either TikTok was still processing it, or it was published without a
 * public video ID (TikTok only reports one once a public post passes
 * moderation). Re-checks a few times, then gives up quietly.
 */
final class ResolveTikTokPostJob implements ShouldQueue
{
    use Queueable;

    public const DELAY_MINUTES = 10;

    public const MAX_ATTEMPTS = 6; // ~1 hour of follow-up

    public int $tries = 1;

    public function __construct(
        public readonly string $entryId,
        public readonly string $socialAccountId,
        public readonly string $publishId,
        public readonly string $tiktokPlatformId,
        public readonly int $attempt = 1,
    ) {}

    public function handle(TikTokPostingService $postingService, TikTokPublishRecorder $recorder): void
    {
        $entry = Entry::find($this->entryId);
        $account = SocialAccount::find($this->socialAccountId);

        if (! $entry || ! $account) {
            return;
        }

        $pivot = $entry->platforms()
            ->where('platform_id', $this->tiktokPlatformId)
            ->first()
            ?->pivot;

        // Superseded by a newer post, or already resolved with a link.
        if (! $pivot || $pivot->tiktok_publish_id !== $this->publishId || filled($pivot->posted_url)) {
            return;
        }

        $result = $postingService->fetchPublishStatus($account, $this->publishId);

        if ($result['status'] === 'FAILED') {
            if ($pivot->publish_status !== 'published') {
                $entry->platforms()->updateExistingPivot($this->tiktokPlatformId, ['publish_status' => 'failed']);
            }

            Log::warning('TikTok post failed', [
                'entry_id' => $entry->id,
                'reason' => 'TikTok rejected the post: '.($result['fail_reason'] ?? 'unknown reason'),
            ]);

            return;
        }

        if ($result['status'] === 'PUBLISH_COMPLETE') {
            $recorder->recordPublished($entry, $account, $this->tiktokPlatformId, $result['video_id']);

            if ($result['video_id'] !== null) {
                return;
            }
        }

        if ($this->attempt >= self::MAX_ATTEMPTS) {
            // Never confirmed at all after the full follow-up window.
            if ($result['status'] !== 'PUBLISH_COMPLETE' && $pivot->publish_status === 'processing') {
                $entry->platforms()->updateExistingPivot($this->tiktokPlatformId, ['publish_status' => 'failed']);

                Log::warning('TikTok post failed', [
                    'entry_id' => $entry->id,
                    'reason' => 'TikTok never confirmed the post as published.',
                ]);
            }

            return;
        }

        self::dispatch(
            $this->entryId,
            $this->socialAccountId,
            $this->publishId,
            $this->tiktokPlatformId,
            $this->attempt + 1,
        )->delay(now()->addMinutes(self::DELAY_MINUTES));
    }
}
