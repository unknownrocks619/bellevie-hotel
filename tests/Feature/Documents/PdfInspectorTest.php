<?php

namespace Tests\Feature\Documents;

use App\Services\Documents\InvalidPdf;
use App\Services\Documents\PdfInspector;

class PdfInspectorTest extends DocumentTestCase
{
    public function test_reads_page_sizes_of_portrait_and_landscape_pages(): void
    {
        $sizes = (new PdfInspector())->pageSizes(self::pdf(['P', 'L']));

        $this->assertCount(2, $sizes);
        $this->assertEqualsWithDelta(595.28, $sizes[0][0], 0.1);
        $this->assertEqualsWithDelta(841.89, $sizes[0][1], 0.1);
        $this->assertEqualsWithDelta(841.89, $sizes[1][0], 0.1);
        $this->assertEqualsWithDelta(595.28, $sizes[1][1], 0.1);
    }

    public function test_garbage_bytes_throw_invalid_pdf(): void
    {
        $this->expectException(InvalidPdf::class);
        $this->expectExceptionMessage("This PDF can't be used");
        (new PdfInspector())->pageSizes('not a pdf at all');
    }

    /** A small A4 PDF with one page per orientation given ('P' / 'L'). */
    public static function pdf(array $pages = ['P']): string
    {
        $pdf = new \FPDF('P', 'pt', 'A4');
        $pdf->SetFont('Helvetica', '', 14);
        foreach ($pages as $i => $o) {
            $pdf->AddPage($o);
            $pdf->Text(60, 80, 'Test page ' . ($i + 1));
        }
        return $pdf->Output('S');
    }
}
