<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A PDF that one outside person signs (CRM → Documents). Uploads are versions (only the current one is in use);
 * each send is a DocumentRequest; the result is one DocumentSignature. Signed = locked.
 */
class Document extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    public const STATUSES = ['draft', 'sent', 'signed', 'cancelled'];

    /** label, text colour, background — plus the derived "expired". */
    public const STATUS_STYLES = [
        'draft'     => ['Draft', '#475569', '#f1f5f9'],
        'sent'      => ['Awaiting signature', '#1d4ed8', '#dbeafe'],
        'expired'   => ['Link expired', '#b45309', '#fef3c7'],
        'signed'    => ['Signed', '#15803d', '#dcfce7'],
        'cancelled' => ['Cancelled', '#b91c1c', '#fee2e2'],
    ];

    public const DEFAULT_CATEGORIES = ['Conference contract', 'Event agreement', 'Supplier agreement', 'Other'];

    public const DEFAULT_LINK_DAYS = 14;

    public array $historyHidden = [];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class)->orderByDesc('id');
    }

    public function signature(): HasOne
    {
        return $this->hasOne(DocumentSignature::class)->latestOfMany();
    }

    public function emails(): HasMany
    {
        return $this->hasMany(DocumentEmail::class)->orderByDesc('id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Route binding: a super admin may open a deleted document (GET only: the page, its PDFs, emails), read-only.
     * Every other request, and everyone else, gets 404 for a deleted document. Restore uses ->withTrashed() on its route.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        $q = static::query();
        if (request()->isMethod('GET') && auth()->user()?->isSuperAdmin()) {
            $q->withTrashed();
        }
        return $q->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    /** Nothing can change: signed, or deleted (a super admin viewing it on the Deleted tab). */
    public function isLocked(): bool
    {
        return $this->status === 'signed' || $this->trashed();
    }

    /** The status to show: "expired" when the latest send was a link that has run out. */
    public function displayStatus(): string
    {
        if ($this->status === 'sent') {
            $latest = $this->requests()->first();
            if ($latest && $latest->method === 'link' && $latest->status === 'active' && $latest->expires_at?->isPast()) {
                return 'expired';
            }
        }
        return $this->status;
    }

    public function statusStyle(): array
    {
        return self::STATUS_STYLES[$this->displayStatus()] ?? self::STATUS_STYLES['draft'];
    }

    /** Mark every active request of this document (except $keep) as $status. */
    public function closeActiveRequests(string $status = 'replaced', ?int $keepId = null): int
    {
        return $this->requests()->getQuery()->where('status', 'active')
            ->when($keepId, fn ($q) => $q->where('id', '!=', $keepId))
            ->update(['status' => $status, 'updated_at' => now()]);
    }

    public static function categories(): array
    {
        $list = json_decode((string) Setting::get('document_categories', ''), true);
        $list = is_array($list) ? array_values(array_filter(array_map(fn ($c) => trim((string) $c), $list))) : [];
        return $list ?: self::DEFAULT_CATEGORIES;
    }

    public static function linkDays(): int
    {
        $v = Setting::get('document_link_days', (string) self::DEFAULT_LINK_DAYS);
        if (!is_numeric($v)) {
            return self::DEFAULT_LINK_DAYS;
        }
        return max(1, min(90, (int) $v));
    }

    /** History page "View" link. */
    public function historyLink(): ?string
    {
        return route('admin.documents.show', $this->id);
    }
}
