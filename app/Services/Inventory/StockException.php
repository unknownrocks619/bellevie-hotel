<?php

namespace App\Services\Inventory;

use RuntimeException;

/** A stock entry can't be posted or reversed; the message is shown to the user as is. */
class StockException extends RuntimeException
{
    /** @param string[] $problems */
    public static function shortages(array $problems): self
    {
        return new self('Not enough stock — ' . implode('; ', $problems) . '.');
    }
}
