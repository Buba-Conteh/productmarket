<?php

declare(strict_types=1);

namespace App\Http\Controllers\Product;

use App\Exceptions\ProductAllocationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\ApprovePurchaseClaimRequest;
use App\Http\Requests\Product\CancelProductRequest;
use App\Http\Requests\Product\ExtendDeadlineRequest;
use App\Http\Requests\Product\FundProductBudgetRequest;
use App\Http\Requests\Product\MarkShippedRequest;
use App\Http\Requests\Product\RejectProductRequest;
use App\Http\Requests\Product\ResolveProblemRequest;
use App\Http\Requests\Product\ReviewPurchaseClaimRequest;
use App\Http\Resources\ProductFulfillmentResource;
use App\Models\Campaign;
use App\Models\ProductFulfillment;
use App\Services\Creators\CreatorProofPresenter;
use App\Services\ProductFulfillmentService;
use App\Services\ProductFundingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Brand side of physical product fulfillment: hire, fund reimbursements,
 * ship samples, review receipts, resolve problems, and accept content.
 */
final class BrandProductFulfillmentController extends Controller
{
    public function __construct(
        private readonly ProductFulfillmentService $service,
        private readonly ProductFundingService $funding,
        private readonly CreatorProofPresenter $proofPresenter,
    ) {}

    public function index(Request $request, Campaign $campaign): Response
    {
        $this->authorizeBrand($request, $campaign);

        $fulfillments = $campaign->productFulfillments()
            ->with([
                'campaign:id,brand_profile_id',
                'creator.user:id,name,avatar,country',
                'creator.niches:id,name',
                'creator.user.socialAccounts.platform:id,name,slug',
                'entry:id,status,submitted_at',
                'claim.payout:id,product_claim_id,status,net_amount,paid_at',
            ])
            ->latest()
            ->get();

        $proofs = $this->proofPresenter->forCreators(
            $fulfillments->pluck('creator')->filter()->all(),
        );

        $policy = $campaign->productPolicy;

        return Inertia::render('products/brand/index', [
            'campaign' => [
                'id' => $campaign->id,
                'title' => $campaign->title,
                'status' => $campaign->status,
            ],
            'policy' => $policy,
            'fundingSummary' => $policy?->supportsPurchase()
                ? $this->funding->summaryForCampaign($campaign)
                : null,
            'fulfillments' => $fulfillments
                ->map(fn (ProductFulfillment $f) => ProductFulfillmentResource::make($f)
                    ->withCreatorProof($proofs[$f->creator_profile_id] ?? null)
                    ->resolve($request))
                ->all(),
        ]);
    }

    public function show(Request $request, Campaign $campaign, ProductFulfillment $fulfillment): Response
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $fulfillment->load([
            'campaign:id,brand_profile_id',
            'creator.user:id,name,avatar,country',
            'creator.niches:id,name',
            'creator.user.socialAccounts.platform:id,name,slug',
            'entry',
            'address',
            'claim.payout:id,product_claim_id,status,net_amount,paid_at',
            'events.actor:id,name',
        ]);

        $proofs = $fulfillment->creator
            ? $this->proofPresenter->forCreators([$fulfillment->creator])
            : [];

        return Inertia::render('products/brand/show', [
            'campaign' => [
                'id' => $campaign->id,
                'title' => $campaign->title,
                'status' => $campaign->status,
            ],
            'fulfillment' => ProductFulfillmentResource::make($fulfillment)
                ->withPrivateDetails()
                ->withCreatorProof($proofs[$fulfillment->creator_profile_id] ?? null)
                ->resolve($request),
        ]);
    }

    public function fund(FundProductBudgetRequest $request, Campaign $campaign): RedirectResponse
    {
        $this->authorizeBrand($request, $campaign);

        $funding = $this->funding->fund(
            $campaign,
            $request->user(),
            (string) $request->validated('amount'),
        );

        return back()->with(
            'success',
            'Added $'.number_format((float) $funding->total_funded, 2).' to the campaign product reimbursement fund.',
        );
    }

    public function approve(Request $request, Campaign $campaign, ProductFulfillment $fulfillment): RedirectResponse
    {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        try {
            $approved = $this->service->approve($fulfillment, $request->user());
        } catch (ProductAllocationException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = $approved->isPurchaseMethod()
            ? 'Creator authorized to purchase. Funds have been reserved from your reimbursement budget.'
            : 'Creator approved. They will add a delivery address next.';

        return back()->with('success', $message);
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

    public function approveClaim(
        ApprovePurchaseClaimRequest $request,
        Campaign $campaign,
        ProductFulfillment $fulfillment,
    ): RedirectResponse {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $this->service->approvePurchaseClaim(
            $fulfillment,
            $request->user(),
            (string) $request->validated('approved_amount'),
            $request->validated('reviewer_note'),
        );

        $fresh = $fulfillment->fresh();
        $message = $fresh?->reimbursement_released_at !== null
            ? 'Receipt approved and reimbursement payout queued (0% platform fee).'
            : 'Receipt approved. Reimbursement will release automatically once content is accepted.';

        return back()->with('success', $message);
    }

    public function requestClaimCorrections(
        ReviewPurchaseClaimRequest $request,
        Campaign $campaign,
        ProductFulfillment $fulfillment,
    ): RedirectResponse {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $this->service->requestClaimCorrections(
            $fulfillment,
            $request->user(),
            $request->validated('reason'),
        );

        return back()->with('success', 'Corrections requested. The creator can update and resubmit their receipt.');
    }

    public function rejectClaim(
        ReviewPurchaseClaimRequest $request,
        Campaign $campaign,
        ProductFulfillment $fulfillment,
    ): RedirectResponse {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $this->service->rejectPurchaseClaim(
            $fulfillment,
            $request->user(),
            $request->validated('reason'),
        );

        return back()->with('success', 'Purchase receipt rejected.');
    }

    public function downloadReceipt(
        Request $request,
        Campaign $campaign,
        ProductFulfillment $fulfillment,
    ): StreamedResponse {
        $this->authorizeBrand($request, $campaign, $fulfillment);

        $claim = $fulfillment->claim;
        abort_unless(
            $claim !== null && Storage::disk('local')->exists($claim->receipt_path),
            404,
            'Receipt file not found.',
        );

        return Storage::disk('local')->response($claim->receipt_path, $claim->receipt_original_name);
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

        $accepted = $this->service->acceptContent($fulfillment, $request->user());

        $message = $accepted->reimbursement_released_at !== null
            ? 'Content accepted and product reimbursement payout queued (0% platform fee).'
            : 'Content accepted — this product job is complete.';

        return back()->with('success', $message);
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
