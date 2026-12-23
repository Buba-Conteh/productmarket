<?php

declare(strict_types=1);

namespace App\Services\Social;

use App\Models\Entry;
use App\Models\SocialAccount;
use App\Services\EntryService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records a TikTok post that TikTok has confirmed as published.
 *
 * The post already exists on TikTok at this point, so nothing here may mark
 * the publish as failed: a problem moving the entry to live is logged, never
 * surfaced as a failed upload (which would invite a duplicate re-post).
 */
final readonly class TikTokPublishRecorder
{
    public function __construct(
        private TikTokPostingService $postingService,
        private EntryService $entryService,
    ) {}

    public function recordPublished(
        Entry $entry,
        SocialAccount $account,
        string $platformId,
        ?string $videoId,
    ): void {
        $videoUrl = $videoId !== null
            ? $this->postingService->buildVideoUrl((string) $account->handle, $videoId)
            : null;

        $entry->platforms()->updateExistingPivot($platformId, array_filter([
            'publish_status' => 'published',
            'posted_url' => $videoUrl,
        ], fn ($value) => $value !== null));

        $entry = $entry->fresh();

        if ($entry === null || ! in_array($entry->status, ['approved', 'won'], true)) {
            return;
        }

        // Pitch payment is released on going live and needs the post link;
        // without one the creator adds it themselves, or a later lookup does.
        if ($videoUrl === null && $entry->type === 'pitch') {
            return;
        }

        try {
            $this->entryService->markLive($entry, $videoUrl !== null ? [$platformId => $videoUrl] : []);
        } catch (Throwable $e) {
            Log::warning('TikTok post published but entry could not go live', [
                'entry_id' => $entry->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
