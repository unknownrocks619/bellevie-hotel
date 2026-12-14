<?php

namespace App\Services;

use App\Models\BookingPayment;
use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;

/**
 * Proofs of payment (cash voucher, cheque, transfer slip…) kept as **private** Cloudinary assets: no public URL.
 * Opening one goes through a signed download link that expires after LINK_SECONDS, made when someone with
 * "Open payment proofs" clicks it. Same pattern as inventory receipts (Inventory\ReceiptStore).
 * Tests swap this class for a fake (push / signedUrl / remove).
 */
class PaymentProofs
{
    public const DELIVERY_TYPE = 'private';
    public const LINK_SECONDS = 300;

    /** Upload and return the columns to store on the payment. Throws when Cloudinary refuses. */
    public function store(UploadedFile $file, ?string $year = null): array
    {
        $r = $this->push($file, trim(config('cloudinary.upload_folder', 'bellevie_hotel'), '/') . '/payment-proofs/' . ($year ?: now()->format('Y')));

        return [
            'proof_public_id'     => $r['public_id'],
            'proof_resource_type' => $r['resource_type'] ?? 'image',
            'proof_format'        => $r['format'] ?? strtolower($file->getClientOriginalExtension()),
            'proof_name'          => mb_substr($file->getClientOriginalName(), 0, 255),
            'proof_bytes'         => $r['bytes'] ?? $file->getSize(),
        ];
    }

    /** A signed Cloudinary API link to the private file, valid for LINK_SECONDS. */
    public function signedUrl(BookingPayment $p): string
    {
        return $this->signedLink($p->proof_public_id, (string) $p->proof_format, $p->proof_resource_type ?: 'image');
    }

    /** The same for any record that keeps a proof the same way (Client Sheet payments). */
    public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string
    {
        return $this->client()->uploadApi()->privateDownloadUrl($publicId, $format, [
            'type' => self::DELIVERY_TYPE, 'resource_type' => $resourceType,
            'expires_at' => time() + self::LINK_SECONDS, 'attachment' => false,
        ]);
    }

    /** Remove the file of a payment that was never saved (the upload worked but saving the payment failed). */
    public function forget(array $stored): void
    {
        try {
            $this->remove($stored['proof_public_id'], $stored['proof_resource_type'] ?? 'image');
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return array{public_id: string, resource_type: string, format: ?string, bytes: ?int} */
    protected function push(UploadedFile $file, string $folder): array
    {
        $r = $this->client()->uploadApi()->upload($file->getRealPath(), [
            'folder' => $folder, 'type' => self::DELIVERY_TYPE, 'resource_type' => 'auto',
            'use_filename' => false, 'unique_filename' => true,
        ]);

        return ['public_id' => $r['public_id'], 'resource_type' => $r['resource_type'], 'format' => $r['format'] ?? strtolower($file->getClientOriginalExtension()),
            'bytes' => $r['bytes'] ?? null];
    }

    protected function remove(string $publicId, string $resourceType): void
    {
        $this->client()->uploadApi()->destroy($publicId, ['type' => self::DELIVERY_TYPE, 'resource_type' => $resourceType, 'invalidate' => true]);
    }

    protected function client(): Cloudinary
    {
        return new Cloudinary(['cloud' => [
            'cloud_name' => config('cloudinary.cloud_name'), 'api_key' => config('cloudinary.api_key'), 'api_secret' => config('cloudinary.api_secret'),
        ]]);
    }
}
