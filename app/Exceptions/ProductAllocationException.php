<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A product unit could not be reserved for a creator (units used up, or the
 * creator already had a product shipped for this campaign). The message is
 * safe to show to the brand.
 */
final class ProductAllocationException extends RuntimeException
{
    public static function unitsExhausted(): self
    {
        return new self('All product units for this campaign are already allocated.');
    }

    public static function alreadyShipped(): self
    {
        return new self('This creator already had a product shipped for this campaign, so a new unit cannot be reserved.');
    }
}
