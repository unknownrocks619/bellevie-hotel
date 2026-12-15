<?php

namespace App\Services\Sheet;

use RuntimeException;

/** A sync that could not run or was stopped on purpose; the message is safe to show to staff. */
class SyncException extends RuntimeException
{
}
