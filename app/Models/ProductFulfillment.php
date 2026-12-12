<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One creator's product arrangement for one campaign. Arrangement status,
 * shipment status and content acceptance are tracked independently.
 */
final class ProductFulfillment extends Model
{
    use HasUlids;

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /** The brand did not review the request in time. */
    public const STATUS_EXPIRED = 'expired';

    public const LATE_SHIPPING = 'shipping';

    public const LATE_DELIVERY = 'delivery';

    public const LATE_CONTENT = 'content';

    public const SHIPMENT_AWAITING_ADDRESS = 'awaiting_address';

    public const SHIPMENT_READY_TO_SHIP = 'ready_to_ship';

    public const SHIPMENT_SHIPPED = 'shipped';

    public const SHIPMENT_RECEIVED = 'received';

    public const PROBLEM_TYPES = ['delayed', 'lost', 'damaged', 'wrong_item'];

    protected $fillable = [
        'campaign_id',
        'creator_profile_id',
        'entry_id',
        'method',
        'status',
        'shipment_status',
        'terms',
        'request_note',
        'variant_preference',
        'terms_accepted_at',
        'approved_at',
        'approved_by_user_id',
        'rejected_at',
        'rejection_reason',
        'carrier',
        'tracking_number',
        'tracking_url',
        'shipped_at',
        'received_at',
        'content_due_at',
        'problem_type',
        'problem_details',
        'problem_reported_at',
        'content_approved_at',
        'content_approved_by_user_id',
        'content_approved_submission_at',
        'ship_due_at',
        'delivery_due_at',
        'late_at',
        'late_reason',
        'cancelled_at',
        'cancelled_by_user_id',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'ship_due_at' => 'datetime',
            'delivery_due_at' => 'datetime',
            'late_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'terms' => 'array',
            'terms_accepted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'shipped_at' => 'datetime',
            'received_at' => 'datetime',
            'content_due_at' => 'datetime',
            'problem_reported_at' => 'datetime',
            'content_approved_at' => 'datetime',
            'content_approved_submission_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function address(): HasOne
    {
        return $this->hasOne(ProductShippingAddress::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ProductFulfillmentEvent::class)->orderBy('created_at');
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isReceived(): bool
    {
        return $this->received_at !== null;
    }

    public function hasOpenProblem(): bool
    {
        return $this->problem_reported_at !== null;
    }

    public function isLate(): bool
    {
        return $this->late_at !== null;
    }

    /** Hired and holding the product — the creator may make and submit content. */
    public function canSubmitContent(): bool
    {
        return $this->isApproved() && $this->isReceived();
    }
}
