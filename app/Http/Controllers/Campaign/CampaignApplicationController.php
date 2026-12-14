<?php

declare(strict_types=1);

namespace App\Http\Controllers\Campaign;

use App\Exceptions\ProductAllocationException;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use App\Models\CampaignProductPolicy;
use App\Notifications\ApplicationReviewed;
use App\Notifications\ApplicationSubmitted;
use App\Services\Creators\CreatorProofPresenter;
use App\Services\ProductFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

        if ($policy !== null && $creatorCountry !== null && $creatorCountry !== '' && ! $policy->shipsTo($creatorCountry)) {
            throw ValidationException::withMessages([
                'country' => 'This campaign ships a product that is not available in your country.',
            ]);
        }

        $validated = $request->validate(
            $this->applicationRules($campaign, $policy !== null),
            ['accept_terms.accepted' => 'Please accept the product terms to apply.'],
        );

        $application = $campaign->applications()->create([
            'creator_profile_id' => $creatorProfile->id,
            'pitch' => $validated['pitch'] ?? null,
            'proposed_rate' => $validated['proposed_rate'] ?? null,
            'variant_preference' => $validated['variant_preference'] ?? null,
            // Only offers allowing either method ask; others use the offer's own method.
            'product_method' => $policy?->fulfillment_method === CampaignProductPolicy::METHOD_EITHER
                ? ($validated['product_method'] ?? CampaignProductPolicy::METHOD_BRAND_SHIPS)
                : null,
            // Only product campaigns ask for terms; record when they were accepted.
            'product_terms_accepted_at' => $policy !== null ? now() : null,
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
                'product_method' => $app->product_method,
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
            try {
                // The application notice below tells the creator, so skip the
                // separate "product approved" notice to avoid a duplicate.
                $fulfillment = $fulfillments->createApprovedForPitch(
                    $application->setRelation('campaign', $campaign),
                    $request->user(),
                    notifyCreator: false,
                );
            } catch (ProductAllocationException $e) {
                return back()->with('error', $e->getMessage());
            }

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
     * Validation rules for a Pitch application. The proposed rate must sit
     * inside the brand's bid range, and product campaigns need the terms ticked.
     *
     * @return array<string, array<int, mixed>>
     */
    private function applicationRules(Campaign $campaign, bool $hasProduct): array
    {
        $rateRules = ['nullable', 'numeric', 'min:1', 'max:1000000'];
        $details = $campaign->pitchDetails;

        if ($details?->min_bid !== null) {
            $rateRules[] = 'gte:'.$details->min_bid;
        }

        if ($details?->max_bid !== null) {
            $rateRules[] = 'lte:'.$details->max_bid;
        }

        return [
            'pitch' => ['nullable', 'string', 'max:2000'],
            'proposed_rate' => $rateRules,
            'variant_preference' => ['nullable', 'string', 'max:255'],
            'product_method' => ['nullable', 'string', Rule::in([
                CampaignProductPolicy::METHOD_BRAND_SHIPS,
                CampaignProductPolicy::METHOD_CREATOR_PURCHASES,
            ])],
            'accept_terms' => $hasProduct ? ['accepted'] : ['nullable'],
        ];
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
