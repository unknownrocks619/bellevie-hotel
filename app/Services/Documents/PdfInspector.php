<?php

namespace App\Services\Documents;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Checks, at upload, that the server can open a PDF with FPDI (the library that later stamps the signatures),
 * and reads each page's size in points. Any failure here is shown to staff, never to the signer.
 */
class PdfInspector
{
    /** @return array<int, array{0: float, 1: float}> [width, height] per page, in points */
    public function pageSizes(string $bytes): array
    {
        try {
            $pdf = new Fpdi('P', 'pt');
            $count = $pdf->setSourceFile(StreamReader::createByString($bytes));
            $sizes = [];
            for ($n = 1; $n <= $count; $n++) {
                $s = $pdf->getTemplateSize($pdf->importPage($n));
                $sizes[] = [round((float) $s['width'], 2), round((float) $s['height'], 2)];
            }
        } catch (\Throwable $e) {
            throw new InvalidPdf(InvalidPdf::MESSAGE, $e);
        }
        if (!$sizes) {
            throw new InvalidPdf();
        }
        return $sizes;
    }
}
