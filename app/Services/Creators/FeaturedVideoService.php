<?php

declare(strict_types=1);

namespace App\Services\Creators;

use App\Models\CreatorHighlight;
use App\Models\CreatorProfile;
use App\Models\CreatorVideo;
use App\Models\Entry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the "featured creative" reel shown on directory cards, brand review
 * queues (Pitch applications & product shipping requests), and public profiles.
 *
 * If a creator has pinned default highlights, those lead in their chosen order,
 * followed by remaining Trendnko entry uploads and best-performing synced
 * platform videos up to PER_CREATOR.
 */
final readonly class FeaturedVideoService
{
    public const PER_CREATOR = 10;

    private const ENTRY_STATUSES = ['live', 'won', 'approved'];

    /**
     * Featured videos for a page of creators, keyed by creator profile id.
     * Three batched queries regardless of page size.
     *
     * @param  iterable<CreatorProfile>  $creators  with `user.socialAccounts.platform` loaded
     * @return array<string, list<array<string, mixed>>>
     */
    public function forCreators(iterable $creators): array
    {
        $creators = collect($creators);

        if ($creators->isEmpty()) {
            return [];
        }

        $creatorIds = $creators->pluck('id')->all();
        $pinnedByCreator = $this->pinnedHighlights($creatorIds);
        $pinnedEntryIds = $pinnedByCreator->flatten()
            ->where('source', CreatorHighlight::SOURCE_ENTRY)
            ->pluck('source_id')
            ->flip()
            ->all();
        $pinnedPlatformIds = $pinnedByCreator->flatten()
            ->where('source', CreatorHighlight::SOURCE_PLATFORM)
            ->pluck('source_id')
            ->flip()
            ->all();

        $entryVideos = $this->entryVideos($creatorIds, self::PER_CREATOR, $pinnedEntryIds);
        $platformVideos = $this->platformVideos($creators, self::PER_CREATOR, $pinnedPlatformIds);

        return $creators
            ->mapWithKeys(function (CreatorProfile $creator) use ($entryVideos, $platformVideos, $pinnedByCreator): array {
                $combined = $entryVideos->get($creator->id, collect())
                    ->concat($platformVideos->get($creator->id, collect()))
                    ->values();

                $byKey = $combined->keyBy(fn (array $v): string => $v['source'].':'.$v['source_id']);

                $ordered = collect();
                $usedKeys = [];

                foreach ($pinnedByCreator->get($creator->id, collect()) as $pin) {
                    $key = $pin->source.':'.$pin->source_id;
                    if ($byKey->has($key) && ! isset($usedKeys[$key])) {
                        $ordered->push($byKey->get($key));
                        $usedKeys[$key] = true;
                    }
                }

                foreach ($combined as $video) {
                    $key = $video['source'].':'.$video['source_id'];
                    if (! isset($usedKeys[$key])) {
                        $ordered->push($video);
                        $usedKeys[$key] = true;
                    }
                }

                return [
                    $creator->id => $ordered
                        ->take(self::PER_CREATOR)
                        ->values()
                        ->all(),
                ];
            })
            ->all();
    }

    /**
     * Selectable TikTok video library for one creator (for the Highlights
     * picker), plus their currently pinned TikTok highlights in order.
     *
     * @return array{
     *     videos: list<array<string, mixed>>,
     *     selected: list<array{source: string, source_id: string}>,
     *     hasTikTokConnected: bool,
     *     tiktokHandle: string|null
     * }
     */
    public function libraryForCreator(CreatorProfile $creator): array
    {
        $creator->loadMissing(['user.socialAccounts.platform:id,name,slug']);

        $tiktokAccounts = ($creator->user?->socialAccounts ?? collect())
            ->filter(fn ($account): bool => $account->platform?->slug === 'tiktok')
            ->values();

        $accountIds = $tiktokAccounts->pluck('id')->all();

        $allVideos = $accountIds !== []
            ? CreatorVideo::query()
                ->whereIn('social_account_id', $accountIds)
                ->with('platform:id,slug')
                ->orderByDesc('view_count')
                ->limit(60)
                ->get()
                ->map(fn (CreatorVideo $video): array => [
                    'id' => $video->id,
                    'source' => CreatorHighlight::SOURCE_PLATFORM,
                    'source_id' => $video->id,
                    'platform' => $video->platform?->slug ?? 'tiktok',
                    'title' => $video->title,
                    'thumbnail_url' => $video->thumbnail_url,
                    'video_url' => null,
                    'embed_url' => $this->embedUrl($video),
                    'share_url' => $video->share_url,
                    'view_count' => $video->view_count,
                    'like_count' => $video->like_count,
                    'comment_count' => $video->comment_count,
                    'duration_sec' => $video->duration_sec,
                    'posted_at' => $video->posted_at?->toIso8601String(),
                ])
                ->values()
            : collect();

        $validKeys = $allVideos
            ->mapWithKeys(fn (array $v): array => [$v['source'].':'.$v['source_id'] => true])
            ->all();

        $selected = $creator->highlights()
            ->where('source', CreatorHighlight::SOURCE_PLATFORM)
            ->get(['source', 'source_id', 'position'])
            ->filter(fn (CreatorHighlight $h): bool => isset($validKeys[$h->source.':'.$h->source_id]))
            ->map(fn (CreatorHighlight $h): array => [
                'source' => $h->source,
                'source_id' => $h->source_id,
            ])
            ->values()
            ->all();

        return [
            'videos' => $allVideos->all(),
            'selected' => $selected,
            'hasTikTokConnected' => $tiktokAccounts->isNotEmpty(),
            'tiktokHandle' => $tiktokAccounts->first()?->handle,
        ];
    }

    /**
     * Replace the creator's pinned default highlights after verifying every
     * submitted video belongs to the creator's connected TikTok account.
     *
     * @param  list<array{source: string, source_id: string}>  $items
     */
    public function syncHighlights(CreatorProfile $creator, array $items): void
    {
        $creator->loadMissing(['user.socialAccounts.platform:id,slug']);

        $requestedIds = collect($items)
            ->where('source', CreatorHighlight::SOURCE_PLATFORM)
            ->pluck('source_id')
            ->unique()
            ->values()
            ->all();

        $tiktokAccountIds = ($creator->user?->socialAccounts ?? collect())
            ->filter(fn ($account): bool => $account->platform?->slug === 'tiktok')
            ->pluck('id')
            ->all();

        $ownedTikTokIds = ($requestedIds !== [] && $tiktokAccountIds !== [])
            ? CreatorVideo::query()
                ->whereIn('social_account_id', $tiktokAccountIds)
                ->whereIn('id', $requestedIds)
                ->pluck('id')
                ->flip()
                ->all()
            : [];

        $verified = [];
        $seen = [];

        foreach ($items as $item) {
            if ($item['source'] !== CreatorHighlight::SOURCE_PLATFORM) {
                continue;
            }

            $sourceId = $item['source_id'];

            if (isset($seen[$sourceId]) || ! isset($ownedTikTokIds[$sourceId])) {
                continue;
            }

            $seen[$sourceId] = true;
            $verified[] = [
                'source' => CreatorHighlight::SOURCE_PLATFORM,
                'source_id' => $sourceId,
            ];

            if (count($verified) >= CreatorHighlight::MAX_HIGHLIGHTS) {
                break;
            }
        }

        DB::transaction(function () use ($creator, $verified): void {
            $creator->highlights()->delete();

            foreach ($verified as $position => $row) {
                $creator->highlights()->create([
                    'source' => $row['source'],
                    'source_id' => $row['source_id'],
                    'position' => $position,
                ]);
            }
        });
    }

    /**
     * @param  string[]  $creatorIds
     * @return Collection<string, Collection<int, CreatorHighlight>>
     */
    private function pinnedHighlights(array $creatorIds): Collection
    {
        return CreatorHighlight::query()
            ->whereIn('creator_profile_id', $creatorIds)
            ->orderBy('position')
            ->get()
            ->groupBy('creator_profile_id');
    }

    /**
     * @param  string[]  $creatorIds
     * @param  array<string, int>  $alwaysKeepIds
     * @return Collection<string, Collection<int, array<string, mixed>>>
     */
    private function entryVideos(array $creatorIds, int $perCreator = self::PER_CREATOR, array $alwaysKeepIds = []): Collection
    {
        return Entry::query()
            ->whereIn('creator_profile_id', $creatorIds)
            ->whereIn('status', self::ENTRY_STATUSES)
            ->whereNotNull('video_url')
            ->with(['campaign:id,title', 'platforms:id'])
            ->latest('live_at')
            ->get()
            ->groupBy('creator_profile_id')
            ->map(function (Collection $entries) use ($perCreator, $alwaysKeepIds): Collection {
                $kept = $entries->take($perCreator);
                if ($alwaysKeepIds !== []) {
                    $pinned = $entries->filter(fn (Entry $e): bool => isset($alwaysKeepIds[$e->id]));
                    $kept = $pinned->concat($kept)->unique('id');
                }

                return $kept
                    ->map(fn (Entry $entry) => [
                        'id' => 'entry_'.$entry->id,
                        'source' => CreatorHighlight::SOURCE_ENTRY,
                        'source_id' => $entry->id,
                        'platform' => null,
                        'title' => $entry->campaign?->title ?? $entry->caption,
                        'thumbnail_url' => null,
                        'video_url' => $entry->video_full_url,
                        'embed_url' => null,
                        'share_url' => null,
                        'view_count' => (int) $entry->platforms->sum(fn ($p) => $p->pivot->verified_view_count),
                        'like_count' => 0,
                        'comment_count' => 0,
                        'duration_sec' => $entry->video_duration_sec,
                    ])
                    ->values();
            });
    }

    /**
     * @param  Collection<int, CreatorProfile>  $creators
     * @param  array<string, int>  $alwaysKeepIds
     * @return Collection<string, Collection<int, array<string, mixed>>>
     */
    private function platformVideos(Collection $creators, int $perCreator = self::PER_CREATOR, array $alwaysKeepIds = []): Collection
    {
        // social_account_id → creator_profile_id, so synced videos can be
        // grouped back onto the creator without another join.
        $accountOwners = $creators
            ->flatMap(fn (CreatorProfile $creator) => $creator->user->socialAccounts
                ->mapWithKeys(fn ($account) => [$account->id => $creator->id]))
            ->all();

        if ($accountOwners === []) {
            return collect();
        }

        return CreatorVideo::query()
            ->whereIn('social_account_id', array_keys($accountOwners))
            ->with('platform:id,slug')
            ->orderByDesc('view_count')
            ->get()
            ->groupBy(fn (CreatorVideo $video) => $accountOwners[$video->social_account_id])
            ->map(function (Collection $videos) use ($perCreator, $alwaysKeepIds): Collection {
                $kept = $videos->take($perCreator);
                if ($alwaysKeepIds !== []) {
                    $pinned = $videos->filter(fn (CreatorVideo $v): bool => isset($alwaysKeepIds[$v->id]));
                    $kept = $pinned->concat($kept)->unique('id');
                }

                return $kept
                    ->map(fn (CreatorVideo $video) => [
                        'id' => $video->id,
                        'source' => CreatorHighlight::SOURCE_PLATFORM,
                        'source_id' => $video->id,
                        'platform' => $video->platform?->slug,
                        'title' => $video->title,
                        'thumbnail_url' => $video->thumbnail_url,
                        'video_url' => null,
                        'embed_url' => $this->embedUrl($video),
                        'share_url' => $video->share_url,
                        'view_count' => $video->view_count,
                        'like_count' => $video->like_count,
                        'comment_count' => $video->comment_count,
                        'duration_sec' => $video->duration_sec,
                    ])
                    ->values();
            });
    }

    /**
     * The platform's official embeddable player, or null when the video can't
     * be embedded (stub-mode data, or a missing permalink).
     */
    private function embedUrl(CreatorVideo $video): ?string
    {
        $id = $video->platform_video_id;

        if ($id === null || $id === '' || str_contains($id, '_stub_')) {
            return null;
        }

        return match ($video->platform?->slug) {
            'tiktok' => "https://www.tiktok.com/embed/v2/{$id}",
            'youtube' => "https://www.youtube.com/embed/{$id}",
            'instagram' => $video->share_url
                ? rtrim($video->share_url, '/').'/embed'
                : null,
            default => null,
        };
    }
}
