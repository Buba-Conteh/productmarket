<?php

declare(strict_types=1);

namespace App\Services\Social\DataObjects;

use Carbon\CarbonImmutable;

final readonly class TokenSet
{
    /**
     * @param  list<string>|null  $scopes  scopes the provider reports as granted; null when it does not say
     */
    public function __construct(
        public string $accessToken,
        public ?string $refreshToken = null,
        public ?CarbonImmutable $expiresAt = null,
        public ?array $scopes = null,
    ) {}
}
