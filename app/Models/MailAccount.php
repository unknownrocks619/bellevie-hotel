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
    protected $fillable = ['name', 'host', 'port', 'encryption', 'username', 'password', 'from_address', 'from_name', 'reply_to', 'is_default', 'is_active'];

    protected $hidden = ['password'];

    public const ENCRYPTIONS = ['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', '' => 'None'];

    protected function casts(): array
    {
        return [
            'password'   => 'encrypted',
            'is_default' => 'boolean',
            'is_active'  => 'boolean',
            'port'       => 'integer',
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

    /** "Bellevie Reservations <reservations@…>" */
    public function getLabelAttribute(): string
    {
        return $this->name . ' — ' . ($this->from_name ? $this->from_name . ' <' . $this->from_address . '>' : $this->from_address);
    }

    /** A Laravel mailer that sends through this account. */
    public function mailer(): Mailer
    {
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
        return $this->only(['id', 'name', 'host', 'port', 'encryption', 'username', 'from_address', 'from_name', 'reply_to', 'is_default', 'is_active'])
            + ['has_password' => (bool) $this->getRawOriginal('password')];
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
