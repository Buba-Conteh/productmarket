<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Confirmed brand funding dedicated to creator product purchase reimbursements.
 * Kept strictly separate from ordinary campaign escrow so product costs never
 * eat into promised prizes or service fees.
 */
final class ProductFunding extends Model
{
    use HasUlids;

    public const STATUS_FUNDED = 'funded';

    public const STATUS_PARTIALLY_RELEASED = 'partially_released';

    public const STATUS_EXHAUSTED = 'exhausted';

    public const STATUS_REFUNDED = 'refunded';

    protected $fillable = [
        'campaign_id',
        'brand_profile_id',
        'currency',
        'total_funded',
        'total_reserved',
        'total_released',
        'total_refunded',
        'stripe_payment_intent_id',
        'is_stub',
        'status',
        'funded_at',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'total_funded' => 'decimal:2',
            'total_reserved' => 'decimal:2',
            'total_released' => 'decimal:2',
            'total_refunded' => 'decimal:2',
            'is_stub' => 'boolean',
            'funded_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function fulfillments(): HasMany
    {
        return $this->hasMany(ProductFulfillment::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    /**
     * Uncommitted USD remaining in this funding record, computed with BCMath.
     */
    public function availableAmount(): string
    {
        $committed = bcadd(
            bcadd((string) $this->total_reserved, (string) $this->total_released, 2),
            (string) $this->total_refunded,
            2,
        );
        $available = bcsub((string) $this->total_funded, $committed, 2);

        return bccomp($available, '0.00', 2) < 0 ? '0.00' : $available;
    }
}
