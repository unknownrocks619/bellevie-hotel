<?php

namespace App\Services\Sheet;

use RuntimeException;

/** A sync that could not run or was stopped on purpose; the message is safe to show to staff. */
class SyncException extends RuntimeException
{
    /** Google was too slow or unreachable: worth trying again straight away, unlike a refusal. */
    public bool $transient = false;

    public static function transient(string $message): self
    {
        $e = new self($message);
        $e->transient = true;

        return $e;
    }
}
