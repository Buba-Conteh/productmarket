<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateHighlightsRequest;
use App\Models\CreatorHighlight;
use App\Services\Creators\FeaturedVideoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lets creators choose and order up to 6 default highlight videos that lead
 * their featured reel across brand applications, shipping requests, the
 * creator directory, and their public profile.
 */
final class HighlightsController extends Controller
{
    public function __construct(
        private readonly FeaturedVideoService $featuredVideos,
    ) {}

    public function edit(Request $request): Response
    {
        $creator = $request->user()->creatorProfile;
        abort_unless($creator !== null, 403);

        $library = $this->featuredVideos->libraryForCreator($creator);

        return Inertia::render('settings/highlights', [
            'videos' => $library['videos'],
            'selected' => $library['selected'],
            'hasTikTokConnected' => $library['hasTikTokConnected'],
            'tiktokHandle' => $library['tiktokHandle'],
            'maxHighlights' => CreatorHighlight::MAX_HIGHLIGHTS,
            'profileUrl' => "/creators/{$creator->id}",
        ]);
    }

    public function update(UpdateHighlightsRequest $request): RedirectResponse
    {
        $creator = $request->user()->creatorProfile;
        abort_unless($creator !== null, 403);

        /** @var list<array{source: string, source_id: string}> $items */
        $items = $request->validated('highlights', []);

        $this->featuredVideos->syncHighlights($creator, $items);

        $count = $creator->highlights()->count();

        return back()->with(
            'success',
            $count > 0
                ? "Saved {$count} default ".($count === 1 ? 'highlight' : 'highlights').'. Brands will see these first.'
                : 'Reset to automatic highlights — your top videos will be shown automatically.',
        );
    }
}
