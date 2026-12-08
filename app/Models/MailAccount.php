<?php

namespace App\Models;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Mail;

/**
 * An SMTP account emails can be sent from (Settings → Email / SMTP).
 * One account is the default; each staff member may be given their own (users.mail_account_id).
 */
class MailAccount extends Model
{
    protected $fillable = ['name', 'host', 'port', 'encryption', 'username', 'password', 'from_address', 'from_name', 'reply_to', 'is_default', 'is_active',
        'save_to_sent', 'imap_host', 'imap_port', 'imap_encryption', 'sent_folder'];

    protected $hidden = ['password'];

    public const ENCRYPTIONS = ['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', '' => 'None'];

    public const IMAP_ENCRYPTIONS = ['ssl' => 'SSL (port 993)', 'tls' => 'STARTTLS (port 143)', '' => 'None (port 143)'];

    /** Status of the Sent-folder copy: changes are bookkeeping, not edits. */
    public array $historyHidden = ['sent_copy_at', 'sent_copy_error'];

    protected function casts(): array
    {
        return [
            'password'   => 'encrypted',
            'is_default' => 'boolean',
            'is_active'  => 'boolean',
            'port'       => 'integer',
            'save_to_sent' => 'boolean',
            'imap_port'    => 'integer',
            'sent_copy_at' => 'datetime',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public static function default(): ?self
    {
        return static::active()->orderByDesc('is_default')->orderBy('id')->first();
    }

    /** The account a user sends from: their own (if active), else the default account. */
    public static function forUser(?User $user): ?self
    {
        $own = $user?->mailAccount;
        return $own && $own->is_active ? $own : static::default();
    }

    /** Accounts a user may send from: any active account for a super admin, otherwise only their own (or the default). */
    public static function choicesFor(User $user): \Illuminate\Support\Collection
    {
        if ($user->isSuperAdmin()) {
            return static::active()->orderByDesc('is_default')->orderBy('name')->get();
        }
        return collect([static::forUser($user)])->filter()->values();
    }

    /**
     * The account an email from $user goes out through. Staff always send from their own account
     * (else the default); a super admin may pick any active account ($requestedId).
     */
    public static function resolveFor(User $user, ?int $requestedId = null): ?self
    {
        if ($requestedId && ($picked = static::choicesFor($user)->firstWhere('id', $requestedId))) {
            return $picked;
        }
        return static::forUser($user);
    }

    /** "Name <address>" for From fields. */
    public function fromLabel(): string
    {
        return $this->from_name ? $this->from_name . ' <' . $this->from_address . '>' : $this->from_address;
    }

    /** "Bellevie Reservations <reservations@…>" */
    public function getLabelAttribute(): string
    {
        return $this->name . ' — ' . ($this->from_name ? $this->from_name . ' <' . $this->from_address . '>' : $this->from_address);
    }

    /** A Laravel mailer that sends through this account. */
    /**
     * The mailer that sends as this account. In local development (config mail.catch_all) it is the
     * "catch" mailer (MailHog) unless $real is set, which only the Test button does.
     */
    public function mailer(bool $real = false): Mailer
    {
        if (!$real && config('mail.catch_all')) {
            return Mail::mailer('catch');
        }
        $name = 'account_' . $this->id;
        config(["mail.mailers.$name" => [
            'transport'  => 'smtp',
            'host'       => $this->host,
            'port'       => $this->port ?: 587,
            'encryption' => $this->encryption ?: null,
            'username'   => $this->username ?: null,
            'password'   => $this->password ?: null,
            'timeout'    => 20,
        ]]);
        Mail::purge($name); // pick up edits made earlier in the same request

        return Mail::mailer($name);
    }

    /** Fields for the edit dialog (never the password itself). */
    public function formData(): array
    {
        return $this->only(['id', 'name', 'host', 'port', 'encryption', 'username', 'from_address', 'from_name', 'reply_to', 'is_default', 'is_active',
                'save_to_sent', 'imap_host', 'imap_port', 'imap_encryption', 'sent_folder'])
            + ['has_password' => (bool) $this->getRawOriginal('password')];
    }

    /** IMAP server for the Sent copy: its own host, else the SMTP host (cPanel uses the same one). */
    public function imapHost(): string
    {
        return $this->imap_host ?: $this->host;
    }

    /** Record the outcome of a Sent-folder copy without touching updated_at or History. */
    public function recordSentCopy(?string $error, ?string $folder = null): void
    {
        $data = $error === null
            ? ['sent_copy_at' => now(), 'sent_copy_error' => null] + ($folder && !$this->sent_folder ? ['sent_folder' => $folder] : [])
            : ['sent_copy_error' => mb_substr(now()->format('d M H:i') . ' — ' . $error, 0, 500)];
        static::whereKey($this->id)->update($data); // query update: no model events
        $this->forceFill($data);
    }

    /** Make this the only default account. */
    public function makeDefault(): void
    {
        static::where('id', '!=', $this->id)->where('is_default', true)->update(['is_default' => false]);
        if (!$this->is_default) {
            $this->update(['is_default' => true]);
        }
    }
}
