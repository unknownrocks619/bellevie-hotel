<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Proforma;
use App\Models\Setting;
use Cloudinary\Cloudinary;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PDF copies of lead invoices and collated (company) invoices.
 *
 * render() builds the PDF with dompdf (package dompdf/dompdf) from admin/leads/invoice.blade.php, the same
 * page staff open to print. store() uploads it to Cloudinary as a **private** asset (delivery type
 * "private", folder {upload_folder}/invoices/{year}): no public URL; downloads get a signed link that
 * expires after LINK_SECONDS. The outcome is written to the invoice's pdf_* columns.
 */
class InvoicePdf
{
    public const DELIVERY_TYPE = 'private';
    public const LINK_SECONDS = 300;

    public static function available(): bool
    {
        return class_exists(\Dompdf\Dompdf::class);
    }

    /** The PDF bytes. */
    public function render(Invoice $invoice): string
    {
        if (!self::available()) {
            throw new \RuntimeException('PDF support is not installed on the server (run: composer require dompdf/dompdf).');
        }
        $hotel = ['logo' => $this->logoDataUri()] + Setting::hotelProfile();
        if ($invoice->coversStays()) {
            $invoice->loadMissing(['company' => fn ($q) => $q->withTrashed(), 'creator', 'bookings.payments', 'stays.allocations.payment']);
            $html = view($invoice->type === 'stay' ? 'admin.invoices.stay' : 'admin.invoices.collated', [
                'invoice' => $invoice, 'currency' => Setting::get('currency_symbol', '$'), 'hotel' => $hotel, 'pdf' => true,
            ])->render();
        } elseif ($invoice->booking_id && $invoice->type === 'internal') {
            $invoice->loadMissing(['booking', 'creator']);
            $html = view('admin.bookings.invoice', [
                'booking'  => $invoice->booking,
                'invoice'  => $invoice,
                'currency' => Setting::get('currency_symbol', '$'),
                'hotel'    => $hotel,
                'pdf'      => true,
            ])->render();
        } else {
            $invoice->loadMissing(['lead', 'creator', 'proforma']);
            $html = view('admin.leads.invoice', [
                'invoice'  => $invoice,
                'lead'     => $invoice->lead,
                'currency' => Setting::get('currency_symbol', '$'),
                'hotel'    => $hotel,
                'pdf'      => true,
            ])->render();
        }

        return $this->toPdf($html);
    }

    /** The PDF of a lead's proforma (admin/leads/proforma.blade.php in PDF mode). */
    public function renderProforma(Proforma $proforma): string
    {
        if (!self::available()) {
            throw new \RuntimeException('PDF support is not installed on the server (run: composer require dompdf/dompdf).');
        }
        $proforma->loadMissing(['lead', 'creator']);

        return $this->toPdf(view('admin.leads.proforma', [
            'lead'     => $proforma->lead,
            'proforma' => $proforma,
            'currency' => Setting::get('currency_symbol', '$'),
            'hotel'    => ['logo' => $this->logoDataUri()] + Setting::hotelProfile(),
            'pdf'      => true,
        ])->render());
    }

    private function toPdf(string $html): string
    {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);   // the logo is embedded as a data URI instead
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', public_path());
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * Render and upload; records the result on the invoice and never throws (the invoice stays valid
     * without its PDF copy; "Download PDF" renders it on the fly and tries the upload again).
     */
    public function store(Invoice $invoice): bool
    {
        try {
            $bytes = $this->render($invoice);
            $r = $this->push($bytes, $invoice);
            $invoice->newQuery()->whereKey($invoice->id)->update([
                'pdf_public_id' => $r['public_id'], 'pdf_bytes' => $r['bytes'] ?? strlen($bytes), 'pdf_stored_at' => now(), 'pdf_error' => null,
            ]);
            $invoice->forceFill(['pdf_public_id' => $r['public_id'], 'pdf_stored_at' => now(), 'pdf_error' => null]);

            return true;
        } catch (\Throwable $e) {
            Log::warning("Invoice PDF upload failed for {$invoice->number}: {$e->getMessage()}");
            $invoice->newQuery()->whereKey($invoice->id)->update(['pdf_error' => mb_substr($e->getMessage(), 0, 500)]);
            $invoice->forceFill(['pdf_error' => mb_substr($e->getMessage(), 0, 500)]);

            return false;
        }
    }

    /**
     * The stored PDF's bytes, fetched from Cloudinary through a signed link (the link never reaches the browser,
     * so the download keeps our file name). Null when it can't be fetched.
     */
    public function fetchStored(Invoice $invoice): ?string
    {
        if (!$invoice->pdf_public_id) {
            return null;
        }
        try {
            $res = \Illuminate\Support\Facades\Http::timeout(30)->get($this->signedUrl($invoice));
            $body = $res->body();
            return $res->successful() && str_starts_with($body, '%PDF') ? $body : null;
        } catch (\Throwable $e) {
            Log::warning("Invoice PDF fetch failed for {$invoice->number}: {$e->getMessage()}");
            return null;
        }
    }

    /** Signed, short-lived download link to the private PDF in Cloudinary. */
    public function signedUrl(Invoice $invoice): string
    {
        return $this->client()->uploadApi()->privateDownloadUrl($invoice->pdf_public_id, 'pdf', [
            'type' => self::DELIVERY_TYPE, 'resource_type' => 'image',
            'expires_at' => time() + self::LINK_SECONDS, 'attachment' => true,
        ]);
    }

    /** @return array{public_id: string, bytes: ?int} */
    protected function push(string $bytes, Invoice $invoice): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'inv') . '.pdf';
        file_put_contents($tmp, $bytes);
        try {
            $folder = trim(config('cloudinary.upload_folder', 'bellevie_hotel'), '/') . '/invoices/' . ($invoice->issue_date?->format('Y') ?? now()->format('Y'));
            $r = $this->client()->uploadApi()->upload($tmp, [
                'folder' => $folder, 'public_id' => $invoice->fileStem() . '-' . substr(bin2hex(random_bytes(4)), 0, 8),
                'type' => self::DELIVERY_TYPE, 'resource_type' => 'image', 'format' => 'pdf', 'overwrite' => false,
            ]);
        } finally {
            @unlink($tmp);
        }

        return ['public_id' => $r['public_id'], 'bytes' => $r['bytes'] ?? null];
    }

    /** The hotel logo as a data URI (dompdf runs without remote access), or null for the text wordmark. */
    protected function logoDataUri(): ?string
    {
        $url = Setting::hotelProfile()['logo'] ?? null;
        if (!$url) {
            return null;
        }
        try {
            $res = Http::timeout(5)->get($url);
            $type = strtok((string) $res->header('Content-Type'), ';');
            if ($res->successful() && str_starts_with((string) $type, 'image/') && $type !== 'image/svg+xml') {
                return 'data:' . $type . ';base64,' . base64_encode($res->body());
            }
        } catch (\Throwable $e) {
            // fall back to the wordmark
        }

        return null;
    }

    protected function client(): Cloudinary
    {
        return new Cloudinary(['cloud' => [
            'cloud_name' => config('cloudinary.cloud_name'), 'api_key' => config('cloudinary.api_key'), 'api_secret' => config('cloudinary.api_secret'),
        ]]);
    }
}
