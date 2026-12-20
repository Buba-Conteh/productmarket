<?php

declare(strict_types=1);

namespace App\Services\Social\Contracts;

use App\Models\SocialAccount;
use App\Services\Social\DataObjects\PlatformVideo;

/**
 * Providers that can look up specific videos, so ones too old for the recent
 * batch can still have their expiring cover URLs renewed.
 */
interface FetchesVideosById
{
    /**
     * Videos the platform no longer returns are omitted from the result.
     *
     * @param  list<string>  $platformVideoIds
     * @return PlatformVideo[]
     */
    public function fetchVideosByIds(SocialAccount $account, array $platformVideoIds): array;
}
