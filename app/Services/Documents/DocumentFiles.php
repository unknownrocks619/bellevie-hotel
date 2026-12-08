<?php

namespace App\Services\Documents;

use Cloudinary\Cloudinary;
use Illuminate\Support\Facades\Http;

/**
 * Document PDFs (versions, signed copies) and paper scans as **private** Cloudinary assets: no public URL,
 * downloads get a signed link valid for LINK_SECONDS. PDFs are stored like the lead invoice PDFs
 * (resource type "image", format "pdf"). Folder: {upload_folder}/documents/{year}/{kind}.
 * Tests swap this class for a fake (push / fetch / signedUrl / remove).
 */
class DocumentFiles
{
    public const DELIVERY_TYPE = 'private';
    public const LINK_SECONDS = 300;

    /**
     * @param string $kind versions | signed | paper
     * @return array{public_id: string, bytes: int, resource_type: string, format: string}
     */
    public function push(string $bytes, string $filename, string $kind): array
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION)) ?: 'pdf';
        $tmp = tempnam(sys_get_temp_dir(), 'doc') . '.' . $ext;
        file_put_contents($tmp, $bytes);
        try {
            $folder = trim(config('cloudinary.upload_folder', 'bellevie_hotel'), '/') . '/documents/' . now()->format('Y') . '/' . $kind;
            $r = $this->client()->uploadApi()->upload($tmp, [
                'folder' => $folder, 'type' => self::DELIVERY_TYPE, 'resource_type' => 'image', 'format' => $ext,
                'use_filename' => false, 'unique_filename' => true, 'overwrite' => false,
            ]);
        } finally {
            @unlink($tmp);
        }
        return ['public_id' => $r['public_id'], 'bytes' => (int) ($r['bytes'] ?? strlen($bytes)), 'resource_type' => $r['resource_type'] ?? 'image', 'format' => $ext];
    }

    /** The file's bytes, fetched through a signed link that never reaches the browser. */
    public function fetch(string $publicId, string $resourceType = 'image', string $format = 'pdf'): string
    {
        $res = Http::timeout(30)->get($this->signedUrl($publicId, $resourceType, $format));
        if (!$res->successful()) {
            throw new \RuntimeException("The file couldn't be fetched from storage (HTTP {$res->status()}).");
        }
        return $res->body();
    }

    public function signedUrl(string $publicId, string $resourceType = 'image', string $format = 'pdf', bool $download = false): string
    {
        return $this->client()->uploadApi()->privateDownloadUrl($publicId, $format, [
            'type' => self::DELIVERY_TYPE, 'resource_type' => $resourceType,
            'expires_at' => time() + self::LINK_SECONDS, 'attachment' => $download,
        ]);
    }

    public function remove(string $publicId, string $resourceType = 'image'): void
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
