<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ProductAllocationException;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use App\Models\CampaignProductPolicy;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\PlatformSetting;
use App\Models\ProductFulfillment;
use App\Models\ProductFulfillmentEvent;
use App\Models\ProductPurchaseClaim;
use App\Models\User;
use App\Notifications\ProductFulfillmentUpdated;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Physical product fulfillment for both brand-shipped samples (slice 1) and
 * creator purchase reimbursements (slice 2).
 *
 * Arrangement status, shipping/purchase progress, expense review, and content
 * acceptance are tracked independently, and every transition is recorded in
 * the append-only event log.
 */
final readonly class ProductFulfillmentService
{
    public function __construct(
        private ProductFundingService $funding,
    ) {}

    /**
     * Create, update or remove a campaign's product policy. Only draft
     * campaigns can change their product offer — once published, creators
     * may already have accepted the terms.
     *
     * @param  array<string, mixed>|null  $data
     */
    public function syncPolicy(Campaign $campaign, ?array $data): void
    {
        if ($data === null || $campaign->status !== 'draft') {
            return;
        }

        if (! filter_var($data['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            if (! $campaign->productFulfillments()->exists()) {
                $campaign->productPolicy()->delete();
            }

            return;
        }

        $method = (string) ($data['fulfillment_method'] ?? CampaignProductPolicy::METHOD_BRAND_SHIPS);
        if (! in_array($method, CampaignProductPolicy::METHODS, true)) {
            $method = CampaignProductPolicy::METHOD_BRAND_SHIPS;
        }

        $supportsPurchase = in_array($method, [
            CampaignProductPolicy::METHOD_CREATOR_PURCHASES,
            CampaignProductPolicy::METHOD_EITHER,
        ], true);

        $countries = array_values(array_unique(array_map(
            static fn (string $code): string => strtoupper($code),
            $data['eligible_countries'] ?? [],
        )));

        $campaign->productPolicy()->updateOrCreate(
            ['campaign_id' => $campaign->id],
            [
                'fulfillment_method' => $method,
                'product_name' => $data['product_name'],
                'product_description' => $data['product_description'] ?? null,
                'product_url' => $data['product_url'] ?? null,
                'product_value' => $data['product_value'] ?? null,
                'max_reimbursement_amount' => $supportsPurchase ? ($data['max_reimbursement_amount'] ?? null) : null,
                'tax_allowance_pct' => $supportsPurchase ? ($data['tax_allowance_pct'] ?? null) : null,
                'covers_delivery_cost' => $supportsPurchase && filter_var($data['covers_delivery_cost'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'currency' => 'USD',
                'variant_notes' => $data['variant_notes'] ?? null,
                'purchase_channels' => $supportsPurchase ? ($data['purchase_channels'] ?? null) : null,
                'eligible_countries' => $countries === [] ? null : $countries,
                'max_units' => $data['max_units'] ?? null,
                // Platform rule (admin settings), recorded for reference only.
                'content_days_after_receipt' => PlatformSetting::current()->days('content_delivery_days'),
            ],
        );
    }

    /**
     * Creator asks for the product, accepting the terms shown to them.
     */
    public function request(
        CreatorProfile $creator,
        Campaign $campaign,
        ?string $note,
        ?string $variantPreference = null,
        ?string $chosenMethod = null,
    ): ProductFulfillment {
        $policy = $campaign->productPolicy;

        abort_unless($policy !== null, 404, 'This campaign does not include a product.');
        abort_unless($campaign->status === 'active', 403, 'This campaign is not accepting product requests.');

        if ($campaign->type === 'pitch') {
            $approved = $campaign->applications()
                ->where('creator_profile_id', $creator->id)
                ->where('status', 'approved')
                ->exists();
            abort_unless($approved, 403, 'Your Pitch application must be approved before you request the product.');
        }

        $creatorCountry = $creator->user?->country;
        if ($creatorCountry !== null && $creatorCountry !== '' && ! $policy->shipsTo($creatorCountry)) {
            throw ValidationException::withMessages([
                'country' => 'This product offer is not available in your country.',
            ]);
        }

        $exists = ProductFulfillment::where('campaign_id', $campaign->id)
            ->where('creator_profile_id', $creator->id)
            ->exists();
        abort_if($exists, 409, 'You have already requested this product.');

        $method = $this->resolveChosenMethod($policy, $chosenMethod);
        $initialStage = $method === CampaignProductPolicy::METHOD_CREATOR_PURCHASES
            ? ProductFulfillment::SHIPMENT_AWAITING_PURCHASE
            : ProductFulfillment::SHIPMENT_AWAITING_ADDRESS;

        $fulfillment = DB::transaction(function () use ($creator, $campaign, $policy, $note, $variantPreference, $method, $initialStage): ProductFulfillment {
            $fulfillment = ProductFulfillment::create([
                'campaign_id' => $campaign->id,
                'creator_profile_id' => $creator->id,
                'method' => $method,
                'status' => ProductFulfillment::STATUS_REQUESTED,
                'shipment_status' => $initialStage,
                'terms' => $policy->termsSnapshot($method),
                'request_note' => $note,
                'variant_preference' => $variantPreference,
                'terms_accepted_at' => now(),
            ]);

            $this->log($fulfillment, $creator->user, 'requested', ['method' => $method]);

            return $fulfillment;
        });

        $this->notifyBrand($fulfillment, 'requested');

        return $fulfillment;
    }

    /**
     * Unified Pitch + Product approval: when a brand approves a Pitch
     * application on a product-enabled campaign, allocate a unit (and reserve
     * reimbursement funds when creator-purchased) so the creator can proceed
     * immediately without waiting through a second approval.
     *
     * The terms acceptance time comes from the application (when the creator
     * ticked the terms), never from the brand's approval. An earlier request
     * that ended before anything shipped or was purchased is reopened instead
     * of blocking the creator. Pass $notifyCreator = false when the caller
     * already tells the creator (the application approval notice covers it).
     *
     * @throws ProductAllocationException
     */
    public function createApprovedForPitch(
        CampaignApplication $application,
        User $brandUser,
        bool $notifyCreator = true,
        ?string $chosenMethod = null,
    ): ProductFulfillment {
        $campaign = $application->campaign;
        $creator = $application->creator;

        $alreadyApproved = false;

        $fulfillment = DB::transaction(function () use ($application, $campaign, $creator, $brandUser, $chosenMethod, &$alreadyApproved): ProductFulfillment {
            $policy = CampaignProductPolicy::where('campaign_id', $campaign->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = ProductFulfillment::where('campaign_id', $campaign->id)
                ->where('creator_profile_id', $creator->id)
                ->lockForUpdate()
                ->first();

            if ($existing?->status === ProductFulfillment::STATUS_APPROVED) {
                $alreadyApproved = true;

                return $existing;
            }

            if ($existing?->shipped_at !== null || ($existing !== null && $existing->claim()->exists())) {
                throw ProductAllocationException::alreadyShipped();
            }

            if ($policy->max_units !== null) {
                $allocated = ProductFulfillment::where('campaign_id', $campaign->id)
                    ->where('status', ProductFulfillment::STATUS_APPROVED)
                    ->count();

                if ($allocated >= $policy->max_units) {
                    throw ProductAllocationException::unitsExhausted();
                }
            }

            // Default to what the creator picked when applying (only asked on
            // offers that allow either brand-shipping or buy & reimburse).
            $method = $this->resolveChosenMethod($policy, $chosenMethod ?? $application->product_method);
            $terms = $policy->termsSnapshot($method);
            $fundingId = null;
            $reservedAmount = '0.00';

            if ($method === CampaignProductPolicy::METHOD_CREATOR_PURCHASES) {
                $cap = (string) ($terms['max_reimbursement_amount'] ?? $policy->max_reimbursement_amount ?? '0.00');
                $funding = $this->funding->reserveForFulfillment($campaign, $cap);
                $fundingId = $funding->id;
                $reservedAmount = number_format((float) $cap, 2, '.', '');
            }

            $initialStage = $method === CampaignProductPolicy::METHOD_CREATOR_PURCHASES
                ? ProductFulfillment::SHIPMENT_AWAITING_PURCHASE
                : ProductFulfillment::SHIPMENT_AWAITING_ADDRESS;

            $attributes = [
                'product_funding_id' => $fundingId,
                'reserved_amount' => $reservedAmount,
                'method' => $method,
                'status' => ProductFulfillment::STATUS_APPROVED,
                'shipment_status' => $initialStage,
                'terms' => $terms,
                'request_note' => $application->pitch,
                'variant_preference' => $application->variant_preference,
                // Applications made before terms were asked for at apply time
                // have no acceptance recorded; keep the old behaviour for them.
                'terms_accepted_at' => $application->product_terms_accepted_at ?? now(),
                'approved_at' => now(),
                'approved_by_user_id' => $brandUser->id,
            ];

            if ($existing !== null) {
                // Reopen a request that ended (rejected, expired, withdrawn or
                // cancelled) before anything shipped: clear its old outcome.
                $existing->update($attributes + [
                    'rejected_at' => null,
                    'rejection_reason' => null,
                    'ship_due_at' => null,
                    'delivery_due_at' => null,
                    'late_at' => null,
                    'late_reason' => null,
                    'cancelled_at' => null,
                    'cancelled_by_user_id' => null,
                    'cancellation_reason' => null,
                ]);
                $fulfillment = $existing;
            } else {
                $fulfillment = ProductFulfillment::create($attributes + [
                    'campaign_id' => $campaign->id,
                    'creator_profile_id' => $creator->id,
                ]);
            }

            $this->log($fulfillment, $brandUser, 'approved', array_filter([
                'method' => $method,
                'reserved_amount' => $fundingId ? $reservedAmount : null,
            ]));

            return $fulfillment;
        });

        if ($notifyCreator && ! $alreadyApproved) {
            $this->notifyCreator($fulfillment, 'approved');
        }

        return $fulfillment;
    }

    /**
     * Brand hires the creator for the product. Locks the policy row so two
     * approvals can never hand out the same last unit, and atomically reserves
     * reimbursement funds when the creator will purchase the item.
     */
    public function approve(ProductFulfillment $fulfillment, User $brandUser): ProductFulfillment
    {
        DB::transaction(function () use ($fulfillment, $brandUser): void {
            $policy = CampaignProductPolicy::where('campaign_id', $fulfillment->campaign_id)
                ->lockForUpdate()
                ->firstOrFail();

            $fulfillment->refresh();
            abort_unless(
                $fulfillment->status === ProductFulfillment::STATUS_REQUESTED,
                409,
                'This request has already been reviewed.',
            );

            if ($policy->max_units !== null) {
                $allocated = ProductFulfillment::where('campaign_id', $fulfillment->campaign_id)
                    ->where('status', ProductFulfillment::STATUS_APPROVED)
                    ->count();
                abort_if($allocated >= $policy->max_units, 422, 'All product units for this campaign are already allocated.');
            }

            $attributes = [
                'status' => ProductFulfillment::STATUS_APPROVED,
                'approved_at' => now(),
                'approved_by_user_id' => $brandUser->id,
            ];

            if ($fulfillment->isPurchaseMethod()) {
                $cap = (string) ($fulfillment->terms['max_reimbursement_amount'] ?? $policy->max_reimbursement_amount ?? '0.00');
                $funding = $this->funding->reserveForFulfillment($fulfillment->campaign, $cap);
                $attributes['product_funding_id'] = $funding->id;
                $attributes['reserved_amount'] = number_format((float) $cap, 2, '.', '');
                $attributes['shipment_status'] = ProductFulfillment::SHIPMENT_AWAITING_PURCHASE;
            }

            $fulfillment->update($attributes);

            $this->log($fulfillment, $brandUser, 'approved', array_filter([
                'method' => $fulfillment->method,
                'reserved_amount' => $attributes['reserved_amount'] ?? null,
            ]));
        });

        $this->notifyCreator($fulfillment, 'approved');

        return $fulfillment->fresh();
    }

    public function reject(ProductFulfillment $fulfillment, User $brandUser, ?string $reason): ProductFulfillment
    {
        abort_unless(
            $fulfillment->status === ProductFulfillment::STATUS_REQUESTED,
            409,
            'This request has already been reviewed.',
        );

        DB::transaction(function () use ($fulfillment, $brandUser, $reason): void {
            $fulfillment->update([
                'status' => ProductFulfillment::STATUS_REJECTED,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $this->log($fulfillment, $brandUser, 'rejected', ['reason' => $reason]);
        });

        $this->notifyCreator($fulfillment, 'rejected');

        return $fulfillment->fresh();
    }

    /**
     * Creator confirms where to send the product. Editable until it ships.
     *
     * @param  array<string, string|null>  $address
     */
    public function saveAddress(ProductFulfillment $fulfillment, User $creatorUser, array $address): ProductFulfillment
    {
        abort_unless($fulfillment->isBrandShipMethod(), 409, 'Delivery addresses are only required for brand-shipped products.');
        abort_unless($fulfillment->isApproved(), 403, 'The brand has not approved this product request yet.');
        abort_unless(
            in_array($fulfillment->shipment_status, [
                ProductFulfillment::SHIPMENT_AWAITING_ADDRESS,
                ProductFulfillment::SHIPMENT_READY_TO_SHIP,
            ], true),
            409,
            'The product has already shipped; contact the brand to change the address.',
        );

        $country = strtoupper((string) $address['country']);
        $policy = $fulfillment->campaign->productPolicy;
        abort_unless(
            $policy === null || $policy->shipsTo($country),
            422,
            'This product cannot be shipped to the selected country.',
        );

        $firstTime = $fulfillment->shipment_status === ProductFulfillment::SHIPMENT_AWAITING_ADDRESS;

        DB::transaction(function () use ($fulfillment, $creatorUser, $address, $country, $firstTime): void {
            $fulfillment->address()->updateOrCreate(
                ['product_fulfillment_id' => $fulfillment->id],
                [...$address, 'country' => $country, 'confirmed_at' => now()],
            );

            $fulfillment->update([
                'shipment_status' => ProductFulfillment::SHIPMENT_READY_TO_SHIP,
                // The brand's shipping clock starts once, at the first address.
                'ship_due_at' => $fulfillment->ship_due_at ?? $this->shipDueFromNow(),
            ]);

            $this->log($fulfillment, $creatorUser, $firstTime ? 'address_confirmed' : 'address_updated');
        });

        $this->notifyBrand($fulfillment, $firstTime ? 'address_confirmed' : 'address_updated');

        return $fulfillment->fresh();
    }

    /**
     * Brand records the shipment. Calling again corrects tracking details
     * without resetting when it first shipped.
     *
     * @param  array<string, string|null>  $shipment
     */
    public function markShipped(ProductFulfillment $fulfillment, User $brandUser, array $shipment): ProductFulfillment
    {
        abort_unless($fulfillment->isBrandShipMethod(), 409, 'Shipment tracking is only used for brand-shipped products.');
        abort_unless($fulfillment->isApproved(), 403, 'Approve the request before shipping.');
        abort_if($fulfillment->isReceived(), 409, 'The creator has already received this product.');
        abort_unless(
            in_array($fulfillment->shipment_status, [
                ProductFulfillment::SHIPMENT_READY_TO_SHIP,
                ProductFulfillment::SHIPMENT_SHIPPED,
            ], true),
            409,
            'The creator has not confirmed a delivery address yet.',
        );

        $firstShipment = $fulfillment->shipped_at === null;

        DB::transaction(function () use ($fulfillment, $brandUser, $shipment, $firstShipment): void {
            $attributes = [
                'shipment_status' => ProductFulfillment::SHIPMENT_SHIPPED,
                'carrier' => $shipment['carrier'] ?? null,
                'tracking_number' => $shipment['tracking_number'] ?? null,
                'tracking_url' => $shipment['tracking_url'] ?? null,
                'shipped_at' => $fulfillment->shipped_at ?? now(),
            ];

            if ($firstShipment) {
                $attributes['delivery_due_at'] = now()->addDays(
                    PlatformSetting::current()->days('product_transit_days'),
                );

                // Shipping late is settled by shipping.
                if ($fulfillment->late_reason === ProductFulfillment::LATE_SHIPPING) {
                    $attributes += ['late_at' => null, 'late_reason' => null];
                }
            }

            $fulfillment->update($attributes);

            $this->log($fulfillment, $brandUser, $firstShipment ? 'shipped' : 'tracking_updated', [
                'carrier' => $shipment['carrier'] ?? null,
                'tracking_number' => $shipment['tracking_number'] ?? null,
            ]);
        });

        $this->notifyCreator($fulfillment, $firstShipment ? 'shipped' : 'tracking_updated');

        return $fulfillment->fresh();
    }

    /**
     * Creator submits (or corrects & resubmits) an itemized purchase receipt
     * under an authorized creator-purchase arrangement.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitPurchaseClaim(
        ProductFulfillment $fulfillment,
        User $creatorUser,
        array $data,
        ?UploadedFile $receipt = null,
    ): ProductPurchaseClaim {
        abort_unless($fulfillment->isPurchaseMethod(), 409, 'This product arrangement is brand-shipped, not reimbursed.');
        abort_unless($fulfillment->isApproved(), 403, 'Wait for brand purchase authorization before buying.');

        $existing = $fulfillment->claim;
        abort_if(
            $existing !== null && $existing->isApproved(),
            409,
            'This purchase receipt has already been approved and cannot be changed.',
        );
        abort_unless(
            $receipt !== null || $existing !== null,
            422,
            'Upload an itemized receipt image or PDF.',
        );

        $currency = strtoupper((string) ($data['currency'] ?? 'USD'));
        abort_unless($currency === 'USD', 422, 'Only USD purchase claims are supported.');

        $subtotal = number_format((float) $data['product_subtotal'], 2, '.', '');
        $tax = number_format((float) ($data['tax_amount'] ?? 0), 2, '.', '');
        $delivery = number_format((float) ($data['delivery_amount'] ?? 0), 2, '.', '');
        $coversDelivery = (bool) ($fulfillment->terms['covers_delivery_cost'] ?? false);

        $eligibleDelivery = $coversDelivery ? $delivery : '0.00';
        $claimedTotal = bcadd(bcadd($subtotal, $tax, 2), $eligibleDelivery, 2);

        abort_unless(bccomp($claimedTotal, '0.00', 2) > 0, 422, 'Claimed total must be greater than zero.');

        $oldPath = $existing?->receipt_path;
        $receiptPath = $oldPath;
        $receiptName = $existing?->receipt_original_name;
        $receiptMime = $existing?->receipt_mime;

        if ($receipt !== null) {
            $stored = Storage::disk('local')->putFile("product-receipts/{$fulfillment->id}", $receipt);
            abort_unless(is_string($stored), 500, 'Could not store receipt file.');
            $receiptPath = $stored;
            $receiptName = $receipt->getClientOriginalName();
            $receiptMime = $receipt->getClientMimeType() ?: 'application/octet-stream';
        }

        $isLocal = filter_var($data['is_local_purchase'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $claim = DB::transaction(function () use (
            $fulfillment,
            $creatorUser,
            $data,
            $currency,
            $subtotal,
            $tax,
            $delivery,
            $claimedTotal,
            $receiptPath,
            $receiptName,
            $receiptMime,
            $isLocal,
        ): ProductPurchaseClaim {
            $claim = ProductPurchaseClaim::updateOrCreate(
                ['product_fulfillment_id' => $fulfillment->id],
                [
                    'status' => ProductPurchaseClaim::STATUS_SUBMITTED,
                    'purchase_channel' => trim((string) $data['purchase_channel']),
                    'is_local_purchase' => $isLocal,
                    'order_id' => ! empty($data['order_id']) ? trim((string) $data['order_id']) : null,
                    'purchased_at' => $data['purchased_at'],
                    'currency' => $currency,
                    'product_subtotal' => $subtotal,
                    'tax_amount' => $tax,
                    'delivery_amount' => $delivery,
                    'claimed_total' => $claimedTotal,
                    'approved_amount' => null,
                    'receipt_path' => $receiptPath,
                    'receipt_original_name' => $receiptName,
                    'receipt_mime' => $receiptMime,
                    'tracking_carrier' => $isLocal ? null : ($data['tracking_carrier'] ?? null),
                    'tracking_number' => $isLocal ? null : ($data['tracking_number'] ?? null),
                    'creator_note' => $data['creator_note'] ?? null,
                    'reviewer_note' => null,
                    'reviewed_by_user_id' => null,
                    'reviewed_at' => null,
                    'submitted_at' => now(),
                ],
            );

            if ($fulfillment->shipment_status === ProductFulfillment::SHIPMENT_AWAITING_PURCHASE) {
                $fulfillment->update(['shipment_status' => ProductFulfillment::SHIPMENT_PURCHASED]);
            }

            $this->log($fulfillment, $creatorUser, 'receipt_submitted', [
                'channel' => $claim->purchase_channel,
                'claimed_total' => $claimedTotal,
                'is_local' => $isLocal,
            ]);

            return $claim;
        });

        // Clean up replaced private receipt after the new reference has committed.
        if ($receipt !== null && $oldPath !== null && $oldPath !== $receiptPath) {
            Storage::disk('local')->delete($oldPath);
        }

        $this->notifyBrand($fulfillment, 'receipt_submitted');

        return $claim->fresh();
    }

    /**
     * Brand approves an eligible USD reimbursement amount on the creator's
     * purchase receipt. Releases unused reserved allowance immediately if the
     * approved amount is below the cap, and queues the reimbursement payout if
     * content has already been accepted — or straight away when settling a
     * receipt on a job that was cancelled after the creator bought the product.
     */
    public function approvePurchaseClaim(
        ProductFulfillment $fulfillment,
        User $brandUser,
        string $approvedAmount,
        ?string $note = null,
    ): ProductPurchaseClaim {
        abort_unless($fulfillment->isPurchaseMethod(), 409, 'This arrangement does not have a purchase reimbursement.');
        abort_unless(
            $fulfillment->isApproved() || $fulfillment->isCancelledWithClaim(),
            409,
            'This product arrangement is no longer active.',
        );

        $claim = $fulfillment->claim;
        abort_unless($claim !== null, 422, 'The creator has not submitted a purchase receipt yet.');
        abort_if($claim->isApproved(), 409, 'This purchase receipt has already been approved.');

        $amount = number_format((float) $approvedAmount, 2, '.', '');
        abort_unless(bccomp($amount, '0.00', 2) > 0, 422, 'Approved amount must be greater than zero.');

        $cap = (string) ($fulfillment->terms['max_reimbursement_amount'] ?? $fulfillment->reserved_amount ?? '0.00');
        abort_if(
            bccomp($amount, $cap, 2) > 0,
            422,
            'Approved amount cannot exceed the authorized reimbursement cap of $'.number_format((float) $cap, 2).'.',
        );
        abort_if(
            bccomp($amount, (string) $claim->claimed_total, 2) > 0,
            422,
            'Approved amount cannot exceed the eligible claimed total of $'.number_format((float) $claim->claimed_total, 2).'.',
        );

        $reimbursementQueued = false;

        DB::transaction(function () use ($fulfillment, $claim, $brandUser, $amount, $note, &$reimbursementQueued): void {
            // Lock and re-check so two concurrent approvals can't both release
            // the unused reserve back to the fund.
            $lockedClaim = ProductPurchaseClaim::whereKey($claim->id)->lockForUpdate()->first();
            abort_if(
                $lockedClaim === null || $lockedClaim->isApproved(),
                409,
                'This purchase receipt has already been approved.',
            );
            $fulfillment->refresh();

            $claim->update([
                'status' => ProductPurchaseClaim::STATUS_APPROVED,
                'approved_amount' => $amount,
                'reviewer_note' => $note,
                'reviewed_by_user_id' => $brandUser->id,
                'reviewed_at' => now(),
            ]);

            // Release any unused cap allowance back to the brand's product funding immediately.
            $reserved = (string) $fulfillment->reserved_amount;
            if (bccomp($reserved, $amount, 2) > 0) {
                $unused = bcsub($reserved, $amount, 2);
                if ($fulfillment->funding !== null) {
                    $this->funding->releaseUnusedReservation($fulfillment->funding, $unused);
                }
                $fulfillment->update(['reserved_amount' => $amount]);
            }

            $this->log($fulfillment, $brandUser, 'expense_approved', array_filter([
                'approved_amount' => $amount,
                'claimed_total' => (string) $claim->claimed_total,
                'note' => $note,
            ]));

            $reimbursementQueued = $this->releaseReimbursementIfEligible($fulfillment->fresh(['claim', 'creator']));
        });

        $this->notifyCreator($fulfillment, 'expense_approved');
        if ($reimbursementQueued) {
            $this->notifyCreator($fulfillment, 'reimbursement_queued');
        }

        return $claim->fresh();
    }

    /**
     * Brand asks the creator to correct or clarify their receipt before approval.
     */
    public function requestClaimCorrections(
        ProductFulfillment $fulfillment,
        User $brandUser,
        string $reason,
    ): ProductPurchaseClaim {
        $claim = $fulfillment->claim;
        abort_unless($claim !== null, 422, 'The creator has not submitted a purchase receipt yet.');
        abort_if($claim->isApproved(), 409, 'This purchase receipt has already been approved.');
        // A cancelled job can't be resubmitted, so it can only be approved or rejected.
        abort_unless($fulfillment->isApproved(), 409, 'This job has ended — approve or reject the receipt instead.');

        DB::transaction(function () use ($fulfillment, $claim, $brandUser, $reason): void {
            $claim->update([
                'status' => ProductPurchaseClaim::STATUS_CORRECTIONS_REQUESTED,
                'reviewer_note' => $reason,
                'reviewed_by_user_id' => $brandUser->id,
                'reviewed_at' => now(),
            ]);

            $this->log($fulfillment, $brandUser, 'expense_corrections_requested', ['reason' => $reason]);
        });

        $this->notifyCreator($fulfillment, 'expense_corrections_requested');

        return $claim->fresh();
    }

    /**
     * Brand rejects an ineligible receipt. While the job is active the creator
     * can still submit a corrected receipt, so the reserve is kept. On a job
     * that was cancelled after purchase the rejection is final, so the reserve
     * goes back to the brand's fund.
     */
    public function rejectPurchaseClaim(
        ProductFulfillment $fulfillment,
        User $brandUser,
        string $reason,
    ): ProductPurchaseClaim {
        $claim = $fulfillment->claim;
        abort_unless($claim !== null, 422, 'The creator has not submitted a purchase receipt yet.');
        abort_if($claim->isApproved(), 409, 'This purchase receipt has already been approved.');

        DB::transaction(function () use ($fulfillment, $claim, $brandUser, $reason): void {
            $claim->update([
                'status' => ProductPurchaseClaim::STATUS_REJECTED,
                'reviewer_note' => $reason,
                'reviewed_by_user_id' => $brandUser->id,
                'reviewed_at' => now(),
            ]);

            $releasedReserve = null;
            if ($fulfillment->isCancelledWithClaim() && bccomp((string) $fulfillment->reserved_amount, '0.00', 2) > 0) {
                $releasedReserve = (string) $fulfillment->reserved_amount;
                if ($fulfillment->funding !== null) {
                    $this->funding->releaseUnusedReservation($fulfillment->funding, $releasedReserve);
                }
                $fulfillment->update(['reserved_amount' => '0.00']);
            }

            $this->log($fulfillment, $brandUser, 'expense_rejected', array_filter([
                'reason' => $reason,
                'released_reserve' => $releasedReserve,
            ]));
        });

        $this->notifyCreator($fulfillment, 'expense_rejected');

        return $claim->fresh();
    }

    /**
     * Creator confirms physical receipt/collection of the product. Starts the
     * content deadline once; repeat confirmations change nothing.
     */
    public function confirmReceipt(ProductFulfillment $fulfillment, User $creatorUser): ProductFulfillment
    {
        abort_unless($fulfillment->isApproved(), 403, 'The brand has not approved this product request.');

        if ($fulfillment->isReceived()) {
            return $fulfillment;
        }

        if ($fulfillment->isPurchaseMethod()) {
            abort_unless(
                $fulfillment->shipment_status === ProductFulfillment::SHIPMENT_PURCHASED,
                409,
                'Upload your purchase receipt before confirming you have the product.',
            );
        } else {
            abort_unless(
                $fulfillment->shipment_status === ProductFulfillment::SHIPMENT_SHIPPED,
                409,
                'The brand has not shipped this product yet.',
            );
        }

        DB::transaction(function () use ($fulfillment, $creatorUser): void {
            $receivedAt = now();
            $days = (int) ($fulfillment->terms['content_days_after_receipt']
                ?? CampaignProductPolicy::DEFAULT_CONTENT_DAYS);

            $attributes = [
                'shipment_status' => ProductFulfillment::SHIPMENT_RECEIVED,
                'received_at' => $receivedAt,
                'content_due_at' => $receivedAt->copy()->addDays($days),
            ];

            // A late delivery is settled by arrival.
            if ($fulfillment->late_reason === ProductFulfillment::LATE_DELIVERY) {
                $attributes += ['late_at' => null, 'late_reason' => null];
            }

            // Arrival settles a "delayed" report; other problems need the brand.
            if ($fulfillment->problem_type === 'delayed') {
                $attributes += ['problem_type' => null, 'problem_details' => null, 'problem_reported_at' => null];
                $this->log($fulfillment, $creatorUser, 'problem_resolved', ['resolution' => 'Arrived']);
            }

            $fulfillment->update($attributes);

            $this->log($fulfillment, $creatorUser, 'received', ['content_days' => $days]);
        });

        $this->notifyBrand($fulfillment, 'received');

        return $fulfillment->fresh();
    }

    /**
     * Creator reports a delayed, lost, damaged or wrong product.
     */
    public function reportProblem(ProductFulfillment $fulfillment, User $creatorUser, string $type, string $details): ProductFulfillment
    {
        abort_unless($fulfillment->isApproved(), 403);
        abort_unless(
            $fulfillment->shipped_at !== null
                || ($fulfillment->isPurchaseMethod() && in_array($fulfillment->shipment_status, [
                    ProductFulfillment::SHIPMENT_PURCHASED,
                    ProductFulfillment::SHIPMENT_RECEIVED,
                ], true)),
            409,
            'You can report a problem once the product has shipped or been purchased.',
        );
        abort_if($fulfillment->hasOpenProblem(), 409, 'A problem is already open for this product.');

        DB::transaction(function () use ($fulfillment, $creatorUser, $type, $details): void {
            $fulfillment->update([
                'problem_type' => $type,
                'problem_details' => $details,
                'problem_reported_at' => now(),
            ]);

            $this->log($fulfillment, $creatorUser, 'problem_reported', ['type' => $type, 'details' => $details]);
        });

        $this->notifyBrand($fulfillment, 'problem_reported');

        return $fulfillment->fresh();
    }

    /**
     * Brand resolves an open problem: optionally re-ship (resets shipment and
     * the deadline) or extend the content deadline. Both need a reason.
     */
    public function resolveProblem(
        ProductFulfillment $fulfillment,
        User $brandUser,
        string $resolution,
        bool $reship,
        ?int $extendDays,
    ): ProductFulfillment {
        abort_unless($fulfillment->hasOpenProblem(), 409, 'There is no open problem to resolve.');

        $allowReship = $reship && $fulfillment->isBrandShipMethod();

        DB::transaction(function () use ($fulfillment, $brandUser, $resolution, $allowReship, $extendDays): void {
            $attributes = [
                'problem_type' => null,
                'problem_details' => null,
                'problem_reported_at' => null,
            ];

            if ($allowReship) {
                $attributes += [
                    'shipment_status' => ProductFulfillment::SHIPMENT_READY_TO_SHIP,
                    'carrier' => null,
                    'tracking_number' => null,
                    'tracking_url' => null,
                    'shipped_at' => null,
                    'received_at' => null,
                    'content_due_at' => null,
                    'ship_due_at' => $this->shipDueFromNow(),
                    'delivery_due_at' => null,
                    'late_at' => null,
                    'late_reason' => null,
                ];
            } elseif ($extendDays !== null && $extendDays > 0 && $fulfillment->content_due_at !== null) {
                $attributes['content_due_at'] = $fulfillment->content_due_at->copy()->addDays($extendDays);
            }

            $fulfillment->update($attributes);

            $this->log($fulfillment, $brandUser, 'problem_resolved', array_filter([
                'resolution' => $resolution,
                'reship' => $allowReship ?: null,
                'extended_days' => $allowReship ? null : $extendDays,
            ]));
        });

        $this->notifyCreator($fulfillment, 'problem_resolved');

        return $fulfillment->fresh();
    }

    /**
     * Brand accepts the submitted content, completing the product job. For
     * creator-purchased products, this also queues the reimbursement payout
     * immediately if the receipt has already been approved.
     *
     * With $automatic the platform accepts it because the brand let the
     * review window run out ($brandUser is then null).
     */
    public function acceptContent(ProductFulfillment $fulfillment, ?User $brandUser, bool $automatic = false): ProductFulfillment
    {
        abort_if($fulfillment->content_approved_at !== null, 409, 'This content has already been accepted.');
        abort_unless($fulfillment->isApproved(), 409, 'This product arrangement is no longer active.');

        $entry = $fulfillment->entry;
        abort_unless(
            $entry !== null
                && $entry->submitted_at !== null
                && ! in_array($entry->status, ['draft', 'rejected', 'disqualified'], true),
            422,
            'The creator has not submitted content for review yet.',
        );

        $event = $automatic ? 'content_auto_accepted' : 'content_accepted';
        $reimbursementQueued = false;

        DB::transaction(function () use ($fulfillment, $brandUser, $entry, $event, &$reimbursementQueued): void {
            $fulfillment->update([
                'content_approved_at' => now(),
                'content_approved_by_user_id' => $brandUser?->id,
                'content_approved_submission_at' => $entry->submitted_at,
                'late_at' => null,
                'late_reason' => null,
            ]);

            $this->log($fulfillment, $brandUser, $event);

            if ($fulfillment->isPurchaseMethod()) {
                $reimbursementQueued = $this->releaseReimbursementIfEligible($fulfillment->fresh(['claim', 'creator']));
            }
        });

        $this->notifyCreator($fulfillment, $event);

        if ($reimbursementQueued) {
            $this->notifyCreator($fulfillment, 'reimbursement_queued');
        }

        if ($automatic) {
            $this->notifyBrand($fulfillment, $event);
        }

        return $fulfillment->fresh();
    }

    /**
     * A deadline passed (shipping, delivery or content). Flags the job so
     * both sides see it and either may cancel or the brand may extend.
     */
    public function markLate(ProductFulfillment $fulfillment, string $reason): ProductFulfillment
    {
        if ($fulfillment->isLate() || ! $fulfillment->isApproved()) {
            return $fulfillment;
        }

        DB::transaction(function () use ($fulfillment, $reason): void {
            $fulfillment->update(['late_at' => now(), 'late_reason' => $reason]);
            $this->log($fulfillment, null, 'late', ['stage' => $reason]);
        });

        $this->notifyBrand($fulfillment, 'late');
        $this->notifyCreator($fulfillment, 'late');

        return $fulfillment->fresh();
    }

    /**
     * The brand left a request unreviewed past the platform's review window.
     */
    public function expireRequest(ProductFulfillment $fulfillment): ProductFulfillment
    {
        if ($fulfillment->status !== ProductFulfillment::STATUS_REQUESTED) {
            return $fulfillment;
        }

        DB::transaction(function () use ($fulfillment): void {
            $fulfillment->update(['status' => ProductFulfillment::STATUS_EXPIRED]);
            $this->log($fulfillment, null, 'expired');
        });

        $this->notifyCreator($fulfillment, 'expired');
        $this->notifyBrand($fulfillment, 'expired');

        return $fulfillment->fresh();
    }

    /**
     * End the arrangement. The creator may withdraw a pending request; once
     * hired, either side may cancel only after a deadline has been missed.
     * Accepted content is final.
     *
     * For purchase arrangements: release reserved funds ONLY if no purchase
     * receipt has been submitted yet; retain the reserve once the creator has
     * spent money so authorized purchases are never silently erased.
     */
    public function cancel(ProductFulfillment $fulfillment, User $user, string $reason): ProductFulfillment
    {
        abort_if($fulfillment->content_approved_at !== null, 409, 'This product job is already complete.');

        $withdrawingRequest = $fulfillment->status === ProductFulfillment::STATUS_REQUESTED
            && $fulfillment->creator?->user_id === $user->id;

        abort_unless(
            $withdrawingRequest || ($fulfillment->isApproved() && $fulfillment->isLate()),
            409,
            'This product job can only be cancelled after a deadline has been missed.',
        );

        $byBrand = $fulfillment->creator?->user_id !== $user->id;

        DB::transaction(function () use ($fulfillment, $user, $reason): void {
            $updates = [
                'status' => ProductFulfillment::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $user->id,
                'cancellation_reason' => $reason,
            ];

            $canReleaseReserve = $fulfillment->isPurchaseMethod()
                && $fulfillment->shipment_status === ProductFulfillment::SHIPMENT_AWAITING_PURCHASE
                && ! $fulfillment->claim()->exists()
                && bccomp((string) $fulfillment->reserved_amount, '0.00', 2) > 0;

            if ($canReleaseReserve) {
                if ($fulfillment->funding !== null) {
                    $this->funding->releaseUnusedReservation(
                        $fulfillment->funding,
                        (string) $fulfillment->reserved_amount,
                    );
                }
                $updates['reserved_amount'] = '0.00';
            }

            $fulfillment->update($updates);

            $this->log($fulfillment, $user, 'cancelled', ['reason' => $reason]);
        });

        $byBrand
            ? $this->notifyCreator($fulfillment, 'cancelled')
            : $this->notifyBrand($fulfillment, 'cancelled');

        return $fulfillment->fresh();
    }

    /**
     * Brand gives a late job more time: the overdue stage's due date moves
     * to now + $days and the late flag clears.
     */
    public function extendDeadline(ProductFulfillment $fulfillment, User $brandUser, int $days): ProductFulfillment
    {
        abort_unless($fulfillment->isApproved() && $fulfillment->isLate(), 409, 'Only a late product job can be extended.');

        $column = match ($fulfillment->late_reason) {
            ProductFulfillment::LATE_SHIPPING => 'ship_due_at',
            ProductFulfillment::LATE_DELIVERY => 'delivery_due_at',
            default => 'content_due_at',
        };

        DB::transaction(function () use ($fulfillment, $brandUser, $days, $column): void {
            $fulfillment->update([
                $column => now()->addDays($days),
                'late_at' => null,
                'late_reason' => null,
            ]);

            $this->log($fulfillment, $brandUser, 'deadline_extended', ['days' => $days, 'stage' => $column]);
        });

        $this->notifyCreator($fulfillment, 'deadline_extended');

        return $fulfillment->fresh();
    }

    /**
     * The creator's arrangement for a campaign, if any.
     */
    public function forCreator(CreatorProfile $creator, Campaign $campaign): ?ProductFulfillment
    {
        return ProductFulfillment::where('campaign_id', $campaign->id)
            ->where('creator_profile_id', $creator->id)
            ->first();
    }

    /**
     * Gate entry submission on product campaigns: the creator must be hired
     * and holding the product. Returns the arrangement (null when the
     * campaign has no product policy).
     */
    public function assertCanSubmit(CreatorProfile $creator, Campaign $campaign): ?ProductFulfillment
    {
        if ($campaign->productPolicy === null) {
            return null;
        }

        $fulfillment = $this->forCreator($creator, $campaign);

        abort_unless(
            $fulfillment?->isApproved() ?? false,
            403,
            'This campaign includes a product. Request it and wait for the brand to approve you before entering.',
        );
        abort_unless(
            $fulfillment->isReceived(),
            403,
            'Confirm you have received the product before submitting your entry.',
        );

        return $fulfillment;
    }

    /**
     * Attach the creator's entry to their arrangement the first time it is saved.
     */
    public function linkEntry(Entry $entry): void
    {
        ProductFulfillment::where('campaign_id', $entry->campaign_id)
            ->where('creator_profile_id', $entry->creator_profile_id)
            ->whereNull('entry_id')
            ->update(['entry_id' => $entry->id]);
    }

    private function resolveChosenMethod(CampaignProductPolicy $policy, ?string $chosenMethod): string
    {
        if ($policy->fulfillment_method !== CampaignProductPolicy::METHOD_EITHER) {
            return $policy->fulfillment_method;
        }

        $method = $chosenMethod ?? CampaignProductPolicy::METHOD_BRAND_SHIPS;
        abort_unless(
            $policy->allowsMethod($method),
            422,
            'Selected product fulfillment method is not available for this campaign.',
        );

        return $method;
    }

    /**
     * Queue the exact-once reimbursement payout once BOTH brand expense
     * approval and brand content approval exist. Must be called inside an
     * open database transaction.
     */
    private function releaseReimbursementIfEligible(ProductFulfillment $fulfillment): bool
    {
        if (! $fulfillment->isReimbursementEligible() || $fulfillment->reimbursement_released_at !== null) {
            return false;
        }

        $claim = $fulfillment->claim;
        if ($claim === null) {
            return false;
        }

        $payout = app(PayoutService::class)->createProductReimbursementPayout($claim);

        $this->log($fulfillment, null, 'reimbursement_queued', [
            'amount' => (string) $payout->net_amount,
            'payout_id' => $payout->id,
        ]);

        return true;
    }

    private function shipDueFromNow(): CarbonInterface
    {
        return now()->addWeekdays(PlatformSetting::current()->days('product_ship_business_days'));
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function log(ProductFulfillment $fulfillment, ?User $actor, string $event, array $meta = []): void
    {
        ProductFulfillmentEvent::create([
            'product_fulfillment_id' => $fulfillment->id,
            'actor_user_id' => $actor?->id,
            'event' => $event,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    private function notifyBrand(ProductFulfillment $fulfillment, string $event): void
    {
        $fulfillment->loadMissing('campaign.brand.user', 'creator');

        $fulfillment->campaign?->brand?->user?->notify(
            new ProductFulfillmentUpdated($fulfillment, $event, forBrand: true)
        );
    }

    private function notifyCreator(ProductFulfillment $fulfillment, string $event): void
    {
        $fulfillment->loadMissing('campaign', 'creator.user');

        $fulfillment->creator?->user?->notify(
            new ProductFulfillmentUpdated($fulfillment, $event, forBrand: false)
        );
    }
}
