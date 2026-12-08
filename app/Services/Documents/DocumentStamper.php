<?php

namespace App\Services\Documents;

use App\Models\DocumentVersion;

/**
 * Builds the signed PDF: the signature and the signer's details in every box, plus a signing record page.
 * This is the one class to replace with a Node (pdf-lib) implementation if FPDI struggles with real files.
 */
class DocumentStamper
{
    /**
     * @param array $sig name, company, title, date (Y-m-d), png (binary), email, ip, user_agent, code_verified_at,
     *                   signed_at, sent_by, request_id
     * @return string the signed PDF's bytes
     */
    public function stamp(DocumentVersion $v, string $sourceBytes, array $sig): string
    {
        throw new \RuntimeException('Not implemented yet.');
    }
}
