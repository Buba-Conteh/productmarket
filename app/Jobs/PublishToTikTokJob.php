<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Entry;
use App\Models\SocialAccount;
use App\Services\Social\TikTokPostingService;
use App\Services\Social\TikTokPublishRecorder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

final class PublishToTikTokJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300; // 5 minutes for large video uploads

    public function __construct(
        public readonly string $entryId,
        public readonly string $socialAccountId,
        public readonly string $publishId,
        public readonly string $uploadUrl,
        public readonly string $tiktokPlatformId,
    ) {}

    public function handle(TikTokPostingService $postingService, TikTokPublishRecorder $recorder): void
    {
        $entry = Entry::find($this->entryId);
        $account = SocialAccount::find($this->socialAccountId);

        if (! $entry || ! $account) {
            return;
        }

        // Guard: only proceed if still pending (prevent duplicate runs)
        $pivot = $entry->platforms()
            ->where('platform_id', $this->tiktokPlatformId)
            ->first()
            ?->pivot;

        if (! $pivot || $pivot->publish_status !== 'pending') {
            return;
        }

        try {
            $postingService->uploadChunks($this->uploadUrl, $entry->video_url);
        } catch (Throwable $e) {
            Log::error('PublishToTikTokJob upload failed', [
                'entry_id' => $this->entryId,
                'error' => $e->getMessage(),
            ]);

            $this->markFailed($entry, $e->getMessage());

            return;
        }

        // From here the video is with TikTok, so we never report a failed
        // upload unless TikTok itself says publishing failed.
        $entry->platforms()->updateExistingPivot($this->tiktokPlatformId, [
            'publish_status' => 'processing',
        ]);

        $result = $this->pollForCompletion($postingService, $account);

        if ($result['status'] === 'FAILED') {
            $this->markFailed($entry, 'TikTok rejected the post: '.($result['fail_reason'] ?? 'unknown reason'));

            return;
        }

        if ($result['status'] === 'PUBLISH_COMPLETE') {
            $recorder->recordPublished($entry, $account, $this->tiktokPlatformId, $result['video_id']);
        }

        // Still processing, or published without a public video ID yet
        // (private posts, or public posts awaiting moderation): keep checking
        // in the background so the link and live status fill in later.
        if ($result['status'] !== 'PUBLISH_COMPLETE' || $result['video_id'] === null) {
            $this->handOffToFollowUp();
        }
    }

    /**
     * The job died outside handle()'s own handling (timeout, worker crash,
     * unexpected exception). Never leave the entry stuck on a spinner.
     */
    public function failed(?Throwable $e): void
    {
        $entry = Entry::find($this->entryId);
        $pivot = $entry?->platforms()
            ->where('platform_id', $this->tiktokPlatformId)
            ->first()
            ?->pivot;

        if (! $entry || ! $pivot || $pivot->tiktok_publish_id !== $this->publishId) {
            return;
        }

        Log::error('PublishToTikTokJob crashed', [
            'entry_id' => $this->entryId,
            'publish_status' => $pivot->publish_status,
            'error' => $e?->getMessage(),
        ]);

        match ($pivot->publish_status) {
            // The video reached TikTok — let the follow-up find out what happened.
            'processing' => $this->handOffToFollowUp(),
            // The upload never finished, so nothing was posted.
            'pending' => $this->markFailed($entry, 'The upload to TikTok did not finish: '.($e?->getMessage() ?? 'unknown error')),
            default => null,
        };
    }

    private function handOffToFollowUp(): void
    {
        ResolveTikTokPostJob::schedule(
            $this->entryId,
            $this->socialAccountId,
            $this->publishId,
            $this->tiktokPlatformId,
        );
    }

    /**
     * Poll TikTok's status endpoint briefly. Most posts finish within this
     * window; anything slower is handed to ResolveTikTokPostJob so this job
     * stays well inside its timeout and the queue's retry_after.
     * PUBLISH_COMPLETE is returned as soon as it is seen, with or without a
     * video ID.
     *
     * @return array{status: string, video_id: string|null, fail_reason: string|null}
     */
    private function pollForCompletion(TikTokPostingService $postingService, SocialAccount $account): array
    {
        $maxAttempts = 6; // 6 × 5s = 30 seconds
        $delay = 5;
        $result = ['status' => 'UNKNOWN', 'video_id' => null, 'fail_reason' => null];

        for ($i = 0; $i < $maxAttempts; $i++) {
            $result = $postingService->fetchPublishStatus($account, $this->publishId);

            if (in_array($result['status'], ['PUBLISH_COMPLETE', 'FAILED'], true)) {
                return $result;
            }

            // PROCESSING_UPLOAD, PROCESSING_DOWNLOAD or a failed check — keep waiting
            if ($i < $maxAttempts - 1) {
                Sleep::for($delay)->seconds();
            }
        }

        return $result;
    }

    private function markFailed(Entry $entry, string $reason): void
    {
        $entry->platforms()->updateExistingPivot($this->tiktokPlatformId, [
            'publish_status' => 'failed',
        ]);

        Log::warning('TikTok post failed', [
            'entry_id' => $entry->id,
            'reason' => $reason,
        ]);
    }
}
