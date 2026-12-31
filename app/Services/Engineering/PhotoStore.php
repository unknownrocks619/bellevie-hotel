<?php

namespace App\Services\Engineering;

use App\Models\Eng\Job;
use App\Models\Eng\JobPhoto;
use App\Models\User;
use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * Photos of a job, kept as **private** Cloudinary assets the same way as supplier receipts (App\Services\Inventory\ReceiptStore):
 * no public URL, each view gets a signed link that expires after LINK_SECONDS.
 */
class PhotoStore
{
    public const DELIVERY_TYPE = 'private';
    public const LINK_SECONDS = 300;
    public const MAX_KB = 10240;
    public const MIMES = 'jpg,jpeg,png,webp,heic';
    public const MAX_FILES = 10;

    /** Validation rules for a `photos[]` file input. */
    public static function rules(): array
    {
        return [
            'photos' => 'nullable|array|max:' . self::MAX_FILES,
            'photos.*' => 'file|mimes:' . self::MIMES . '|max:' . self::MAX_KB,
        ];
    }

    public static function messages(): array
    {
        return [
            'photos.max' => 'Attach up to ' . self::MAX_FILES . ' photos at a time.',
            'photos.*.mimes' => 'Photos must be JPG, PNG, WebP or HEIC pictures.',
            'photos.*.max' => 'Each photo can be up to ' . (self::MAX_KB / 1024) . ' MB.',
            'photos.*.uploaded' => 'A photo could not be uploaded. Each photo can be up to ' . (self::MAX_KB / 1024) . ' MB.',
        ];
    }

    /**
     * Upload every file and attach it to $job. Returns [attached count, error message|null]: a failure stops at that file and is
     * reported, but never undoes the job itself.
     *
     * @param UploadedFile[] $files
     */
    public function attach(Job $job, array $files, User $by, string $stage): array
    {
        $done = 0;
        foreach ($files as $file) {
            try {
                $r = $this->push($file, $this->folder());
            } catch (\Throwable $e) {
                Log::warning("Engineering photo upload failed for job {$job->id}: {$e->getMessage()}");

                return [$done, "{$file->getClientOriginalName()} and any photo after it could not be uploaded. Everything else was saved."];
            }
            $job->photos()->create([
                'stage' => $stage, 'public_id' => $r['public_id'], 'resource_type' => $r['resource_type'] ?? 'image', 'format' => $r['format'] ?? null,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'bytes' => $r['bytes'] ?? $file->getSize(),
                'uploaded_by' => $by->id,
            ]);
            $done++;
        }

        return [$done, null];
    }

    /** A signed Cloudinary API link to the private file, valid for LINK_SECONDS. */
    public function signedUrl(JobPhoto $photo): string
    {
        return $this->client()->uploadApi()->privateDownloadUrl($photo->public_id, (string) $photo->format, [
            'type' => self::DELIVERY_TYPE, 'resource_type' => $photo->resource_type,
            'expires_at' => time() + self::LINK_SECONDS, 'attachment' => false,
        ]);
    }

    /** Folder per year: {upload_folder}/engineering-photos/2026. */
    protected function folder(): string
    {
        return trim(config('cloudinary.upload_folder', 'bellevie_hotel'), '/') . '/engineering-photos/' . EngineeringSettings::today()->format('Y');
    }

    /** @return array{public_id: string, resource_type: string, format: ?string, bytes: ?int} */
    protected function push(UploadedFile $file, string $folder): array
    {
        $r = $this->client()->uploadApi()->upload($file->getRealPath(), [
            'folder' => $folder, 'type' => self::DELIVERY_TYPE, 'resource_type' => 'image',
            'use_filename' => false, 'unique_filename' => true,
        ]);

        return ['public_id' => $r['public_id'], 'resource_type' => $r['resource_type'], 'format' => $r['format'] ?? strtolower($file->getClientOriginalExtension()),
            'bytes' => $r['bytes'] ?? null];
    }

    protected function client(): Cloudinary
    {
        return new Cloudinary(['cloud' => [
            'cloud_name' => config('cloudinary.cloud_name'), 'api_key' => config('cloudinary.api_key'), 'api_secret' => config('cloudinary.api_secret'),
        ]]);
    }
}
