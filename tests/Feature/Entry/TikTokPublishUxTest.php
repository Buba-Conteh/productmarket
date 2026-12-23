<?php

declare(strict_types=1);

use App\Jobs\PublishToTikTokJob;
use App\Jobs\ResolveTikTokPostJob;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Industry;
use App\Models\Platform;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Social\TikTokPublishRecorder;
use App\Support\FileUploader;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    config(['social_oauth.tiktok.posting_stub_mode' => true]);
    Queue::fake();
});

/**
 * @return array{user: User, entry: Entry}
 */
function tiktokPostableEntry(?int $durationSec = 30): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('creator');

    $creator = CreatorProfile::create([
        'user_id' => $user->id,
        'display_name' => 'TikTok Creator',
        'stripe_connect_status' => 'pending',
        'total_earned' => 0,
        'pending_earnings' => 0,
        'onboarding_completed_at' => now(),
    ]);

    $platform = Platform::firstOrCreate(
        ['slug' => 'tiktok'],
        ['name' => 'TikTok', 'is_active' => true, 'sort_order' => 1],
    );

    SocialAccount::create([
        'user_id' => $user->id,
        'platform_id' => $platform->id,
        'handle' => '@tiktok_creator',
        'platform_user_id' => 'tt_1',
        'oauth_token' => 'token',
        'scopes' => ['user.info.basic', 'video.publish'],
        'follower_count' => 1000,
        'verified' => true,
    ]);

    $brandUser = User::factory()->create(['email_verified_at' => now()]);
    $brandUser->assignRole('brand');

    $industry = Industry::firstOrCreate(
        ['slug' => 'retail'],
        ['name' => 'Retail', 'is_active' => true, 'sort_order' => 1],
    );

    $brand = BrandProfile::create([
        'user_id' => $brandUser->id,
        'company_name' => 'TikTok Co',
        'industry_id' => $industry->id,
        'onboarding_completed_at' => now(),
    ]);

    $campaign = Campaign::create([
        'brand_profile_id' => $brand->id,
        'type' => 'contest',
        'title' => 'TikTok Campaign',
        'brief' => '<p>Brief</p>',
        'requirements' => [],
        'required_hashtags' => [],
        'target_regions' => [],
        'inspiration_links' => [],
        'platform_fee_pct' => 15,
        'status' => 'active',
        'published_at' => now(),
    ]);

    $entry = Entry::create([
        'campaign_id' => $campaign->id,
        'creator_profile_id' => $creator->id,
        'type' => 'contest',
        'status' => 'approved',
        'video_url' => 'entries/videos/test.mp4',
        'video_duration_sec' => $durationSec,
        'tags' => [],
    ]);

    $entry->platforms()->attach($platform->id);

    return ['user' => $user, 'entry' => $entry];
}

function validTikTokPost(array $overrides = []): array
{
    return [
        'caption' => 'My video',
        'privacy_level' => 'PUBLIC_TO_EVERYONE',
        'music_consent' => true,
        ...$overrides,
    ];
}

it('returns the creator posting settings for the post form', function () {
    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry(45);

    $this->actingAs($user)
        ->getJson("/entries/{$entry->id}/publish/tiktok/creator-info")
        ->assertOk()
        ->assertJsonPath('username', 'tiktok_creator')
        ->assertJsonPath('video_duration_sec', 45)
        ->assertJsonStructure([
            'nickname',
            'avatar_url',
            'privacy_level_options',
            'comment_disabled',
            'duet_disabled',
            'stitch_disabled',
            'max_video_post_duration_sec',
        ]);
});

it('queries TikTok creator info with a JSON object body', function () {
    config(['social_oauth.tiktok.posting_stub_mode' => false]);
    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry();

    Http::fake([
        'open.tiktokapis.com/v2/post/publish/creator_info/query/*' => Http::response([
            'data' => [
                'creator_nickname' => 'Real Creator',
                'creator_username' => 'real_creator',
                'privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'SELF_ONLY'],
                'max_video_post_duration_sec' => 300,
            ],
            'error' => ['code' => 'ok', 'message' => ''],
        ]),
    ]);

    $this->actingAs($user)
        ->getJson("/entries/{$entry->id}/publish/tiktok/creator-info")
        ->assertOk()
        ->assertJsonPath('username', 'real_creator')
        ->assertJsonPath('privacy_level_options', ['PUBLIC_TO_EVERYONE', 'SELF_ONLY']);

    Http::assertSent(fn ($request) => $request->body() === '{}'
        && str_contains($request->header('Content-Type')[0] ?? '', 'charset=UTF-8'));
});

it('asks the creator to reconnect when TikTok has not granted posting', function () {
    config(['social_oauth.tiktok.posting_stub_mode' => false]);
    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry();

    Http::fake([
        'open.tiktokapis.com/*' => Http::response([
            'data' => [],
            'error' => ['code' => 'scope_not_authorized', 'message' => 'scope missing'],
        ], 401),
    ]);

    $this->actingAs($user)
        ->getJson("/entries/{$entry->id}/publish/tiktok/creator-info")
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message) => str_contains($message, 'reconnect your TikTok account'));
});

it('does not expose creator info to someone who does not own the entry', function () {
    ['entry' => $entry] = tiktokPostableEntry();
    ['user' => $other] = tiktokPostableEntry();

    $this->actingAs($other)
        ->getJson("/entries/{$entry->id}/publish/tiktok/creator-info")
        ->assertForbidden();
});

it('requires the creator to choose a privacy level', function () {
    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry();

    $payload = validTikTokPost();
    unset($payload['privacy_level']);

    $this->actingAs($user)
        ->postJson("/entries/{$entry->id}/publish/tiktok", $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('privacy_level');

    Queue::assertNothingPushed();
});

it('rejects a privacy level the creator account does not offer', function () {
    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry();

    $this->actingAs($user)
        ->postJson("/entries/{$entry->id}/publish/tiktok", validTikTokPost([
            'privacy_level' => 'FOLLOWER_OF_CREATOR',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('privacy_level');
});

it('requires the music usage confirmation', function () {
    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry();

    $payload = validTikTokPost();
    unset($payload['music_consent']);

    $this->actingAs($user)
        ->postJson("/entries/{$entry->id}/publish/tiktok", $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('music_consent');
});

it('does not allow branded content to be posted privately', function () {
    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry();

    $this->actingAs($user)
        ->postJson("/entries/{$entry->id}/publish/tiktok", validTikTokPost([
            'privacy_level' => 'SELF_ONLY',
            'brand_content_toggle' => true,
        ]))
        ->assertUnprocessable();

    Queue::assertNothingPushed();
});

it('blocks videos longer than the creator is allowed to post', function () {
    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry(durationSec: 601);

    $this->actingAs($user)
        ->postJson("/entries/{$entry->id}/publish/tiktok", validTikTokPost())
        ->assertUnprocessable();

    Queue::assertNothingPushed();
});

it('queues a post that satisfies every requirement', function () {
    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry();

    $this->actingAs($user)
        ->postJson("/entries/{$entry->id}/publish/tiktok", validTikTokPost())
        ->assertOk()
        ->assertJsonPath('publish_status', 'pending');

    Queue::assertPushed(PublishToTikTokJob::class);
});

/**
 * An entry whose post has been handed to TikTok, run against the real
 * status endpoint (faked) with the video upload itself faked too.
 *
 * @return array{entry: Entry, account: SocialAccount, platform: Platform}
 */
function pendingTikTokPost(string $type = 'contest'): array
{
    config(['social_oauth.tiktok.posting_stub_mode' => false]);
    Storage::fake(FileUploader::disk());
    Storage::disk(FileUploader::disk())->put('entries/videos/test.mp4', 'fake-video-bytes');
    Sleep::fake();

    ['user' => $user, 'entry' => $entry] = tiktokPostableEntry();
    $entry->update(['type' => $type]);
    $platform = Platform::where('slug', 'tiktok')->firstOrFail();

    $entry->platforms()->updateExistingPivot($platform->id, [
        'tiktok_publish_id' => 'pub_1',
        'publish_status' => 'pending',
    ]);

    return [
        'entry' => $entry,
        'account' => $user->socialAccounts()->firstOrFail(),
        'platform' => $platform,
    ];
}

function tiktokStatus(string $status, array $postIds = [], ?string $failReason = null): array
{
    return [
        'data' => array_filter([
            'status' => $status,
            'publicaly_available_post_id' => $postIds,
            'fail_reason' => $failReason,
        ], fn ($v) => $v !== null),
        'error' => ['code' => 'ok', 'message' => ''],
    ];
}

function runTikTokPublishJob(array $post): void
{
    app()->call([
        new PublishToTikTokJob($post['entry']->id, $post['account']->id, 'pub_1', 'https://upload.tiktok.test/video', $post['platform']->id),
        'handle',
    ]);
}

function runTikTokResolveJob(array $post, int $attempt = 1): void
{
    app()->call([
        new ResolveTikTokPostJob($post['entry']->id, $post['account']->id, 'pub_1', $post['platform']->id, $attempt),
        'handle',
    ]);
}

function tiktokPivot(array $post): object
{
    return $post['entry']->platforms()->where('platform_id', $post['platform']->id)->firstOrFail()->pivot;
}

it('marks a post published when TikTok completes it without a public video id', function () {
    $post = pendingTikTokPost();

    Http::fake([
        'upload.tiktok.test/*' => Http::response(),
        'open.tiktokapis.com/*' => Http::response(tiktokStatus('PUBLISH_COMPLETE')),
    ]);

    runTikTokPublishJob($post);

    expect(tiktokPivot($post)->publish_status)->toBe('published')
        ->and($post['entry']->fresh()->status)->toBe('live');

    Queue::assertPushed(ResolveTikTokPostJob::class);
});

it('stores the post link when TikTok reports a public video id', function () {
    $post = pendingTikTokPost();

    Http::fake([
        'upload.tiktok.test/*' => Http::response(),
        'open.tiktokapis.com/*' => Http::response(tiktokStatus('PUBLISH_COMPLETE', ['7300000000000000001'])),
    ]);

    runTikTokPublishJob($post);

    expect(tiktokPivot($post)->publish_status)->toBe('published')
        ->and(tiktokPivot($post)->posted_url)->toBe('https://www.tiktok.com/@tiktok_creator/video/7300000000000000001')
        ->and($post['entry']->fresh()->status)->toBe('live');

    Queue::assertNotPushed(ResolveTikTokPostJob::class);
});

it('does not treat a failed status check as a failed post', function () {
    $post = pendingTikTokPost();

    Http::fake([
        'upload.tiktok.test/*' => Http::response(),
        'open.tiktokapis.com/*' => Http::sequence()
            ->push(['error' => ['code' => 'internal_error', 'message' => 'oops']], 500)
            ->push(tiktokStatus('PROCESSING_DOWNLOAD'))
            ->push(tiktokStatus('PUBLISH_COMPLETE')),
    ]);

    runTikTokPublishJob($post);

    expect(tiktokPivot($post)->publish_status)->toBe('published');
});

it('marks the post failed when TikTok says publishing failed', function () {
    $post = pendingTikTokPost();

    Http::fake([
        'upload.tiktok.test/*' => Http::response(),
        'open.tiktokapis.com/*' => Http::response(tiktokStatus('FAILED', failReason: 'video_pull_failed')),
    ]);

    runTikTokPublishJob($post);

    expect(tiktokPivot($post)->publish_status)->toBe('failed')
        ->and($post['entry']->fresh()->status)->toBe('approved');
});

it('does not move a pitch entry live without a post link', function () {
    $post = pendingTikTokPost('pitch');

    Http::fake([
        'upload.tiktok.test/*' => Http::response(),
        'open.tiktokapis.com/*' => Http::response(tiktokStatus('PUBLISH_COMPLETE')),
    ]);

    runTikTokPublishJob($post);

    expect(tiktokPivot($post)->publish_status)->toBe('published')
        ->and($post['entry']->fresh()->status)->toBe('approved');
});

it('fills in the post link once a follow-up check finds it', function () {
    $post = pendingTikTokPost();
    $post['entry']->platforms()->updateExistingPivot($post['platform']->id, ['publish_status' => 'published']);

    Http::fake(['open.tiktokapis.com/*' => Http::response(tiktokStatus('PUBLISH_COMPLETE', ['7300000000000000002']))]);

    runTikTokResolveJob($post);

    expect(tiktokPivot($post)->posted_url)->toBe('https://www.tiktok.com/@tiktok_creator/video/7300000000000000002')
        ->and($post['entry']->fresh()->status)->toBe('live');

    Queue::assertNotPushed(ResolveTikTokPostJob::class);
});

it('keeps following up while TikTok gives no answer', function () {
    $post = pendingTikTokPost();
    $post['entry']->platforms()->updateExistingPivot($post['platform']->id, ['publish_status' => 'processing']);

    Http::fake(['open.tiktokapis.com/*' => Http::response(['error' => ['code' => 'internal_error']], 500)]);

    runTikTokResolveJob($post);

    expect(tiktokPivot($post)->publish_status)->toBe('processing');
    Queue::assertPushed(ResolveTikTokPostJob::class, fn ($job) => $job->attempt === 2);
});

it('stops following up a published post without failing it', function () {
    $post = pendingTikTokPost();
    $post['entry']->platforms()->updateExistingPivot($post['platform']->id, ['publish_status' => 'published']);

    Http::fake(['open.tiktokapis.com/*' => Http::response(tiktokStatus('PUBLISH_COMPLETE'))]);

    runTikTokResolveJob($post, ResolveTikTokPostJob::maxAttempts());

    expect(tiktokPivot($post)->publish_status)->toBe('published');
    Queue::assertNotPushed(ResolveTikTokPostJob::class);
});

it('hands a post still processing after the short poll to the follow-up job', function () {
    $post = pendingTikTokPost();

    Http::fake([
        'upload.tiktok.test/*' => Http::response(),
        'open.tiktokapis.com/*' => Http::response(tiktokStatus('PROCESSING_DOWNLOAD')),
    ]);

    runTikTokPublishJob($post);

    expect(tiktokPivot($post)->publish_status)->toBe('processing');
    Queue::assertPushed(ResolveTikTokPostJob::class, fn ($job) => $job->attempt === 1);
});

it('follows up a post that crashed after reaching TikTok instead of leaving it spinning', function () {
    $post = pendingTikTokPost();
    $post['entry']->platforms()->updateExistingPivot($post['platform']->id, ['publish_status' => 'processing']);

    (new PublishToTikTokJob($post['entry']->id, $post['account']->id, 'pub_1', 'https://upload.tiktok.test/video', $post['platform']->id))
        ->failed(new RuntimeException('Job timed out'));

    expect(tiktokPivot($post)->publish_status)->toBe('processing');
    Queue::assertPushed(ResolveTikTokPostJob::class);
});

it('marks a post failed when the job crashed before the upload finished', function () {
    $post = pendingTikTokPost();

    (new PublishToTikTokJob($post['entry']->id, $post['account']->id, 'pub_1', 'https://upload.tiktok.test/video', $post['platform']->id))
        ->failed(new RuntimeException('Job timed out'));

    expect(tiktokPivot($post)->publish_status)->toBe('failed');
    Queue::assertNotPushed(ResolveTikTokPostJob::class);
});

it('keeps checking when the token refresh hits a network error', function () {
    $post = pendingTikTokPost();
    $post['account']->update(['token_expires_at' => now()->subMinute(), 'oauth_refresh_token' => 'refresh']);
    $post['entry']->platforms()->updateExistingPivot($post['platform']->id, ['publish_status' => 'processing']);

    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/*' => fn () => throw new ConnectionException('timeout'),
        'open.tiktokapis.com/*' => Http::response(tiktokStatus('PROCESSING_DOWNLOAD')),
    ]);

    runTikTokResolveJob($post);

    expect(tiktokPivot($post)->publish_status)->toBe('processing');
    Queue::assertPushed(ResolveTikTokPostJob::class, fn ($job) => $job->attempt === 2);
});

it('moves a pitch entry live once a follow-up finds the post link', function () {
    $post = pendingTikTokPost('pitch');
    $post['entry']->platforms()->updateExistingPivot($post['platform']->id, ['publish_status' => 'published']);

    Http::fake(['open.tiktokapis.com/*' => Http::response(tiktokStatus('PUBLISH_COMPLETE', ['7300000000000000003']))]);

    runTikTokResolveJob($post);

    expect($post['entry']->fresh()->status)->toBe('live')
        ->and(tiktokPivot($post)->posted_url)->toBe('https://www.tiktok.com/@tiktok_creator/video/7300000000000000003');
});

it('marks a processing post failed when the follow-up runs out of attempts', function () {
    $post = pendingTikTokPost();
    $post['entry']->platforms()->updateExistingPivot($post['platform']->id, ['publish_status' => 'processing']);

    Http::fake(['open.tiktokapis.com/*' => Http::response(tiktokStatus('PROCESSING_DOWNLOAD'))]);

    runTikTokResolveJob($post, ResolveTikTokPostJob::maxAttempts());

    expect(tiktokPivot($post)->publish_status)->toBe('failed');
    Queue::assertNotPushed(ResolveTikTokPostJob::class);
});

it('fails a processing post but never a published one when TikTok reports FAILED', function (string $before, string $after) {
    $post = pendingTikTokPost();
    $post['entry']->platforms()->updateExistingPivot($post['platform']->id, ['publish_status' => $before]);

    Http::fake(['open.tiktokapis.com/*' => Http::response(tiktokStatus('FAILED', failReason: 'internal'))]);

    runTikTokResolveJob($post);

    expect(tiktokPivot($post)->publish_status)->toBe($after);
})->with([
    'processing' => ['processing', 'failed'],
    'published' => ['published', 'published'],
]);

it('ignores a follow-up for a superseded post or one that already has a link', function (array $pivot) {
    $post = pendingTikTokPost();
    $post['entry']->platforms()->updateExistingPivot($post['platform']->id, ['publish_status' => 'processing', ...$pivot]);

    Http::fake();

    runTikTokResolveJob($post);

    Http::assertNothingSent();
    Queue::assertNotPushed(ResolveTikTokPostJob::class);
})->with([
    'superseded' => [['tiktok_publish_id' => 'pub_2']],
    'already linked' => [['posted_url' => 'https://www.tiktok.com/@tiktok_creator/video/1']],
]);

it('keeps a post published when moving the entry live fails', function () {
    $post = pendingTikTokPost('pitch');
    // markLive refuses: the campaign was cancelled and has no escrow left to pay the bid.
    $post['entry']->pitchDetails()->create(['proposed_bid' => 100, 'accepted_bid' => 100]);
    $post['entry']->campaign->update(['status' => 'cancelled']);

    app(TikTokPublishRecorder::class)->recordPublished($post['entry'], $post['account'], $post['platform']->id, '7300000000000000004');

    expect(tiktokPivot($post)->publish_status)->toBe('published')
        ->and(tiktokPivot($post)->posted_url)->toBe('https://www.tiktok.com/@tiktok_creator/video/7300000000000000004')
        ->and($post['entry']->fresh()->status)->toBe('approved');
});

it('ignores an empty video id from TikTok', function () {
    $post = pendingTikTokPost();

    Http::fake([
        'upload.tiktok.test/*' => Http::response(),
        'open.tiktokapis.com/*' => Http::response(tiktokStatus('PUBLISH_COMPLETE', [''])),
    ]);

    runTikTokPublishJob($post);

    expect(tiktokPivot($post)->posted_url)->toBeNull();
    Queue::assertPushed(ResolveTikTokPostJob::class);
});
