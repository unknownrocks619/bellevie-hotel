<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One uploaded PDF of a document (normalised in the browser, checked by PdfInspector).
 * fields: signature boxes [{id, page (1-based), x, y, w, h}] as fractions of the page, from its top-left.
 */
class DocumentVersion extends Model
{
    protected $guarded = ['id'];

    public array $historyHidden = ['public_id', 'sha256', 'page_sizes'];

    protected function casts(): array
    {
        return ['page_sizes' => 'array', 'fields' => 'array'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isCurrent(): bool
    {
        return (int) $this->document?->current_version_id === (int) $this->id;
    }

    public function pageCount(): int
    {
        return count($this->page_sizes ?? []);
    }

    public function boxes(): array
    {
        return array_values($this->fields ?? []);
    }

    public function filename(): string
    {
        $base = \Illuminate\Support\Str::slug($this->document?->title ?: 'document') ?: 'document';
        return "{$base}-v{$this->version}.pdf";
    }
}
