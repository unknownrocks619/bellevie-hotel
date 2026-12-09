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

    public const STATUSES = ['draft', 'sent', 'signed', 'completed', 'cancelled'];

    /** label, text colour, background — plus the derived "expired". */
    public const STATUS_STYLES = [
        'draft'     => ['Draft', '#475569', '#f1f5f9'],
        'sent'      => ['Awaiting signature', '#1d4ed8', '#dbeafe'],
        'expired'   => ['Link expired', '#b45309', '#fef3c7'],
        'signed'    => ['Signed', '#15803d', '#dcfce7'],
        'completed' => ['Completed', '#0f766e', '#ccfbf1'], // filed without a signature (e.g. a tax exemption certificate)
        'cancelled' => ['Cancelled', '#b91c1c', '#fee2e2'],
    ];

    public const DEFAULT_CATEGORIES = ['Conference contract', 'Event agreement', 'Supplier agreement', 'Other'];

    /** The category a tax-exempt lead must have a document in before it can be quoted, won, invoiced or paid. */
    public const TAX_CATEGORY = 'Tax exemption';

    public const DEFAULT_LINK_DAYS = 14;

    public array $historyHidden = [];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'completed_at' => 'datetime', 'follows_master' => 'boolean'];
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

    /** The company this document is filed against (e.g. its tax exemption certificate). */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /** The original this document is a copy of (a deleted original still shows its title). */
    public function master(): BelongsTo
    {
        return $this->belongsTo(self::class, 'master_id')->withTrashed();
    }

    /** Copies of this original, one per lead it was added to. */
    public function copies(): HasMany
    {
        return $this->hasMany(self::class, 'master_id');
    }

    public function isCopy(): bool
    {
        return $this->master_id !== null;
    }

    /**
     * Add this original to a lead: a separate document with the same title, category and file (and signature boxes),
     * a fresh draft, the signer taken from the lead. Sending, signing and completing it never touch the original or other copies.
     */
    public function copyForLead(Lead $lead, ?int $userId): self
    {
        $copy = self::create([
            'title' => $this->title, 'description' => $this->description, 'category' => $this->category,
            'status' => 'draft', 'lead_id' => $lead->id, 'master_id' => $this->id, 'follows_master' => true,
            'signer_name' => $lead->contact_name, 'signer_email' => $lead->email, 'signer_company' => $lead->organization,
            'created_by' => $userId,
        ]);
        $copy->setRelation('master', $this);
        $copy->adoptMasterVersion();

        return $copy;
    }

    /**
     * Use the original's current file and boxes. A new version is added to this copy only when the file differs (an
     * active signing link is replaced, like any new version); if it is the same file, only the boxes are brought up to date.
     */
    public function adoptMasterVersion(): bool
    {
        $mv = $this->master?->currentVersion;
        if (!$mv) {
            return false;
        }
        $cv = $this->currentVersion;
        if ($cv && $cv->public_id === $mv->public_id) {
            if (($cv->fields ?? []) !== ($mv->fields ?? [])) {
                $cv->update(['fields' => $mv->fields]);
            }
            return true;
        }
        $v = $this->versions()->create([
            'version' => ((int) $this->versions()->max('version')) + 1,
            'original_filename' => $mv->original_filename, 'public_id' => $mv->public_id, 'bytes' => $mv->bytes,
            'sha256' => $mv->sha256, 'page_sizes' => $mv->page_sizes, 'fields' => $mv->fields, 'uploaded_by' => $mv->uploaded_by,
        ]);
        $this->closeActiveRequests('replaced');
        $this->update(['current_version_id' => $v->id] + ($this->status === 'sent' ? ['status' => 'draft'] : []));
        $this->unsetRelation('currentVersion');

        return true;
    }

    /**
     * After the original's file or boxes changed: copies that still follow it and have not been sent yet take the change.
     * Sent, signed, completed and cancelled copies are left alone (they show "the original has a newer version").
     */
    public function syncFollowingCopies(): int
    {
        $this->unsetRelation('currentVersion');
        $n = 0;
        foreach ($this->copies()->where('follows_master', true)->where('status', 'draft')->get() as $copy) {
            $copy->setRelation('master', $this);
            $n += $copy->adoptMasterVersion() ? 1 : 0;
        }

        return $n;
    }

    /** A copy that follows its original but has an older file than the original's current one. */
    public function masterHasNewerVersion(): bool
    {
        if (!$this->isCopy() || !$this->follows_master) {
            return false;
        }
        $mv = $this->master?->currentVersion;

        return $mv && $this->currentVersion?->public_id !== $mv->public_id;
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

    /** Filed as done without a signature. */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /** Can be marked Completed: has its PDF, and is a draft or waiting for a signature (not signed, cancelled or deleted). */
    public function canBeCompleted(): bool
    {
        return !$this->trashed() && $this->current_version_id && in_array($this->status, ['draft', 'sent'], true);
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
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

    /** The categories a document can be given: the ones from Settings, plus the Tax exemption one that leads need. */
    public static function categoriesForUse(): array
    {
        $list = self::categories();
        if (!collect($list)->contains(fn ($c) => mb_strtolower($c) === mb_strtolower(self::TAX_CATEGORY))) {
            array_unshift($list, self::TAX_CATEGORY);
        }

        return $list;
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
