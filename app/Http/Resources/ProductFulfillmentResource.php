<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ProductFulfillment;
use App\Models\ProductFulfillmentEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product arrangement as shown to its creator or the campaign's brand.
 * The address is opt-in: list views never include it.
 *
 * @mixin ProductFulfillment
 */
final class ProductFulfillmentResource extends JsonResource
{
    private bool $withPrivateDetails = false;

    /** @var array<string, mixed>|null */
    private ?array $creatorProof = null;

    /** Include the delivery address and event history (detail pages only). */
    public function withPrivateDetails(): self
    {
        $this->withPrivateDetails = true;

        return $this;
    }

    /**
     * Attach rich creator proof (avatar, country, social reach, niches,
     * completed entries, and featured videos) for brand review views.
     *
     * @param  array<string, mixed>|null  $proof
     */
    public function withCreatorProof(?array $proof): self
    {
        $this->creatorProof = $proof;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $entry = $this->relationLoaded('entry') ? $this->entry : null;
        $creator = $this->relationLoaded('creator') ? $this->creator : null;
        $claim = $this->relationLoaded('claim') ? $this->claim : null;
        $claimPayout = ($claim !== null && $claim->relationLoaded('payout')) ? $claim->payout : null;
        $isBrandViewer = $request->user()?->brandProfile?->id !== null
            && $request->user()?->brandProfile?->id === $this->campaign?->brand_profile_id;

        return [
            'id' => $this->id,
            'campaign_id' => $this->campaign_id,
            'method' => $this->method,
            'status' => $this->status,
            'shipment_status' => $this->shipment_status,
            'reserved_amount' => (string) ($this->reserved_amount ?? '0.00'),
            'terms' => $this->terms,
            'request_note' => $this->request_note,
            'variant_preference' => $this->variant_preference,
            'terms_accepted_at' => $this->terms_accepted_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejected_at' => $this->rejected_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'carrier' => $this->carrier,
            'tracking_number' => $this->tracking_number,
            'tracking_url' => $this->tracking_url,
            'shipped_at' => $this->shipped_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'content_due_at' => $this->content_due_at?->toIso8601String(),
            'problem_type' => $this->problem_type,
            'problem_details' => $this->problem_details,
            'problem_reported_at' => $this->problem_reported_at?->toIso8601String(),
            'content_approved_at' => $this->content_approved_at?->toIso8601String(),
            'reimbursement_released_at' => $this->reimbursement_released_at?->toIso8601String(),
            'ship_due_at' => $this->ship_due_at?->toIso8601String(),
            'delivery_due_at' => $this->delivery_due_at?->toIso8601String(),
            'late_at' => $this->late_at?->toIso8601String(),
            'late_reason' => $this->late_reason,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'creator' => $this->creatorProof ?? ($creator ? [
                'id' => $creator->id,
                'display_name' => $creator->display_name,
                'avatar' => $creator->user?->avatar,
            ] : null),
            'entry' => $entry ? [
                'id' => $entry->id,
                'status' => $entry->status,
                'submitted_at' => $entry->submitted_at?->toIso8601String(),
            ] : null,
            'claim' => $claim ? [
                'id' => $claim->id,
                'status' => $claim->status,
                'purchase_channel' => $claim->purchase_channel,
                'is_local_purchase' => $claim->is_local_purchase,
                'purchased_at' => $claim->purchased_at?->toDateString(),
                'currency' => $claim->currency,
                'product_subtotal' => (string) $claim->product_subtotal,
                'tax_amount' => (string) $claim->tax_amount,
                'delivery_amount' => (string) $claim->delivery_amount,
                'claimed_total' => (string) $claim->claimed_total,
                'approved_amount' => $claim->approved_amount !== null ? (string) $claim->approved_amount : null,
                'reviewer_note' => $claim->reviewer_note,
                'reviewed_at' => $claim->reviewed_at?->toIso8601String(),
                'submitted_at' => $claim->submitted_at?->toIso8601String(),
                'payout' => $claimPayout ? [
                    'id' => $claimPayout->id,
                    'status' => $claimPayout->status,
                    'net_amount' => (string) $claimPayout->net_amount,
                    'paid_at' => $claimPayout->paid_at?->toIso8601String(),
                ] : null,
                // Private order ID, tracking, creator note & receipt link are detail-page only.
                'order_id' => $this->when($this->withPrivateDetails, $claim->order_id),
                'tracking_carrier' => $this->when($this->withPrivateDetails, $claim->tracking_carrier),
                'tracking_number' => $this->when($this->withPrivateDetails, $claim->tracking_number),
                'creator_note' => $this->when($this->withPrivateDetails, $claim->creator_note),
                'receipt_original_name' => $this->when($this->withPrivateDetails, $claim->receipt_original_name),
                'receipt_mime' => $this->when($this->withPrivateDetails, $claim->receipt_mime),
                'receipt_url' => $this->when(
                    $this->withPrivateDetails,
                    fn (): string => $isBrandViewer
                        ? "/campaigns/{$this->campaign_id}/products/{$this->id}/claim/receipt"
                        : "/products/{$this->id}/claim/receipt",
                ),
            ] : null,
            'address' => $this->when(
                $this->withPrivateDetails,
                fn () => $this->address?->toDisplayArray(),
            ),
            'events' => $this->when(
                $this->withPrivateDetails,
                fn () => $this->events->map(fn (ProductFulfillmentEvent $event): array => [
                    'id' => $event->id,
                    'event' => $event->event,
                    'meta' => $event->meta,
                    'actor_name' => $event->actor?->name,
                    'created_at' => $event->created_at?->toIso8601String(),
                ])->all(),
            ),
        ];
    }
}
