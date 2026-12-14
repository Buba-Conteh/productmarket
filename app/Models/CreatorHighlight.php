<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A creator-chosen default highlight video (either a Trendnko entry upload or
 * a synced platform video), ordered by `position`. Pinned highlights lead the
 * creator's featured reel on directory cards, applications, and profiles.
 */
final class CreatorHighlight extends Model
{
    use HasUlids;

    public const MAX_HIGHLIGHTS = 6;

    public const SOURCE_ENTRY = 'entry';

    public const SOURCE_PLATFORM = 'platform';

    protected $fillable = [
        'creator_profile_id',
        'source',
        'source_id',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class);
    }
}
