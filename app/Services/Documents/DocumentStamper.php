<?php

namespace App\Services\Documents;

use App\Models\DocumentVersion;
use App\Models\Setting;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Builds the signed PDF with FPDI: every page of the exact version the signer saw, the signature and the signer's
 * name, title, company and date inside each box, then a signing record page (rendered with dompdf) at the end.
 * This is the one class to replace with a Node (pdf-lib) implementation if FPDI struggles with real files.
 */
class DocumentStamper
{
    /** Tests switch this off to read the page text. */
    public static bool $compress = true;

    /**
     * @param array $sig name, company, title, date (Y-m-d), png (binary), email, ip, user_agent, code_verified_at,
     *                   signed_at, sent_by, request_id, document_title, version, source_sha256
     * @return string the signed PDF's bytes
     */
    public function stamp(DocumentVersion $v, string $sourceBytes, array $sig): string
    {
        $tmp = [];
        try {
            $flat = $this->flatPng($sig['png']);
            $tmp[] = $imgPath = tempnam(sys_get_temp_dir(), 'sig') . '.png';
            file_put_contents($imgPath, $flat);
            [$imgW, $imgH] = getimagesizefromstring($flat);

            $pdf = new Fpdi('P', 'pt');
            $pdf->SetCompression(self::$compress);
            $pdf->SetAutoPageBreak(false);
            $pdf->SetCreator('Bellevie documents');
            $pdf->SetTitle($this->latin($sig['document_title'] ?? 'Signed document'));

            $count = $pdf->setSourceFile(StreamReader::createByString($sourceBytes));
            $byPage = collect($v->boxes())->groupBy('page');
            for ($n = 1; $n <= $count; $n++) {
                $tpl = $pdf->importPage($n);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
                foreach ($byPage->get($n, []) as $box) {
                    $this->drawBox($pdf, $box, (float) $size['width'], (float) $size['height'], $sig, $imgPath, $imgW, $imgH);
                }
            }

            // Signing record page(s).
            $record = $this->recordPdf($sig, $flat);
            $rc = $pdf->setSourceFile(StreamReader::createByString($record));
            for ($n = 1; $n <= $rc; $n++) {
                $tpl = $pdf->importPage($n);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
            }

            return $pdf->Output('S');
        } finally {
            foreach ($tmp as $f) {
                @unlink($f);
            }
        }
    }

    /** Signature in the top part of the box, four detail lines under it. Box = page fractions from the top-left. */
    private function drawBox(Fpdi $pdf, array $box, float $pw, float $ph, array $sig, string $imgPath, int $imgW, int $imgH): void
    {
        $bx = $box['x'] * $pw;
        $by = $box['y'] * $ph;
        $bw = $box['w'] * $pw;
        $bh = $box['h'] * $ph;
        $pad = min(3, $bw * 0.03);

        $fs = max(5, min(9, $bh * 0.085));
        $lh = $fs * 1.18;
        $lines = [
            $sig['name'],
            $sig['title'],
            $sig['company'],
            'Date: ' . \Carbon\Carbon::parse($sig['date'])->format('d M Y'),
        ];
        $textH = count($lines) * $lh;
        $sigH = max($bh * 0.35, $bh - $textH - $pad * 2);

        // Signature, fitted and centred horizontally, sitting on a thin line.
        $areaW = $bw - $pad * 2;
        $scale = min($areaW / max(1, $imgW), ($sigH - 2) / max(1, $imgH));
        $w = $imgW * $scale;
        $h = $imgH * $scale;
        $pdf->Image($imgPath, $bx + $pad + ($areaW - $w) / 2, $by + $pad + ($sigH - 2 - $h), $w, $h, 'PNG');
        $pdf->SetDrawColor(150, 150, 150);
        $pdf->SetLineWidth(0.4);
        $lineY = $by + $pad + $sigH;
        $pdf->Line($bx + $pad, $lineY, $bx + $bw - $pad, $lineY);

        $pdf->SetTextColor(17, 24, 39);
        $y = $lineY + 1;
        foreach ($lines as $i => $text) {
            $pdf->SetFont('Helvetica', $i === 0 ? 'B' : '', $fs);
            $pdf->SetXY($bx + $pad, $y);
            $pdf->Cell($areaW, $lh, $this->fit($pdf, $this->latin($text), $areaW), 0, 0, 'L');
            $y += $lh;
        }
    }

    /** The signing record as a PDF (dompdf). */
    private function recordPdf(array $sig, string $png): string
    {
        $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->timezone(config('app.timezone'))->format('d M Y, H:i:s T') : '—';
        $html = view('documents.signing-record', [
            'hotel' => Setting::get('hotel_name', 'Bellevie Hotel'),
            'sig' => $sig,
            'signedAt' => $fmt($sig['signed_at'] ?? null),
            'verifiedAt' => $fmt($sig['code_verified_at'] ?? null),
            'date' => \Carbon\Carbon::parse($sig['date'])->format('d M Y'),
            'image' => 'data:image/png;base64,' . base64_encode($png),
        ])->render();

        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();
        return $dompdf->output();
    }

    /** FPDF can't use PNG transparency: put the signature on white. */
    private function flatPng(string $png): string
    {
        $src = @imagecreatefromstring($png);
        if (!$src) {
            throw new \InvalidArgumentException('The signature image is not valid.');
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagepng($dst);
        return (string) ob_get_clean();
    }

    /** FPDF core fonts are Windows-1252. */
    private function latin(string $s): string
    {
        $out = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s);
        if ($out === false || $out === '') {
            $out = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        }
        return $out;
    }

    /** Shorten to fit the width, ending in "...". */
    private function fit(Fpdi $pdf, string $s, float $w): string
    {
        if ($pdf->GetStringWidth($s) <= $w) {
            return $s;
        }
        while ($s !== '' && $pdf->GetStringWidth($s . '...') > $w) {
            $s = substr($s, 0, -1);
        }
        return $s . '...';
    }
}
