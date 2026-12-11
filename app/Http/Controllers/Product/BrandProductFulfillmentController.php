<?php

declare(strict_types=1);

namespace App\Http\Controllers\Product;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\CancelProductRequest;
use App\Http\Requests\Product\ExtendDeadlineRequest;
use App\Http\Requests\Product\MarkShippedRequest;
use App\Http\Requests\Product\RejectProductRequest;
use App\Http\Requests\Product\ResolveProblemRequest;
use App\Http\Resources\ProductFulfillmentResource;
use App\Models\Campaign;
use App\Models\ProductFulfillment;
use App\Services\ProductFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Brand side of brand-shipped products: hire, ship, resolve problems, accept content.
 */
final class BrandProductFulfillmentController extends Controller
{
    public function __construct(
        private readonly ProductFulfillmentService $service,
    ) {}

    public function index(Request $request, Campaign $campaign): Response
    {
        $this->authorizeBrand($request, $campaign);

        $fulfillments = $campaign->productFulfillments()
            ->with(['creator.user:id,avatar', 'entry:id,status,submitted_at'])
            ->latest()
            ->get();

        return Inertia::render('products/brand/index', [
            'campaign' => [
                'id' => $campaign->id,
                'title' => $campaign->title,
                'status' => $campaign->status,
            ],
            'policy' => $campaign->productPolicy,
            'fulfillments' => ProductFulfillmentResource::collection($fulfillments)->resolve($request),
        ]);
    }

    public function show(Request $request, Campaign $campaign, ProductFulfillment $fulfillment): Response
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $fulfillment->load(['creator.user:id,avatar', 'entry', 'address', 'events.actor:id,name']);

        return Inertia::render('products/brand/show', [
            'campaign' => [
                'id' => $campaign->id,
                'title' => $campaign->title,
                'status' => $campaign->status,
            ],
            'fulfillment' => ProductFulfillmentResource::make($fulfillment)->withPrivateDetails()->resolve($request),
        ]);
    }

    public function approve(Request $request, Campaign $campaign, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $this->service->approve($fulfillment, $request->user());

        return back()->with('success', 'Creator approved. They will add a delivery address next.');
    }

    public function reject(RejectProductRequest $request, Campaign $campaign, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $this->service->reject($fulfillment, $request->user(), $request->validated('reason'));

        return back()->with('success', 'Request declined.');
    }

    public function ship(MarkShippedRequest $request, Campaign $campaign, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $this->service->markShipped($fulfillment, $request->user(), $request->validated());

        return back()->with('success', 'Shipment recorded. The creator has been notified.');
    }

    public function resolveProblem(ResolveProblemRequest $request, Campaign $campaign, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $extendDays = $request->validated('extend_days');

        $this->service->resolveProblem(
            $fulfillment,
            $request->user(),
            $request->validated('resolution'),
            $request->boolean('reship'),
            $extendDays === null ? null : (int) $extendDays,
        );

        return back()->with('success', 'Problem resolved.');
    }

    public function acceptContent(Request $request, Campaign $campaign, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $this->service->acceptContent($fulfillment, $request->user());

        return back()->with('success', 'Content accepted — this product job is complete.');
    }

    public function cancel(CancelProductRequest $request, Campaign $campaign, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $this->service->cancel($fulfillment, $request->user(), $request->validated('reason'));

        return back()->with('success', 'Product job cancelled.');
    }

    public function extend(ExtendDeadlineRequest $request, Campaign $campaign, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $this->service->extendDeadline($fulfillment, $request->user(), (int) $request->validated('days'));

        return back()->with('success', 'Deadline extended.');
    }

    private function authorizeBrand(Request $request, Campaign $campaign, ?ProductFulfillment $fulfillment = null): void
    {
        abort_unless(
            $request->user()->brandProfile?->id === $campaign->brand_profile_id,
            403,
            'You do not own this campaign.',
        );

        if ($fulfillment !== null) {
            abort_unless($fulfillment->campaign_id === $campaign->id, 404);
        }
    }
}
