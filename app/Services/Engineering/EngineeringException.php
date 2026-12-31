<?php

namespace App\Services\Engineering;

use RuntimeException;

/** An Engineering action can't be done; the message is shown to the user as is. */
class EngineeringException extends RuntimeException
{
}
