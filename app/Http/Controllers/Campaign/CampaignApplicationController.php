<?php

declare(strict_types=1);

namespace App\Http\Controllers\Campaign;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use App\Notifications\ApplicationReviewed;
use App\Notifications\ApplicationSubmitted;
use App\Services\Creators\CreatorProofPresenter;
use App\Services\ProductFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CampaignApplicationController extends Controller
{
    /**
     * Creator submits a Pitch application.
     */
    public function store(Request $request, Campaign $campaign): RedirectResponse
    {
        abort_unless($campaign->type === 'pitch', 403, 'Applications are only for Pitch campaigns.');
        abort_unless($campaign->status === 'active', 403, 'This campaign is not accepting applications.');

        $creatorProfile = $request->user()->creatorProfile;
        abort_unless($creatorProfile !== null, 403);

        $existing = $campaign->applications()
            ->where('creator_profile_id', $creatorProfile->id)
            ->exists();
        abort_if($existing, 409, 'You have already applied to this campaign.');

        $policy = $campaign->productPolicy;
        $creatorCountry = $request->user()->country;

        if ($policy !== null && $creatorCountry !== null && $creatorCountry !== '') {
            abort_unless(
                $policy->shipsTo($creatorCountry),
                422,
                'This campaign ships a product that is not available in your country.',
            );
        }

        $rules = [
            'pitch' => ['nullable', 'string', 'max:2000'],
            'proposed_rate' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'variant_preference' => ['nullable', 'string', 'max:255'],
        ];

        $validated = $request->validate($rules);

        $application = $campaign->applications()->create([
            'creator_profile_id' => $creatorProfile->id,
            'pitch' => $validated['pitch'] ?? null,
            'proposed_rate' => $validated['proposed_rate'] ?? null,
            'variant_preference' => $validated['variant_preference'] ?? null,
            'status' => 'pending',
        ]);

        $campaign->brand?->user?->notify(
            new ApplicationSubmitted($application->load('campaign', 'creator'))
        );

        return back()->with('success', 'Application submitted! The brand will review it shortly.');
    }

    /**
     * Brand views applications for a campaign with full creator proof.
     */
    public function index(
        Request $request,
        Campaign $campaign,
        CreatorProofPresenter $proofPresenter,
    ): Response {
        abort_unless($campaign->type === 'pitch', 403);
        abort_unless(
            $request->user()->brandProfile?->id === $campaign->brand_profile_id,
            403,
            'You do not own this campaign.'
        );

        $status = (string) $request->query('status', 'all');

        $campaign->load(['pitchDetails', 'productPolicy']);

        $query = $campaign->applications()
            ->with(['creator.user:id,name,avatar,country', 'creator.niches:id,name', 'creator.user.socialAccounts.platform:id,name,slug'])
            ->latest();

        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        $applications = $query->paginate(20)->withQueryString();

        $proofs = $proofPresenter->forCreators(
            collect($applications->items())->pluck('creator')->filter()->all(),
        );

        $applications->through(function (CampaignApplication $app) use ($proofs): array {
            return [
                'id' => $app->id,
                'campaign_id' => $app->campaign_id,
                'creator_profile_id' => $app->creator_profile_id,
                'pitch' => $app->pitch,
                'proposed_rate' => $app->proposed_rate,
                'variant_preference' => $app->variant_preference,
                'status' => $app->status,
                'created_at' => $app->created_at?->toIso8601String(),
                'creator' => $proofs[$app->creator_profile_id] ?? null,
            ];
        });

        $rawCounts = $campaign->applications()
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        return Inertia::render('campaigns/brand/applications', [
            'campaign' => $campaign,
            'applications' => $applications,
            'filters' => ['status' => $status],
            'counts' => [
                'all' => array_sum($rawCounts),
                'pending' => (int) ($rawCounts['pending'] ?? 0),
                'approved' => (int) ($rawCounts['approved'] ?? 0),
                'rejected' => (int) ($rawCounts['rejected'] ?? 0),
            ],
        ]);
    }

    /**
     * Brand approves an application. When the campaign ships a free product,
     * also allocate a unit and create an approved fulfillment in one step.
     */
    public function approve(
        Request $request,
        Campaign $campaign,
        CampaignApplication $application,
        ProductFulfillmentService $fulfillments,
    ): RedirectResponse {
        $this->authorizeBrandAction($request, $campaign, $application);

        if ($campaign->productPolicy !== null && $application->creator !== null) {
            $fulfillment = $fulfillments->createApprovedForPitch(
                $application->creator,
                $campaign,
                $request->user(),
                $application->pitch,
                $application->variant_preference,
            );

            $application->update(['status' => 'approved']);
            $this->notifyCreator($application);

            $message = $fulfillment->isPurchaseMethod()
                ? 'Application approved & purchase reimbursement reserved. The creator can now buy the product and upload their receipt.'
                : 'Application approved & product slot reserved. The creator can now enter their delivery address.';

            return back()->with('success', $message);
        }

        $application->update(['status' => 'approved']);
        $this->notifyCreator($application);

        return back()->with('success', 'Application approved. The creator can now submit an entry.');
    }

    /**
     * Brand rejects an application.
     */
    public function reject(Request $request, Campaign $campaign, CampaignApplication $application): RedirectResponse
    {
        $this->authorizeBrandAction($request, $campaign, $application);

        $application->update(['status' => 'rejected']);

        $this->notifyCreator($application);

        return back()->with('success', 'Application rejected.');
    }

    /**
     * Tell the creator their application was approved or rejected.
     */
    private function notifyCreator(CampaignApplication $application): void
    {
        $application->creator?->user?->notify(
            new ApplicationReviewed($application->fresh(['campaign', 'creator']))
        );
    }

    /**
     * Verify the brand owns this campaign and the application belongs to it.
     */
    private function authorizeBrandAction(Request $request, Campaign $campaign, CampaignApplication $application): void
    {
        abort_unless(
            $request->user()->brandProfile?->id === $campaign->brand_profile_id,
            403,
            'You do not own this campaign.'
        );
        abort_unless(
            $application->campaign_id === $campaign->id,
            404,
            'Application not found for this campaign.'
        );
    }
}
