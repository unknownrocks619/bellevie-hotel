<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A stored copy of an email sent for a document. The signing code is always masked in it. */
class DocumentEmail extends Model
{
    protected $guarded = ['id'];

    public array $historyHidden = ['html'];

    public const KINDS = [
        'sign_link'   => 'Signing link',
        'sign_code'   => 'Signing code',
        'attachment'  => 'PDF attached',
        'signed_copy' => 'Signed copy',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function historyLink(): ?string
    {
        return route('admin.documents.emails.show', [$this->document_id, $this->id]);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function getFromLabelAttribute(): string
    {
        return $this->from_name ? "{$this->from_name} <{$this->from_address}>" : (string) $this->from_address;
    }
}
