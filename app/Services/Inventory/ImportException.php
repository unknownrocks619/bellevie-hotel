<?php

namespace App\Services\Inventory;

use RuntimeException;

/** A CSV import was refused: `errors` lists every problem ("Row 4: …"). Nothing was imported. */
class ImportException extends RuntimeException
{
    public function __construct(public array $errors)
    {
        parent::__construct(implode("\n", $errors));
    }
}
