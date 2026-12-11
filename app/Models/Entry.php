<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\FileUploader;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Entry extends Model
{
    use HasUlids;

    protected $fillable = [
        'campaign_id',
        'creator_profile_id',
        'content_type_id',
        'type',
        'video_url',
        'video_duration_sec',
        'caption',
        'tags',
        'requirements_acknowledged',
        'usage_rights_accepted_at',
        'rights_transferred_at',
        'status',
        'rejection_reason',
        'approved_at',
        'live_at',
        'submitted_at',
    ];

    protected $appends = ['video_full_url'];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'requirements_acknowledged' => 'boolean',
            'approved_at' => 'datetime',
            'live_at' => 'datetime',
            'submitted_at' => 'datetime',
            'usage_rights_accepted_at' => 'datetime',
            'rights_transferred_at' => 'datetime',
        ];
    }

    public function getVideoFullUrlAttribute(): ?string
    {
        return FileUploader::url($this->video_url);
    }

    /**
     * True once the brand owns the video (creator agreed to ad usage rights
     * and the deal completed). Ownership allows download and ad use.
     */
    public function isOwnedByBrand(): bool
    {
        return $this->rights_transferred_at !== null;
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function contentType(): BelongsTo
    {
        return $this->belongsTo(ContentType::class);
    }

    public function platforms(): BelongsToMany
    {
        return $this->belongsToMany(Platform::class, 'entry_platforms')
            ->withPivot(['posted_url', 'verified_view_count', 'comment_count', 'last_synced_at', 'tiktok_publish_id', 'publish_status']);
    }

    public function pitchDetails(): HasOne
    {
        return $this->hasOne(EntryPitchDetail::class);
    }

    public function rippleEarnings(): HasMany
    {
        return $this->hasMany(EntryRippleEarning::class);
    }

    public function editRequests(): HasMany
    {
        return $this->hasMany(EntryEditRequest::class);
    }

    public function viewSyncLogs(): HasMany
    {
        return $this->hasMany(ViewSyncLog::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    public function messageThread(): HasOne
    {
        return $this->hasOne(MessageThread::class);
    }
}
