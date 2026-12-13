<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One creator's itemized purchase receipt and expense review for a
 * creator-purchased product fulfillment. Corrections update this same record
 * so one fulfillment can never produce a duplicate reimbursement payout.
 */
final class ProductPurchaseClaim extends Model
{
    use HasUlids;

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_CORRECTIONS_REQUESTED = 'corrections_requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'product_fulfillment_id',
        'status',
        'purchase_channel',
        'is_local_purchase',
        'order_id',
        'purchased_at',
        'currency',
        'product_subtotal',
        'tax_amount',
        'delivery_amount',
        'claimed_total',
        'approved_amount',
        'receipt_path',
        'receipt_original_name',
        'receipt_mime',
        'tracking_carrier',
        'tracking_number',
        'creator_note',
        'reviewer_note',
        'reviewed_by_user_id',
        'reviewed_at',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'is_local_purchase' => 'boolean',
            'purchased_at' => 'date',
            'product_subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'delivery_amount' => 'decimal:2',
            'claimed_total' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProductFulfillment::class, 'product_fulfillment_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function payout(): HasOne
    {
        return $this->hasOne(Payout::class, 'product_claim_id');
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED && $this->approved_amount !== null;
    }

    public function canCreatorEdit(): bool
    {
        return in_array($this->status, [
            self::STATUS_SUBMITTED,
            self::STATUS_CORRECTIONS_REQUESTED,
            self::STATUS_REJECTED,
        ], true);
    }
}
