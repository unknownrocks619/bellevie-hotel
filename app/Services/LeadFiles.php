<?php

namespace App\Services;

use App\Models\LeadActivityFile;
use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;

/**
 * Files attached to a lead's activity log (call notes, emails received, photos of letters, scanned PDFs…) kept as
 * **private** Cloudinary assets: no public URL. Opening one goes through a signed link that expires after LINK_SECONDS.
 * Same pattern as PaymentProofs. Tests swap this class for a fake (push / signedUrl / remove).
 */
class LeadFiles
{
    public const DELIVERY_TYPE = 'private';
    public const LINK_SECONDS = 300;
    public const MAX_FILES = 10;
    public const MAX_KB = 10240;
    public const MIMES = 'jpg,jpeg,png,webp,heic,heif,pdf';

    /** Upload and return the columns to store on the activity file. Throws when Cloudinary refuses. */
    public function store(UploadedFile $file, ?string $year = null): array
    {
        $r = $this->push($file, trim(config('cloudinary.upload_folder', 'bellevie_hotel'), '/') . '/lead-files/' . ($year ?: now()->format('Y')));

        return [
            'name'          => mb_substr($file->getClientOriginalName(), 0, 255),
            'public_id'     => $r['public_id'],
            'resource_type' => $r['resource_type'] ?? 'image',
            'format'        => $r['format'] ?? strtolower($file->getClientOriginalExtension()),
            'bytes'         => $r['bytes'] ?? $file->getSize(),
        ];
    }

    /** A signed Cloudinary API link to the private file, valid for LINK_SECONDS. */
    public function signedUrl(LeadActivityFile $f): string
    {
        return $this->client()->uploadApi()->privateDownloadUrl($f->public_id, (string) $f->format, [
            'type' => self::DELIVERY_TYPE, 'resource_type' => $f->resource_type ?: 'image',
            'expires_at' => time() + self::LINK_SECONDS, 'attachment' => false,
        ]);
    }

    /** Remove files whose activity was never saved (the upload worked but saving failed). */
    public function forget(array $stored): void
    {
        foreach ($stored as $s) {
            try {
                $this->remove($s['public_id'], $s['resource_type'] ?? 'image');
            } catch (\Throwable $e) {
                report($e);
            }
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
