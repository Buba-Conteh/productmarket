<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

final class Platform extends Model
{
    use HasUlids;

    protected $fillable = [
        'name',
        'slug',
        'icon_url',
        'is_active',
        'sort_order',
    ];

    /**
     * Slugs of the platforms the product currently runs on, driven by
     * SOCIAL_ENABLED_PLATFORMS (the same switch as social connections).
     * "youtube" also enables YouTube Shorts.
     *
     * @return list<string>
     */
    public static function availableSlugs(): array
    {
        $enabled = (array) config('social_oauth.enabled_platforms', []);

        if (in_array('youtube', $enabled, true)) {
            $enabled[] = 'youtube-shorts';
        }

        return array_values(array_unique($enabled));
    }

    /**
     * Active platforms that brands may target and creators may publish to.
     *
     * @return Builder<self>
     */
    public static function available(): Builder
    {
        return self::query()
            ->where('is_active', true)
            ->whereIn('slug', self::availableSlugs())
            ->orderBy('sort_order');
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
