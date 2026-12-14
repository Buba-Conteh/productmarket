<?php

declare(strict_types=1);

namespace App\Http\Controllers\Entry;

use App\Http\Controllers\Controller;
use App\Http\Requests\Entry\StoreEntryRequest;
use App\Models\Campaign;
use App\Models\CampaignInvitation;
use App\Models\ContentType;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\Platform;
use App\Services\CreatorWalletService;
use App\Services\EntryService;
use App\Support\DirectUpload;
use App\Support\FileUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class CreatorEntryController extends Controller
{
    public function __construct(
        private readonly EntryService $entryService,
    ) {}

    /**
     * Creator's entries list (my entries).
     */
    public function index(Request $request, CreatorWalletService $wallet): Response
    {
        $creator = $request->user()->creatorProfile;
        $status = $request->query('status', 'all');

        $entries = $this->entryService->creatorEntries($creator, $status);

        $statusCounts = $creator->entries()
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $reach = DB::table('entry_platforms')
            ->join('entries', 'entries.id', '=', 'entry_platforms.entry_id')
            ->where('entries.creator_profile_id', $creator->id)
            ->selectRaw('coalesce(sum(entry_platforms.verified_view_count), 0) as views')
            ->selectRaw('coalesce(sum(entry_platforms.comment_count), 0) as comments')
            ->first();

        $walletSummary = $wallet->summary($creator);

        return Inertia::render('entries/creator/index', [
            'entries' => $entries,
            'filters' => ['status' => $status],
            'counts' => [
                'all' => array_sum($statusCounts),
                'draft' => $statusCounts['draft'] ?? 0,
                'pending_review' => $statusCounts['pending_review'] ?? 0,
                'approved' => $statusCounts['approved'] ?? 0,
                'live' => $statusCounts['live'] ?? 0,
                'rejected' => $statusCounts['rejected'] ?? 0,
            ],
            'summary' => [
                'total_views' => (int) ($reach->views ?? 0),
                'total_comments' => (int) ($reach->comments ?? 0),
                'total_earned' => $walletSummary->contentEarned,
                'pending_earnings' => $walletSummary->pending,
            ],
            'invitations' => $this->pendingInvitations($creator),
        ]);
    }

    /**
     * Live-campaign invitations this creator has not yet responded to.
     *
     * @return array<int, array<string, mixed>>
     */
    private function pendingInvitations(CreatorProfile $creator): array
    {
        return $creator->invitations()
            ->where('campaign_invitations.status', CampaignInvitation::STATUS_PENDING)
            ->whereHas('campaign', fn ($q) => $q->where('status', 'active'))
            ->with(['campaign.brand:id,company_name,logo'])
            ->latest()
            ->get()
            ->map(fn (CampaignInvitation $invitation) => [
                'id' => $invitation->id,
                'message' => $invitation->message,
                'created_at' => $invitation->created_at?->toIso8601String(),
                'campaign' => [
                    'id' => $invitation->campaign->id,
                    'title' => $invitation->campaign->title,
                    'type' => $invitation->campaign->type,
                    'deadline' => $invitation->campaign->deadline?->toIso8601String(),
                    'brand_name' => $invitation->campaign->brand?->company_name,
                ],
            ])
            ->all();
    }

    /**
     * Entry submission wizard — create form.
     */
    public function create(Request $request, Campaign $campaign): Response|RedirectResponse
    {
        $creator = $request->user()->creatorProfile;

        // Check for existing draft
        $existingEntry = Entry::where('campaign_id', $campaign->id)
            ->where('creator_profile_id', $creator->id)
            ->first();

        if ($existingEntry && $existingEntry->status !== 'draft') {
            return redirect()->route('entries.creator.show', $existingEntry)
                ->with('error', 'You already have an entry for this campaign.');
        }

        $campaign->load([
            'brand',
            'platforms',
            'contentTypes',
            'contestDetails',
            'rippleDetails',
            'pitchDetails',
        ]);

        return Inertia::render('entries/creator/submit', [
            'campaign' => $campaign,
            'entry' => $existingEntry,
            'platforms' => Platform::where('is_active', true)->orderBy('sort_order')->get(),
            'contentTypes' => ContentType::where('is_active', true)->orderBy('sort_order')->get(),
            'upload' => [
                'direct' => DirectUpload::supported(),
                'maxBytes' => DirectUpload::maxBytes(),
            ],
        ]);
    }

    /**
     * Store/submit an entry.
     */
    public function store(StoreEntryRequest $request, Campaign $campaign): RedirectResponse
    {
        $creator = $request->user()->creatorProfile;
        $data = $request->validated();

        $existingEntry = Entry::where('campaign_id', $campaign->id)
            ->where('creator_profile_id', $creator->id)
            ->first();

        // As on the wizard page: a submitted entry is never submitted again.
        if ($existingEntry && $existingEntry->status !== 'draft') {
            return redirect()->route('entries.creator.show', $existingEntry)
                ->with('error', 'You already have an entry for this campaign.');
        }

        // Checked before the upload is stored, so a refused submission
        // leaves no file behind.
        $this->entryService->validateCanSubmit($creator, $campaign);

        abort_unless(
            $request->boolean('save_draft') || $request->boolean('requirements_acknowledged'),
            422,
            'You must acknowledge all requirements before submitting.'
        );

        $data['video_url'] = $this->resolveVideoPath($request, $existingEntry?->video_url);

        if (! $request->boolean('save_draft') && empty($data['video_url'])) {
            return back()->withErrors(['video' => 'A video is required to submit your entry.']);
        }

        if ($request->boolean('save_draft')) {
            $this->entryService->saveDraft($creator, $campaign, $data);

            return redirect()
                ->route('entries.creator.create', $campaign)
                ->with('success', 'Draft saved.');
        }

        $entry = $this->entryService->submit($creator, $campaign, $data);

        return redirect()
            ->route('entries.creator.show', $entry)
            ->with('success', 'Entry submitted for review!');
    }

    /**
     * Show an entry detail page for the creator.
     */
    public function show(Request $request, Entry $entry): Response
    {
        $this->authorizeCreator($request, $entry);

        $entry = $this->entryService->loadFullEntry($entry);

        return Inertia::render('entries/creator/show', [
            'entry' => $entry,
        ]);
    }

    /**
     * Mark an entry as live (creator posts the content).
     */
    public function markLive(Request $request, Entry $entry): RedirectResponse
    {
        $this->authorizeCreator($request, $entry);

        $entryPlatformIds = $entry->platforms()->pluck('platforms.id')->all();

        $validated = $request->validate([
            'platform_urls' => ['nullable', 'array'],
            'platform_urls.*' => ['nullable', 'url', 'max:2048'],
        ]);

        $platformUrls = collect($validated['platform_urls'] ?? [])
            ->only($entryPlatformIds)
            ->all();

        $this->entryService->markLive($entry, $platformUrls);

        return redirect()
            ->route('entries.creator.show', $entry)
            ->with('success', 'Entry marked as live!');
    }

    /**
     * Address an edit request and resubmit.
     */
    public function resubmit(StoreEntryRequest $request, Campaign $campaign): RedirectResponse
    {
        $creator = $request->user()->creatorProfile;
        $data = $request->validated();

        $entry = Entry::where('campaign_id', $campaign->id)
            ->where('creator_profile_id', $creator->id)
            ->where('status', 'draft')
            ->firstOrFail();

        // Checked before the upload is stored, so a refused resubmission
        // leaves no file behind.
        $this->entryService->validateCanSubmit($creator, $campaign);

        $data['video_url'] = $this->resolveVideoPath($request, $entry->video_url);

        // Save updated entry data
        $entry = $this->entryService->saveDraft($creator, $campaign, $data);

        // The brand's edit request stays open until the entry is resubmitted.
        if ($request->boolean('save_draft')) {
            return redirect()
                ->route('entries.creator.show', $entry)
                ->with('success', 'Draft saved.');
        }

        $pendingEdit = $entry->editRequests()->where('status', 'pending')->latest()->first();

        if ($pendingEdit) {
            $entry = $this->entryService->addressEditRequest($entry, $pendingEdit);
        } else {
            $entry->update([
                'status' => 'pending_review',
                'submitted_at' => now(),
            ]);
        }

        return redirect()
            ->route('entries.creator.show', $entry)
            ->with('success', 'Entry resubmitted for review.');
    }

    /**
     * Resolve the entry's video from a direct bucket upload, the multipart
     * fallback, or the file already attached to the draft.
     */
    private function resolveVideoPath(StoreEntryRequest $request, ?string $current): ?string
    {
        $path = $request->validated('video_path');

        if (filled($path)) {
            $claimed = DirectUpload::claim(
                (string) $path,
                (string) $request->validated('video_signature'),
                (string) $request->user()->id,
            );

            FileUploader::delete($current);

            return $claimed;
        }

        if ($request->hasFile('video')) {
            return FileUploader::replace($current, $request->file('video'), 'entries/videos');
        }

        return $current;
    }

    private function authorizeCreator(Request $request, Entry $entry): void
    {
        abort_unless(
            $request->user()->creatorProfile?->id === $entry->creator_profile_id,
            403,
            'You do not own this entry.'
        );
    }
}
