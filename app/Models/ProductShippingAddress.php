<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A creator's private delivery address for one product arrangement. Personal
 * fields are encrypted at rest and only shown to the creator, the campaign's
 * brand and admins — never on public pages, logs or broadcasts.
 */
final class ProductShippingAddress extends Model
{
    use HasUlids;

    protected $fillable = [
        'product_fulfillment_id',
        'recipient_name',
        'phone',
        'line1',
        'line2',
        'city',
        'region',
        'postal_code',
        'country',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'recipient_name' => 'encrypted',
            'phone' => 'encrypted',
            'line1' => 'encrypted',
            'line2' => 'encrypted',
            'city' => 'encrypted',
            'region' => 'encrypted',
            'postal_code' => 'encrypted',
            'confirmed_at' => 'datetime',
        ];
    }

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProductFulfillment::class, 'product_fulfillment_id');
    }

    /** @return array<string, string|null> */
    public function toDisplayArray(): array
    {
        return [
            'recipient_name' => $this->recipient_name,
            'phone' => $this->phone,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'city' => $this->city,
            'region' => $this->region,
            'postal_code' => $this->postal_code,
            'country' => $this->country,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
        ];
    }
}
