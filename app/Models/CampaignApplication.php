<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CampaignApplication extends Model
{
    use HasUlids;

    protected $fillable = [
        'campaign_id',
        'creator_profile_id',
        'pitch',
        'proposed_rate',
        'variant_preference',
        'product_method',
        'product_terms_accepted_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'proposed_rate' => 'decimal:2',
            'product_terms_accepted_at' => 'datetime',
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
}
