<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A supplier bill / receipt on a stock entry: a private Cloudinary asset (see ReceiptStore). */
class InvAttachment extends Model
{
    protected $fillable = ['document_id', 'public_id', 'resource_type', 'format', 'original_name', 'bytes', 'uploaded_by'];

    /** The Cloudinary id is not a link, but there's no reason to show it in History. */
    public array $historyHidden = ['public_id'];

    protected function casts(): array
    {
        return ['bytes' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(InvDocument::class, 'document_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isPdf(): bool
    {
        return strtolower((string) $this->format) === 'pdf';
    }

    public function sizeText(): string
    {
        $b = (int) $this->bytes;
        return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB';
    }
}
