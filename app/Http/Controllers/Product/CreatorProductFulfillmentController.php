<?php

declare(strict_types=1);

namespace App\Http\Controllers\Product;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\CancelProductRequest;
use App\Http\Requests\Product\ReportProblemRequest;
use App\Http\Requests\Product\RequestProductRequest;
use App\Http\Requests\Product\SaveShippingAddressRequest;
use App\Http\Resources\ProductFulfillmentResource;
use App\Models\Campaign;
use App\Models\ProductFulfillment;
use App\Services\ProductFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Creator side of brand-shipped products: request, address, receipt, problems.
 * The workspace stays reachable after the campaign closes or is cancelled.
 */
final class CreatorProductFulfillmentController extends Controller
{
    public function __construct(
        private readonly ProductFulfillmentService $service,
    ) {}

    public function store(RequestProductRequest $request, Campaign $campaign): RedirectResponse
    {
        $fulfillment = $this->service->request(
            $request->user()->creatorProfile,
            $campaign,
            $request->validated('note'),
            $request->validated('variant_preference'),
        );

        return redirect()
            ->route('products.creator.show', $fulfillment)
            ->with('success', 'Product requested. The brand will review your request.');
    }

    public function show(Request $request, ProductFulfillment $fulfillment): Response
    {
        $this->authorizeCreator($request, $fulfillment);

        $fulfillment->load(['campaign.brand:id,company_name,logo', 'entry', 'address', 'events.actor:id,name']);
        $policy = $fulfillment->campaign->productPolicy;

        return Inertia::render('products/creator/show', [
            'fulfillment' => ProductFulfillmentResource::make($fulfillment)->withPrivateDetails()->resolve($request),
            'campaign' => [
                'id' => $fulfillment->campaign->id,
                'title' => $fulfillment->campaign->title,
                'type' => $fulfillment->campaign->type,
                'status' => $fulfillment->campaign->status,
                'brand_name' => $fulfillment->campaign->brand?->company_name,
            ],
            'eligibleCountries' => $policy?->eligible_countries ?? [],
            'problemTypes' => ProductFulfillment::PROBLEM_TYPES,
        ]);
    }

    public function saveAddress(SaveShippingAddressRequest $request, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeCreator($request, $fulfillment);

        $this->service->saveAddress($fulfillment, $request->user(), $request->validated());

        return back()->with('success', 'Delivery address saved.');
    }

    public function confirmReceipt(Request $request, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeCreator($request, $fulfillment);

        $this->service->confirmReceipt($fulfillment, $request->user());

        return back()->with('success', 'Receipt confirmed — your content deadline has started.');
    }

    public function reportProblem(ReportProblemRequest $request, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeCreator($request, $fulfillment);

        $this->service->reportProblem(
            $fulfillment,
            $request->user(),
            $request->validated('type'),
            $request->validated('details'),
        );

        return back()->with('success', 'Problem reported. The brand has been notified.');
    }

    public function cancel(CancelProductRequest $request, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeCreator($request, $fulfillment);

        $this->service->cancel($fulfillment, $request->user(), $request->validated('reason'));

        return back()->with('success', 'Product job cancelled.');
    }

    private function authorizeCreator(Request $request, ProductFulfillment $fulfillment): void
    {
        abort_unless(
            $request->user()->creatorProfile?->id === $fulfillment->creator_profile_id,
            403,
            'This product request is not yours.',
        );
    }
}
