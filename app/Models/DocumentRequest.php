<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One send of a document: a signing link (token + 6-digit code) or the PDF as an attachment.
 * Only the token's sha256 is stored; the code is encrypted and only a super admin may read it.
 */
class DocumentRequest extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['code', 'token_hash'];

    public array $historyHidden = ['code', 'token_hash'];

    public const MAX_ATTEMPTS = 5;

    public const STATUSES = [
        'active'    => 'Active',
        'replaced'  => 'Replaced',
        'expired'   => 'Expired',
        'locked'    => 'Locked (too many wrong codes)',
        'signed'    => 'Signed',
        'cancelled' => 'Cancelled',
    ];

    protected function casts(): array
    {
        return [
            'code' => 'encrypted', 'expires_at' => 'datetime', 'viewed_at' => 'datetime', 'verified_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withTrashed();
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'version_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    public static function findByToken(string $token): ?self
    {
        return $token === '' ? null : static::where('token_hash', hash('sha256', $token))->first();
    }

    public function isExpired(): bool
    {
        return $this->method === 'link' && $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->status === 'active' && !$this->isExpired();
    }

    /** The status to show, with "expired" for an active link past its date. */
    public function displayStatus(): string
    {
        return $this->status === 'active' && $this->isExpired() ? 'expired' : $this->status;
    }

    public static function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
