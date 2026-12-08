<?php

namespace Tests\Feature\Documents;

use App\Services\Documents\DocumentStamper;
use App\Services\Documents\PdfInspector;

class DocumentStamperTest extends DocumentTestCase
{
    protected function tearDown(): void
    {
        DocumentStamper::$compress = true;
        parent::tearDown();
    }

    private function png(): string
    {
        $img = imagecreatetruecolor(400, 120);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127)); // fully transparent
        imagesetthickness($img, 3);
        imageline($img, 10, 100, 390, 20, imagecolorallocate($img, 10, 30, 80));
        ob_start();
        imagepng($img);
        return ob_get_clean();
    }

    private function sig(array $over = []): array
    {
        return $over + [
            'name' => 'Mbuyi Kabasele', 'company' => 'Acme NGO', 'title' => 'Director', 'date' => '2026-12-08',
            'png' => $this->png(), 'email' => 'client@example.test', 'ip' => '203.0.113.5', 'user_agent' => 'Mozilla/5.0 Test',
            'code_verified_at' => now(), 'signed_at' => now(), 'sent_by' => 'Front Office', 'request_id' => 42,
            'document_title' => 'Hall hire contract', 'version' => 1, 'source_sha256' => str_repeat('a', 64),
        ];
    }

    private function stamp(array $pages, array $fields, array $sig = []): string
    {
        $doc = $this->document();
        $v = $this->storedVersion($doc, $pages, $fields);
        return app(DocumentStamper::class)->stamp($v, $this->files[$v->public_id], $this->sig($sig));
    }

    public function test_signed_copy_has_only_the_document_pages(): void
    {
        $out = $this->stamp(['P', 'P'], [['id' => 'a', 'page' => 2, 'x' => 0.1, 'y' => 0.75, 'w' => 0.35, 'h' => 0.12]]);
        $this->assertStringStartsWith('%PDF', $out);
        $this->assertCount(2, (new PdfInspector())->pageSizes($out));
    }

    public function test_signing_record_is_its_own_pdf(): void
    {
        $out = app(DocumentStamper::class)->record($this->sig(['signed_sha256' => str_repeat('b', 64)]));
        $this->assertStringStartsWith('%PDF', $out);
        $this->assertGreaterThanOrEqual(1, count((new PdfInspector())->pageSizes($out)));
    }

    public function test_landscape_page_keeps_size(): void
    {
        $out = $this->stamp(['P', 'L'], [['id' => 'a', 'page' => 2, 'x' => 0.6, 'y' => 0.7, 'w' => 0.3, 'h' => 0.2]]);
        $sizes = (new PdfInspector())->pageSizes($out);
        $this->assertEqualsWithDelta(841.89, $sizes[1][0], 0.5);
        $this->assertEqualsWithDelta(595.28, $sizes[1][1], 0.5);
    }

    public function test_transparent_png_and_accented_name_do_not_fail(): void
    {
        $out = $this->stamp(['P'], [['id' => 'a', 'page' => 1, 'x' => 0.1, 'y' => 0.7, 'w' => 0.4, 'h' => 0.15]], ['name' => 'Željko Ćorić', 'company' => 'Société Générale']);
        $this->assertStringStartsWith('%PDF', $out);
    }

    public function test_output_contains_signer_details(): void
    {
        DocumentStamper::$compress = false;
        $out = $this->stamp(['P'], [['id' => 'a', 'page' => 1, 'x' => 0.1, 'y' => 0.7, 'w' => 0.4, 'h' => 0.15]]);
        $this->assertStringContainsString('Kabasele', $out);
        $this->assertStringContainsString('Director', $out);
        $this->assertStringContainsString('08 Dec 2026', $out);
    }
}
