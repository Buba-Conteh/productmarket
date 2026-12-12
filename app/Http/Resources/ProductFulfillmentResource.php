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

        return [
            'id' => $this->id,
            'campaign_id' => $this->campaign_id,
            'method' => $this->method,
            'status' => $this->status,
            'shipment_status' => $this->shipment_status,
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
