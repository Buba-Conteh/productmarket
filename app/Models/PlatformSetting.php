<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PlatformSetting extends Model
{
    public $incrementing = false;

    public const UPDATED_AT = 'updated_at';

    public const CREATED_AT = null;

    protected $fillable = [
        'id',
        'platform_fee_pct',
        'contest_split_first',
        'contest_split_second',
        'contest_split_third',
        'contest_split_pool',
        'min_creator_payout',
        'referral_creator_bonus',
        'referral_brand_credit',
        ...self::DEADLINE_FIELDS,
    ];

    /**
     * Timer lengths (days) admins control; brands can never change them.
     * Defaults follow JoinBrands' published timers, except
     * ripple_earning_days, which is ours.
     */
    public const DEADLINE_FIELDS = [
        'product_request_review_days',
        'product_ship_business_days',
        'product_transit_days',
        'content_delivery_days',
        'content_review_days',
        'max_campaign_days',
        'winner_selection_days',
        'winner_fallback_days',
        'ripple_earning_days',
    ];

    public const DEADLINE_DEFAULTS = [
        'product_request_review_days' => 5,
        'product_ship_business_days' => 3,
        'product_transit_days' => 8,
        'content_delivery_days' => 10,
        'content_review_days' => 10,
        'max_campaign_days' => 90,
        'winner_selection_days' => 7,
        'winner_fallback_days' => 14,
        'ripple_earning_days' => 14,
    ];

    protected function casts(): array
    {
        return [
            ...array_fill_keys(self::DEADLINE_FIELDS, 'integer'),
            'platform_fee_pct' => 'decimal:2',
            'contest_split_first' => 'decimal:2',
            'contest_split_second' => 'decimal:2',
            'contest_split_third' => 'decimal:2',
            'contest_split_pool' => 'decimal:2',
            'min_creator_payout' => 'decimal:2',
            'referral_creator_bonus' => 'decimal:2',
            'referral_brand_credit' => 'decimal:2',
        ];
    }

    public static function current(): self
    {
        return self::firstOrCreate(['id' => 1]);
    }

    /**
     * A timer length in days, falling back to the default if the row predates
     * the column (e.g. a freshly created settings row before refresh).
     */
    public function days(string $field): int
    {
        return (int) ($this->getAttribute($field) ?? self::DEADLINE_DEFAULTS[$field]);
    }
}
