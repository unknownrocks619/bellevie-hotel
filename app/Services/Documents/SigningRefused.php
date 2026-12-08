<?php

namespace App\Services\Documents;

/** The signer can't sign with this link (state: signed | changed | replaced | expired | locked | cancelled | invalid | verify). */
class SigningRefused extends \RuntimeException
{
    public function __construct(public readonly string $state, string $message)
    {
        parent::__construct($message);
    }
}
