<?php

declare(strict_types=1);

use App\Models\Entry;
use App\Models\Platform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeStripe;
use Tests\Support\SystemFlow as Flow;

uses(RefreshDatabase::class);

beforeEach(function () {
    Flow::boot($this);
    config(['social_oauth.enabled_platforms' => ['tiktok']]);
});
afterEach(fn () => FakeStripe::uninstall());

it('offers only tiktok when tiktok is the only enabled platform', function () {
    expect(Platform::available()->pluck('slug')->all())->toBe(['tiktok']);

    config(['social_oauth.enabled_platforms' => ['tiktok', 'youtube']]);

    expect(Platform::available()->pluck('slug')->all())->toBe(['tiktok', 'youtube', 'youtube-shorts']);
});

it('lists only tiktok on the brand campaign form', function () {
    $this->actingAs(Flow::brand())
        ->get(route('campaigns.brand.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('platforms', 1)
            ->where('platforms.0.slug', 'tiktok'));
});

it('refuses a new campaign that targets a platform that is switched off', function () {
    $brand = Flow::brand();

    $this->actingAs($brand)
        ->post(route('campaigns.brand.store'), Flow::payload('ripple', [
            'platform_ids' => [Flow::platform('tiktok')->id, Flow::platform('youtube')->id],
        ]))
        ->assertSessionHasErrors('platform_ids.1');

    Flow::createCampaign($brand, Flow::payload('ripple', [
        'platform_ids' => [Flow::platform('tiktok')->id],
    ]));
});

it('shows and accepts only tiktok on an older campaign that also allowed youtube', function () {
    config(['social_oauth.enabled_platforms' => ['tiktok', 'instagram', 'youtube']]);
    $campaign = Flow::launch(Flow::brand(), 'ripple', [
        'platform_ids' => [Flow::platform('tiktok')->id, Flow::platform('youtube')->id],
    ]);
    config(['social_oauth.enabled_platforms' => ['tiktok']]);

    $creator = Flow::creator();
    Flow::connectSocial($creator);

    $this->actingAs($creator->user)
        ->get(route('entries.creator.create', $campaign))
        ->assertInertia(fn (Assert $page) => $page
            ->has('platforms', 1)
            ->where('platforms.0.slug', 'tiktok'));

    $this->actingAs($creator->user)
        ->post(route('entries.creator.store', $campaign), Flow::entryPayload($campaign, [
            'platform_ids' => [Flow::platform('youtube')->id],
        ]))
        ->assertSessionHasErrors(['platform_ids' => 'Choose only platforms this campaign accepts.']);
    expect(Entry::count())->toBe(0);

    $entry = Flow::submitEntry($creator, $campaign, ['platform_ids' => [Flow::platform('tiktok')->id]]);
    expect($entry->platforms()->pluck('slug')->all())->toBe(['tiktok']);
});
