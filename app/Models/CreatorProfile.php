<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class CreatorProfile extends Model
{
    use HasUlids;

    protected $fillable = [
        'user_id',
        'display_name',
        'bio',
        'stripe_connect_id',
        'stripe_connect_status',
        'total_earned',
        'pending_earnings',
        'onboarding_completed_at',
    ];

    protected function casts(): array
    {
        return [
            'total_earned' => 'decimal:2',
            'pending_earnings' => 'decimal:2',
            'onboarding_completed_at' => 'datetime',
        ];
    }

    public function isOnboarded(): bool
    {
        return $this->onboarding_completed_at !== null;
    }

    public function canReceivePayouts(): bool
    {
        return $this->stripe_connect_id !== null && $this->stripe_connect_status === 'active';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function niches(): BelongsToMany
    {
        return $this->belongsToMany(Niche::class, 'creator_niches');
    }

    public function campaignApplications(): HasMany
    {
        return $this->hasMany(CampaignApplication::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    public function analytics(): HasMany
    {
        return $this->hasMany(CreatorAnalytic::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(CampaignInvitation::class);
    }

    public function productFulfillments(): HasMany
    {
        return $this->hasMany(ProductFulfillment::class);
    }

    public function highlights(): HasMany
    {
        return $this->hasMany(CreatorHighlight::class)->orderBy('position');
    }
}
