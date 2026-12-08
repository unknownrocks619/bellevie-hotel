<?php

namespace App\Services\Documents;

/** A PDF the server can't open (encrypted, damaged, or a format the free FPDI parser doesn't read). */
class InvalidPdf extends \RuntimeException
{
    public const MESSAGE = "This PDF can't be used. If it is password-protected, unlock it, or print it to PDF again and upload that.";

    public function __construct(string $message = self::MESSAGE, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
