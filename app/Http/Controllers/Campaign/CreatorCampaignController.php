<?php

declare(strict_types=1);

namespace App\Http\Controllers\Campaign;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use App\Models\ContentType;
use App\Models\Entry;
use App\Models\Platform;
use App\Services\CampaignService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CreatorCampaignController extends Controller
{
    public function __construct(
        private readonly CampaignService $campaignService,
    ) {}

    /**
     * Campaign discovery feed for creators.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(['type', 'platform_id', 'content_type_id', 'search', 'sort', 'free_product']);

        $campaigns = $this->campaignService->discoveryCampaigns($filters);

        $enteredCampaignIds = [];
        $applicationStatuses = [];

        $creatorProfile = $request->user()?->creatorProfile;

        if ($creatorProfile) {
            $enteredCampaignIds = Entry::where('creator_profile_id', $creatorProfile->id)
                ->pluck('campaign_id')
                ->toArray();

            $applicationStatuses = CampaignApplication::where('creator_profile_id', $creatorProfile->id)
                ->pluck('status', 'campaign_id')
                ->toArray();
        }

        $rawTypeCounts = Campaign::query()
            ->where('status', 'active')
            ->selectRaw('type, count(*) as count')
            ->groupBy('type')
            ->pluck('count', 'type')
            ->map(fn ($count): int => (int) $count)
            ->all();

        $typeCounts = [
            'all' => array_sum($rawTypeCounts),
            'contest' => $rawTypeCounts['contest'] ?? 0,
            'ripple' => $rawTypeCounts['ripple'] ?? 0,
            'pitch' => $rawTypeCounts['pitch'] ?? 0,
        ];

        return Inertia::render('campaigns/creator/index', [
            'campaigns' => $campaigns,
            'filters' => $filters,
            'typeCounts' => $typeCounts,
            'platforms' => Platform::where('is_active', true)->orderBy('sort_order')->get(),
            'contentTypes' => ContentType::where('is_active', true)->orderBy('sort_order')->get(),
            'enteredCampaignIds' => $enteredCampaignIds,
            'applicationStatuses' => $applicationStatuses,
        ]);
    }

    /**
     * Campaign detail page for a creator.
     */
    public function show(Request $request, Campaign $campaign): Response
    {
        abort_unless($campaign->status === 'active', 404);

        $campaign = $this->campaignService->loadFullCampaign($campaign);

        // Creators only need the escrow status for the "Escrow funded" badge —
        // never the Stripe payment intent / refund IDs or the held totals.
        $campaign->escrowTransaction?->setVisible(['id', 'campaign_id', 'status']);

        $creatorProfile = $request->user()->creatorProfile;
        $hasApplied = false;
        $hasEntry = false;
        $applicationStatus = null;
        $productFulfillment = null;

        if ($creatorProfile && $campaign->productPolicy) {
            $fulfillment = $campaign->productFulfillments()
                ->where('creator_profile_id', $creatorProfile->id)
                ->first();

            $productFulfillment = $fulfillment ? [
                'id' => $fulfillment->id,
                'method' => $fulfillment->method,
                'status' => $fulfillment->status,
                'shipment_status' => $fulfillment->shipment_status,
                'can_submit' => $fulfillment->canSubmitContent(),
            ] : null;
        }

        if ($creatorProfile) {
            $application = $campaign->applications()
                ->where('creator_profile_id', $creatorProfile->id)
                ->first();
            $hasApplied = $application !== null;
            $applicationStatus = $application?->status;

            $hasEntry = $campaign->entries()
                ->where('creator_profile_id', $creatorProfile->id)
                ->where('status', '!=', 'draft')
                ->exists();
        }

        return Inertia::render('campaigns/creator/show', [
            'campaign' => $campaign,
            'hasApplied' => $hasApplied,
            'applicationStatus' => $applicationStatus,
            'hasEntry' => $hasEntry,
            'productFulfillment' => $productFulfillment,
            'creatorCountry' => $request->user()->country,
        ]);
    }
}
