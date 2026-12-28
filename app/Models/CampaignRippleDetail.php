<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CampaignRippleDetail extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'campaign_id',
        'initial_fee',
        'rpm_rate',
        'milestone_interval',
        'max_payout_per_creator',
        'total_budget',
        'budget_spent',
        'auto_close_at_deadline',
        'earning_ends_at',
        'review_reminder_sent_at',
        'closing_refund_amount',
        'closing_refunded_at',
    ];

    /** The brand's refund is not shown to creators, who also load these terms. */
    protected $hidden = [
        'auto_close_at_deadline',
        'review_reminder_sent_at',
        'closing_refund_amount',
        'closing_refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'initial_fee' => 'decimal:2',
            'rpm_rate' => 'decimal:2',
            'milestone_interval' => 'integer',
            'max_payout_per_creator' => 'decimal:2',
            'total_budget' => 'decimal:2',
            'budget_spent' => 'decimal:2',
            'auto_close_at_deadline' => 'boolean',
            'earning_ends_at' => 'datetime',
            'review_reminder_sent_at' => 'datetime',
            'closing_refund_amount' => 'decimal:2',
            'closing_refunded_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
