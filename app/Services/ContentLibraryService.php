<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BrandProfile;
use App\Models\Entry;
use App\Support\FileUploader;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Videos a brand owns: entries where the creator accepted ad usage rights and
 * the deal completed (payout created). The brand may download them and use
 * them as organic posts or paid ads.
 */
final readonly class ContentLibraryService
{
    /**
     * @return LengthAwarePaginator<int, Entry>
     */
    public function ownedEntries(BrandProfile $brand, ?string $campaignId = null, int $perPage = 24): LengthAwarePaginator
    {
        return Entry::query()
            ->whereNotNull('rights_transferred_at')
            ->whereNotNull('video_url')
            ->whereHas('campaign', fn ($q) => $q->where('brand_profile_id', $brand->id))
            ->when($campaignId, fn ($q) => $q->where('campaign_id', $campaignId))
            ->with([
                'campaign:id,title,type,brand_profile_id',
                'creator:id,display_name',
            ])
            ->latest('rights_transferred_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Campaigns that have at least one owned video — for the library filter.
     *
     * @return array<int, array{id: string, title: string}>
     */
    public function campaignsWithOwnedVideos(BrandProfile $brand): array
    {
        return $brand->campaigns()
            ->whereHas('entries', fn ($q) => $q
                ->whereNotNull('rights_transferred_at')
                ->whereNotNull('video_url'))
            ->orderBy('title')
            ->get(['id', 'title'])
            ->map(fn ($c) => ['id' => $c->id, 'title' => $c->title])
            ->all();
    }

    public function brandOwns(BrandProfile $brand, Entry $entry): bool
    {
        return $entry->isOwnedByBrand()
            && $entry->video_url !== null
            && $entry->campaign?->brand_profile_id === $brand->id;
    }

    /**
     * Stream the original file (local disk) or redirect to a short-lived
     * signed URL that forces a download (bucket disks).
     */
    public function downloadResponse(Entry $entry): Response
    {
        $disk = Storage::disk(FileUploader::disk());
        $path = (string) $entry->video_url;

        abort_unless($disk->exists($path), 404, 'The video file could not be found.');

        $filename = $this->downloadName($entry);

        if (config('filesystems.disks.'.FileUploader::disk().'.driver') === 's3') {
            return redirect()->away($disk->temporaryUrl($path, now()->addMinutes(10), [
                'ResponseContentDisposition' => 'attachment; filename="'.$filename.'"',
            ]));
        }

        return $disk->download($path, $filename);
    }

    private function downloadName(Entry $entry): string
    {
        $extension = pathinfo((string) $entry->video_url, PATHINFO_EXTENSION) ?: 'mp4';
        $campaign = Str::slug((string) $entry->campaign?->title) ?: 'campaign';
        $creator = Str::slug((string) $entry->creator?->display_name) ?: 'creator';

        return "{$campaign}-{$creator}-".Str::lower(substr($entry->id, -6)).".{$extension}";
    }
}
