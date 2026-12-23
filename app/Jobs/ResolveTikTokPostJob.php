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
use Throwable;

/**
 * Follows up on a TikTok post after PublishToTikTokJob stopped waiting:
 * either TikTok was still processing it, or it was published without a
 * public video ID (TikTok only reports one once a public post passes
 * moderation). Re-checks on a backoff schedule, then gives up quietly.
 */
final class ResolveTikTokPostJob implements ShouldQueue
{
    use Queueable;

    /**
     * Minutes to wait before each attempt — short at first, since most
     * public posts clear moderation quickly, then spaced out (~63 min total).
     */
    public const BACKOFF_MINUTES = [1, 2, 5, 10, 15, 30];

    public int $tries = 1;

    public function __construct(
        public readonly string $entryId,
        public readonly string $socialAccountId,
        public readonly string $publishId,
        public readonly string $tiktokPlatformId,
        public readonly int $attempt = 1,
    ) {}

    public static function maxAttempts(): int
    {
        return count(self::BACKOFF_MINUTES);
    }

    /**
     * Queue the given attempt after its backoff delay.
     */
    public static function schedule(
        string $entryId,
        string $socialAccountId,
        string $publishId,
        string $tiktokPlatformId,
        int $attempt = 1,
    ): void {
        $minutes = self::BACKOFF_MINUTES[min($attempt, self::maxAttempts()) - 1];

        self::dispatch($entryId, $socialAccountId, $publishId, $tiktokPlatformId, $attempt)
            ->delay(now()->addMinutes($minutes));
    }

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
            // Never regress a post TikTok already confirmed as published.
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

        if ($this->attempt >= self::maxAttempts()) {
            $this->giveUp($entry, $pivot->publish_status, $result['status']);

            return;
        }

        $this->scheduleNext();
    }

    /**
     * An unexpected crash must not end the follow-up chain early, or a
     * processing post would spin forever.
     */
    public function failed(?Throwable $e): void
    {
        Log::warning('ResolveTikTokPostJob crashed', [
            'entry_id' => $this->entryId,
            'attempt' => $this->attempt,
            'error' => $e?->getMessage(),
        ]);

        if ($this->attempt < self::maxAttempts()) {
            $this->scheduleNext();

            return;
        }

        $entry = Entry::find($this->entryId);
        $pivot = $entry?->platforms()->where('platform_id', $this->tiktokPlatformId)->first()?->pivot;

        if ($entry && $pivot && $pivot->tiktok_publish_id === $this->publishId) {
            $this->giveUp($entry, $pivot->publish_status, 'UNKNOWN');
        }
    }

    private function scheduleNext(): void
    {
        self::schedule(
            $this->entryId,
            $this->socialAccountId,
            $this->publishId,
            $this->tiktokPlatformId,
            $this->attempt + 1,
        );
    }

    /**
     * Out of attempts. A post TikTok confirmed stays published (the creator
     * can still add the link); one TikTok never confirmed is marked failed.
     */
    private function giveUp(Entry $entry, ?string $publishStatus, string $lastStatus): void
    {
        if ($lastStatus !== 'PUBLISH_COMPLETE' && $publishStatus === 'processing') {
            $entry->platforms()->updateExistingPivot($this->tiktokPlatformId, ['publish_status' => 'failed']);

            Log::warning('TikTok post failed', [
                'entry_id' => $entry->id,
                'reason' => 'TikTok never confirmed the post as published.',
                'last_status' => $lastStatus,
            ]);

            return;
        }

        Log::info('TikTok post follow-up ended without a public video id', [
            'entry_id' => $entry->id,
            'last_status' => $lastStatus,
        ]);
    }
}
