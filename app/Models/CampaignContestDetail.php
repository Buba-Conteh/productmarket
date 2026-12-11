<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CampaignContestDetail extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $fillable = [
        'campaign_id',
        'prize_amount',
        'runner_up_prize',
        'winner_entry_id',
        'winner_selected_at',
        'selection_notes',
        'winner_window_started_at',
        'winner_reminders_sent',
        'account_locked_at',
        'prize_split_at',
    ];

    protected function casts(): array
    {
        return [
            'prize_amount' => 'decimal:2',
            'runner_up_prize' => 'decimal:2',
            'winner_selected_at' => 'datetime',
            'winner_window_started_at' => 'datetime',
            'winner_reminders_sent' => 'integer',
            'account_locked_at' => 'datetime',
            'prize_split_at' => 'datetime',
        ];
    }

    /** No winner yet and the prize has not been split. */
    public function isUndecided(): bool
    {
        return $this->winner_entry_id === null && $this->prize_split_at === null;
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function winnerEntry(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'winner_entry_id');
    }
}
