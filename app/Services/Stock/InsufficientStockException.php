<?php

namespace App\Services\Stock;

use RuntimeException;

/**
 * Raised when a movement would take physical stock (or available stock) below what is allowed.
 * The message is user-facing (French).
 */
class InsufficientStockException extends RuntimeException
{
    public static function forItem(string $name, float $available, float $requested): self
    {
        return new self(sprintf(
            'Stock insuffisant pour « %s » : disponible %s, demandé %s.',
            $name,
            number_format($available, 2, ',', ' '),
            number_format($requested, 2, ',', ' ')
        ));
    }
}
