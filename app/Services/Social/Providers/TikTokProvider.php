<?php

declare(strict_types=1);

namespace App\Services\Social\Providers;

use App\Models\SocialAccount;
use App\Services\Social\Contracts\FetchesVideosById;
use App\Services\Social\DataObjects\ConnectedAccount;
use App\Services\Social\DataObjects\PlatformVideo;
use App\Services\Social\DataObjects\TokenSet;
use App\Services\Social\Exceptions\PlatformConnectionException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class TikTokProvider extends AbstractOAuthProvider implements FetchesVideosById
{
    private const USER_INFO_URL = 'https://open.tiktokapis.com/v2/user/info/';

    private const VIDEO_LIST_URL = 'https://open.tiktokapis.com/v2/video/list/';

    private const VIDEO_QUERY_URL = 'https://open.tiktokapis.com/v2/video/query/';

    private const VIDEO_FIELDS = 'id,title,video_description,cover_image_url,share_url,view_count,like_count,comment_count,create_time,duration';

    /** Most IDs TikTok accepts in one video query. */
    private const VIDEO_QUERY_LIMIT = 20;

    private int $lastCommentCount = 0;

    public function platformSlug(): string
    {
        return 'tiktok';
    }

    protected function clientIdKey(): string
    {
        return 'client_key';
    }

    protected function clientSecretKey(): string
    {
        return 'client_secret';
    }

    protected function clientIdParamName(): string
    {
        return 'client_key';
    }

    protected function scopeSeparator(): string
    {
        return ',';
    }

    protected function extraAuthParams(): array
    {
        return ($this->config['disable_auto_auth'] ?? false)
            ? ['disable_auto_auth' => '1']
            : [];
    }

    public function fetchAccountProfile(TokenSet $tokens): ConnectedAccount
    {
        if ($this->stubMode()) {
            return new ConnectedAccount(
                platformUserId: 'tt_stub_'.substr(md5($tokens->accessToken), 0, 12),
                handle: 'tiktok_creator_stub',
                followerCount: 12500,
                avgViews: 8400,
                totalLikes: 348000,
                postCount: 142,
                engagementRate: 4.2,
                verified: true,
                avatarUrl: 'https://placehold.co/200x200/111827/FFFFFF/png?text=TT',
            );
        }

        // avatar_url comes from user.info.basic; the counts from user.info.stats.
        // Both scopes are already requested at connect time.
        $response = Http::withToken($tokens->accessToken)
            ->get(self::USER_INFO_URL, [
                'fields' => 'open_id,union_id,display_name,avatar_large_url,avatar_url,follower_count,likes_count,video_count',
            ]);

        if ($response->failed()) {
            throw PlatformConnectionException::tokenExchangeFailed('tiktok', $response->body());
        }

        $data = $response->json('data.user', []);

        return new ConnectedAccount(
            platformUserId: (string) ($data['open_id'] ?? ''),
            handle: (string) ($data['display_name'] ?? ''),
            followerCount: (int) ($data['follower_count'] ?? 0),
            avgViews: 0,
            totalLikes: (int) ($data['likes_count'] ?? 0),
            postCount: (int) ($data['video_count'] ?? 0),
            engagementRate: 0.0,
            verified: true,
            avatarUrl: $data['avatar_large_url'] ?? $data['avatar_url'] ?? null,
        );
    }

    /**
     * @return PlatformVideo[]
     */
    public function fetchRecentVideos(SocialAccount $account, int $limit = 12): array
    {
        if ($this->stubMode()) {
            return $this->stubVideos($limit, 'tiktok');
        }

        $response = Http::withToken($account->oauth_token)
            ->post(
                self::VIDEO_LIST_URL.'?fields='.self::VIDEO_FIELDS,
                ['max_count' => min($limit, 20)],
            );

        return $this->parseVideos($response);
    }

    /**
     * TikTok cover URLs expire after 6 hours; querying a video by ID returns a
     * fresh one.
     *
     * @param  list<string>  $platformVideoIds
     * @return PlatformVideo[]
     */
    public function fetchVideosByIds(SocialAccount $account, array $platformVideoIds): array
    {
        if ($this->stubMode()) {
            return [];
        }

        $videos = [];

        foreach (array_chunk($platformVideoIds, self::VIDEO_QUERY_LIMIT) as $ids) {
            $response = Http::withToken($account->oauth_token)
                ->post(self::VIDEO_QUERY_URL.'?fields='.self::VIDEO_FIELDS, [
                    'filters' => ['video_ids' => $ids],
                ]);

            array_push($videos, ...$this->parseVideos($response));
        }

        return $videos;
    }

    /**
     * Failures throw rather than return an empty list: an empty list means the
     * creator has no videos, and the sync would delete the stored ones.
     *
     * @return PlatformVideo[]
     */
    private function parseVideos(Response $response): array
    {
        if ($response->failed() || $response->json('error.code', 'ok') !== 'ok') {
            throw PlatformConnectionException::syncFailed(
                'tiktok',
                (string) $response->json('error.message', "HTTP {$response->status()}"),
            );
        }

        return array_map(
            fn (array $v) => new PlatformVideo(
                platformVideoId: (string) ($v['id'] ?? ''),
                title: ($v['title'] ?? null) ?: ($v['video_description'] ?? null),
                thumbnailUrl: $v['cover_image_url'] ?? null,
                shareUrl: $v['share_url'] ?? null,
                viewCount: (int) ($v['view_count'] ?? 0),
                likeCount: (int) ($v['like_count'] ?? 0),
                commentCount: (int) ($v['comment_count'] ?? 0),
                durationSec: isset($v['duration']) ? (int) $v['duration'] : null,
                postedAt: isset($v['create_time'])
                    ? CarbonImmutable::createFromTimestamp((int) $v['create_time'])
                    : null,
            ),
            $response->json('data.videos') ?? [],
        );
    }

    public function fetchViewCount(SocialAccount $account, string $postedUrl): int
    {
        if ($this->stubMode()) {
            $this->lastCommentCount = random_int(10, 5000);

            return random_int(1000, 250000);
        }

        $videoId = $this->extractVideoId($postedUrl);

        // Failures throw rather than report 0 views: a 0 would be saved as the
        // video's real count.
        if ($videoId === null) {
            throw PlatformConnectionException::syncFailed('tiktok', 'The posted link has no TikTok video ID.');
        }

        $response = Http::withToken($account->oauth_token)
            ->post(self::VIDEO_LIST_URL.'?fields=id,view_count,comment_count', [
                'filters' => ['video_ids' => [$videoId]],
                'max_count' => 1,
            ]);

        if ($response->failed() || $response->json('error.code', 'ok') !== 'ok') {
            throw PlatformConnectionException::syncFailed(
                'tiktok',
                (string) $response->json('error.message', "HTTP {$response->status()}"),
            );
        }

        $video = $response->json('data.videos.0');

        if (! is_array($video) || ! isset($video['view_count'])) {
            throw PlatformConnectionException::syncFailed('tiktok', 'The video was not found on the connected account.');
        }

        $this->lastCommentCount = (int) ($video['comment_count'] ?? 0);

        return (int) $video['view_count'];
    }

    public function getLastCommentCount(): int
    {
        return $this->lastCommentCount;
    }

    public function fetchFollowerCount(SocialAccount $account): int
    {
        if ($this->stubMode()) {
            return $account->follower_count + random_int(0, 250);
        }

        $response = Http::withToken($account->oauth_token)
            ->get(self::USER_INFO_URL, ['fields' => 'follower_count']);

        if ($response->failed()) {
            return $account->follower_count;
        }

        return (int) ($response->json('data.user.follower_count') ?? $account->follower_count);
    }

    private function extractVideoId(string $url): ?string
    {
        // https://www.tiktok.com/@handle/video/1234567890
        if (preg_match('#/video/(\d+)#', $url, $m)) {
            return $m[1];
        }

        return null;
    }
}
