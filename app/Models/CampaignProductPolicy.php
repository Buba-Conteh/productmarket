<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A campaign's optional physical-product offer. Its presence turns on the
 * request → ship → receive flow before creators can submit an entry.
 */
final class CampaignProductPolicy extends Model
{
    use HasUlids;

    public const METHOD_BRAND_SHIPS = 'brand_ships';

    public const METHOD_CREATOR_PURCHASES = 'creator_purchases';

    public const METHOD_EITHER = 'either';

    /** @var list<string> */
    public const METHODS = [
        self::METHOD_BRAND_SHIPS,
        self::METHOD_CREATOR_PURCHASES,
        self::METHOD_EITHER,
    ];

    public const DEFAULT_CONTENT_DAYS = 14;

    protected $fillable = [
        'campaign_id',
        'fulfillment_method',
        'product_name',
        'product_description',
        'product_url',
        'product_value',
        'max_reimbursement_amount',
        'tax_allowance_pct',
        'covers_delivery_cost',
        'currency',
        'variant_notes',
        'purchase_channels',
        'eligible_countries',
        'max_units',
        'content_days_after_receipt',
    ];

    protected $appends = ['content_delivery_days'];

    protected function casts(): array
    {
        return [
            'product_value' => 'decimal:2',
            'max_reimbursement_amount' => 'decimal:2',
            'tax_allowance_pct' => 'decimal:2',
            'covers_delivery_cost' => 'boolean',
            'eligible_countries' => 'array',
            'max_units' => 'integer',
            'content_days_after_receipt' => 'integer',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function supportsShipping(): bool
    {
        return in_array($this->fulfillment_method, [
            self::METHOD_BRAND_SHIPS,
            self::METHOD_EITHER,
        ], true);
    }

    public function supportsPurchase(): bool
    {
        return in_array($this->fulfillment_method, [
            self::METHOD_CREATOR_PURCHASES,
            self::METHOD_EITHER,
        ], true);
    }

    public function allowsMethod(string $method): bool
    {
        return match ($method) {
            self::METHOD_BRAND_SHIPS => $this->supportsShipping(),
            self::METHOD_CREATOR_PURCHASES => $this->supportsPurchase(),
            default => false,
        };
    }

    /**
     * Days a creator has to deliver after receiving the product. A platform
     * rule from admin settings — brands cannot change it. (The legacy
     * content_days_after_receipt column is no longer used for new requests.)
     */
    public function getContentDeliveryDaysAttribute(): int
    {
        return once(fn (): int => PlatformSetting::current()->days('content_delivery_days'));
    }

    /** Empty list means the product is available anywhere. */
    public function shipsTo(string $countryCode): bool
    {
        $countries = $this->eligible_countries ?? [];

        return $countries === [] || in_array(strtoupper($countryCode), $countries, true);
    }

    /**
     * The terms a creator accepts when requesting the product. Snapshotted on
     * the fulfillment so later campaign edits cannot change an accepted deal.
     *
     * @return array<string, mixed>
     */
    public function termsSnapshot(?string $chosenMethod = null): array
    {
        $method = $chosenMethod ?? ($this->fulfillment_method === self::METHOD_EITHER
            ? self::METHOD_BRAND_SHIPS
            : $this->fulfillment_method);

        $snapshot = [
            'method' => $method,
            'product_name' => $this->product_name,
            'product_description' => $this->product_description,
            'product_url' => $this->product_url,
            'product_value' => $this->product_value,
            'variant_notes' => $this->variant_notes,
            'content_days_after_receipt' => $this->content_delivery_days,
        ];

        if ($method === self::METHOD_CREATOR_PURCHASES) {
            $snapshot += [
                'max_reimbursement_amount' => $this->max_reimbursement_amount,
                'tax_allowance_pct' => $this->tax_allowance_pct,
                'covers_delivery_cost' => (bool) $this->covers_delivery_cost,
                'purchase_channels' => $this->purchase_channels,
                'currency' => $this->currency ?? 'USD',
            ];
        }

        return $snapshot;
    }
}
