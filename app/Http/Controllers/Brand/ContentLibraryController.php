<?php

declare(strict_types=1);

namespace App\Http\Controllers\Brand;

use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Services\ContentLibraryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class ContentLibraryController extends Controller
{
    /**
     * Every video the brand owns, across all campaigns.
     */
    public function index(Request $request, ContentLibraryService $library): Response
    {
        $brand = $request->user()->brandProfile;
        abort_unless($brand !== null, 403);

        $campaignId = $request->query('campaign');
        $campaignId = is_string($campaignId) && $campaignId !== '' ? $campaignId : null;

        return Inertia::render('brand/content-library/index', [
            'videos' => $library->ownedEntries($brand, $campaignId),
            'campaigns' => $library->campaignsWithOwnedVideos($brand),
            'filters' => ['campaign' => $campaignId],
        ]);
    }

    /**
     * Download the original video file for an owned entry.
     */
    public function download(Request $request, Entry $entry, ContentLibraryService $library): HttpResponse
    {
        $brand = $request->user()->brandProfile;

        abort_unless(
            $brand !== null && $library->brandOwns($brand, $entry->loadMissing(['campaign', 'creator'])),
            403,
            'You can only download videos you own.'
        );

        return $library->downloadResponse($entry);
    }
}
