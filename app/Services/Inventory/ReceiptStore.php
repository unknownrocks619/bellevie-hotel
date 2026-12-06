<?php

namespace App\Services\Inventory;

use App\Models\InvAttachment;
use App\Models\InvDocument;
use App\Models\User;
use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * Supplier bills and receipts on stock entries, kept as **private** Cloudinary assets
 * (delivery type "private"): they have no public URL. Each view gets a signed download link
 * from Cloudinary's API that expires after LINK_SECONDS, made when someone with access clicks it.
 */
class ReceiptStore
{
    public const DELIVERY_TYPE = 'private';
    public const LINK_SECONDS = 300;
    public const MAX_KB = 10240;
    public const MIMES = 'jpg,jpeg,png,webp,heic,pdf';
    public const MAX_FILES = 10;

    /** Validation rules for a `receipts[]` file input. */
    public static function rules(): array
    {
        return [
            'receipts' => 'nullable|array|max:' . self::MAX_FILES,
            'receipts.*' => 'file|mimes:' . self::MIMES . '|max:' . self::MAX_KB,
        ];
    }

    public static function messages(): array
    {
        return [
            'receipts.max' => 'Attach up to ' . self::MAX_FILES . ' files at a time.',
            'receipts.*.mimes' => 'Receipts must be photos (JPG, PNG, WebP, HEIC) or PDF.',
            'receipts.*.max' => 'Each receipt can be up to ' . (self::MAX_KB / 1024) . ' MB.',
        ];
    }

    /**
     * Upload every file and attach it to $doc. Returns [attached count, error message|null]:
     * a failure stops at that file and is reported, but never undoes the entry itself.
     *
     * @param UploadedFile[] $files
     */
    public function attach(InvDocument $doc, array $files, User $by): array
    {
        $done = 0;
        foreach ($files as $file) {
            try {
                $r = $this->push($file, $this->folder($doc));
            } catch (\Throwable $e) {
                Log::warning("Receipt upload failed for {$doc->number}: {$e->getMessage()}");
                return [$done, "{$file->getClientOriginalName()} couldn't be uploaded ({$e->getMessage()}). Add it again from {$doc->number}."];
            }
            $doc->attachments()->create([
                'public_id' => $r['public_id'], 'resource_type' => $r['resource_type'] ?? 'image', 'format' => $r['format'] ?? null,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'bytes' => $r['bytes'] ?? $file->getSize(),
                'uploaded_by' => $by->id,
            ]);
            $done++;
        }
        return [$done, null];
    }

    public function delete(InvAttachment $attachment): void
    {
        $this->remove($attachment);
        $attachment->delete();
    }

    /** A signed Cloudinary API link to the private file, valid for LINK_SECONDS. */
    public function signedUrl(InvAttachment $a, bool $download = false): string
    {
        return $this->client()->uploadApi()->privateDownloadUrl($a->public_id, (string) $a->format, [
            'type' => self::DELIVERY_TYPE, 'resource_type' => $a->resource_type,
            'expires_at' => time() + self::LINK_SECONDS, 'attachment' => $download,
        ]);
    }

    /** Folder per year: {upload_folder}/inventory-receipts/2026. */
    protected function folder(InvDocument $doc): string
    {
        return trim(config('cloudinary.upload_folder', 'bellevie_hotel'), '/') . '/inventory-receipts/' . ($doc->doc_date?->format('Y') ?? now()->format('Y'));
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

    protected function remove(InvAttachment $a): void
    {
        $this->client()->uploadApi()->destroy($a->public_id, ['type' => self::DELIVERY_TYPE, 'resource_type' => $a->resource_type, 'invalidate' => true]);
    }

    protected function client(): Cloudinary
    {
        return new Cloudinary(['cloud' => [
            'cloud_name' => config('cloudinary.cloud_name'), 'api_key' => config('cloudinary.api_key'), 'api_secret' => config('cloudinary.api_secret'),
        ]]);
    }
}
