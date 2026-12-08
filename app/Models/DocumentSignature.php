<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The signed record of a document: online (stamped PDF) or a paper copy uploaded by the office. */
class DocumentSignature extends Model
{
    protected $guarded = ['id'];

    public array $historyHidden = ['signature_png', 'signed_public_id', 'signed_sha256', 'source_sha256', 'record_public_id', 'record_sha256'];

    public const METHODS = [
        'online'    => 'Signed online',
        'returned'  => 'Returned by email',
        'in_person' => 'Signed at the office',
    ];

    protected function casts(): array
    {
        return ['signed_date' => 'date', 'signed_at' => 'datetime', 'code_verified_at' => 'datetime'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'version_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(DocumentRequest::class, 'request_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? ucfirst((string) $this->method);
    }
}
