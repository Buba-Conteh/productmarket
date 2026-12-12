<?php

declare(strict_types=1);

namespace App\Services\Creators;

use App\Models\CreatorProfile;
use App\Models\Entry;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Builds the creator proof payload (avatar, country, bio, niches, verified
 * social reach, completed entries, and playable featured videos) shown on
 * brand review surfaces (Pitch applications & product shipping requests).
 */
final readonly class CreatorProofPresenter
{
    public function __construct(
        private FeaturedVideoService $featuredVideos,
    ) {}

    /**
     * Present a batch of creator profiles keyed by creator_profile_id.
     *
     * @param  iterable<CreatorProfile>  $creators
     * @return array<string, array<string, mixed>>
     */
    public function forCreators(iterable $creators): array
    {
        // Eloquent collection, so loadMissing() below is available.
        $collection = EloquentCollection::make($creators)
            ->filter(fn ($c) => $c instanceof CreatorProfile)
            ->unique('id')
            ->values();

        if ($collection->isEmpty()) {
            return [];
        }

        // Load only the relations needed for creator proof (never private emails/tokens).
        $collection->loadMissing([
            'user:id,name,avatar,country',
            'niches:id,name',
            'user.socialAccounts.platform:id,name,slug',
        ]);

        $videos = $this->featuredVideos->forCreators($collection);
        $completedCounts = $this->completedEntryCounts($collection->pluck('id')->all());

        return $collection
            ->mapWithKeys(fn (CreatorProfile $creator): array => [
                $creator->id => $this->format(
                    $creator,
                    $videos[$creator->id] ?? [],
                    $completedCounts->get($creator->id, 0),
                ),
            ])
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $videos
     * @return array<string, mixed>
     */
    private function format(CreatorProfile $creator, array $videos, int $completedEntries): array
    {
        $accounts = $creator->user?->socialAccounts ?? collect();
        $totalFollowers = (int) $accounts->sum('follower_count');

        return [
            'id' => $creator->id,
            'display_name' => $creator->display_name,
            'avatar' => $creator->user?->avatar,
            'country' => $creator->user?->country,
            'bio' => $creator->bio,
            'niches' => $creator->niches
                ->map(fn ($n) => ['id' => $n->id, 'name' => $n->name])
                ->values()
                ->all(),
            'social_accounts' => $accounts
                ->map(fn ($account) => [
                    'id' => $account->id,
                    'handle' => $account->handle,
                    'follower_count' => (int) ($account->follower_count ?? 0),
                    'platform' => $account->platform ? [
                        'id' => $account->platform->id,
                        'name' => $account->platform->name,
                        'slug' => $account->platform->slug,
                    ] : null,
                ])
                ->values()
                ->all(),
            'total_followers' => $totalFollowers,
            'completed_entries' => $completedEntries,
            'featured_videos' => array_slice($videos, 0, 4),
        ];
    }

    /**
     * @param  string[]  $creatorIds
     * @return Collection<string, int>
     */
    private function completedEntryCounts(array $creatorIds): Collection
    {
        return Entry::query()
            ->whereIn('creator_profile_id', $creatorIds)
            ->whereIn('status', ['approved', 'live', 'won'])
            ->selectRaw('creator_profile_id, count(*) as total')
            ->groupBy('creator_profile_id')
            ->pluck('total', 'creator_profile_id')
            ->map(fn ($v) => (int) $v);
    }
}
