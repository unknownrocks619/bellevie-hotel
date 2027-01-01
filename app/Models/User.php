<?php
namespace App\Models;

use App\Support\Permissions;
use App\Support\SettingsSections;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'name', 'email', 'phone', 'job_title', 'password', 'role', 'permissions', 'avatar', 'is_active', 'last_login_at', 'mail_account_id', 'home_route',
        'username', 'login_type', 'login_code', 'login_code_set_at', 'blocked_at', 'blocked_reason', 'blocked_by',
    ];

    protected $hidden = [
        'password', 'remember_token',
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step', 'two_factor_device_key',
        'login_code',
    ];

    /** Two-factor fields and the username sign-in code never appear in History (App\Services\HistoryRecorder). */
    public array $historyHidden = ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step', 'two_factor_device_key', 'login_code', 'login_code_set_at'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'permissions'       => 'array',
            'two_factor_secret'         => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at'   => 'datetime',
            'login_code'                => 'encrypted',
            'login_code_set_at'         => 'datetime',
            'blocked_at'                => 'datetime',
        ];
    }

    public const ROLES = [
        'super_admin' => 'Super Admin',
        'staff'       => 'Staff',
    ];

    public const LOGIN_TYPES = ['email' => 'Email', 'username' => 'Username'];

    /** May this user enter the admin panel at all? (deactivated and blocked accounts may not) */
    public function isAdmin(): bool
    {
        return $this->is_active && $this->blocked_at === null && in_array($this->role, ['super_admin', 'manager', 'staff'], true);
    }

    /** A staff account that signs in with a username, a 6-digit code and an approved device (App\Services\UsernameLogin). */
    public function isUsernameAccount(): bool
    {
        return $this->login_type === 'username';
    }

    /** Blocked after a device request was rejected; a super admin unblocks on the Staffs page. */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * After a password change: end this account's sign-ins elsewhere. Stored sessions are deleted (database
     * session driver; other drivers expire on their own) and the "Remember me" token is replaced.
     * $keepSession = the session id to leave signed in.
     */
    public function endSignIns(?string $keepSession = null): void
    {
        $this->forceFill(['remember_token' => \Illuminate\Support\Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $this->getKey())
                ->when($keepSession, fn ($q) => $q->where('id', '!=', $keepSession))->delete();
        }
    }

    /** What the person types to sign in: the username, else the email. */
    public function signInName(): string
    {
        return $this->isUsernameAccount() ? (string) $this->username : (string) $this->email;
    }

    public function devices(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    /** Has set up an authenticator app (App\Services\TwoFactor). */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && !empty($this->two_factor_secret);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    /**
     * e.g. hasPermission('rooms', 'edit') or hasPermission('rooms.edit').
     * For the rows of the Settings tree it also needs the rows above (see Permissions::requirements): Lead status → Edit counts only
     * with Statuses → Edit, its own View and Settings → View.
     */
    public function hasPermission(string $module, ?string $action = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        if ($action === null && str_contains($module, '.')) {
            [$module, $action] = explode('.', $module, 2);
        }
        $perms = $this->permissions ?? [];
        if (!in_array($action ? "$module.$action" : $module, $perms, true)) {
            return false;
        }
        if ($action) {
            foreach (Permissions::requirements($module, $action) as [$m, $a]) {
                if (!in_array("$m.$a", $perms, true)) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Must this person attach the proof of payment (receipt, cheque or transfer slip) to every payment they record in the module
     * ('bookings', 'leads' or 'sheet')? Only when the "Require proof of payment" extra is ticked for them, for any method; without it
     * the proof is optional. A super admin is never forced, so this does not follow the rule that a super admin has every permission.
     */
    public function mustAttachProof(string $module): bool
    {
        return !$this->isSuperAdmin() && in_array("$module.payment_proof_required", $this->permissions ?? [], true);
    }

    /** Has at least one permission on the module (used to show/hide menus). */
    public function canAccessModule(string $module): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        foreach ($this->permissions ?? [] as $p) {
            if (str_starts_with($p, $module . '.')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Module keys whose History this user may read; null means all (super admin).
     *
     * @return string[]|null
     */
    public function historyModules(): ?array
    {
        if ($this->isSuperAdmin()) {
            return null;
        }
        return collect($this->permissions ?? [])
            ->filter(fn ($p) => str_ends_with($p, '.' . Permissions::HISTORY))
            ->map(fn ($p) => substr($p, 0, -strlen('.' . Permissions::HISTORY)))
            ->values()->all();
    }

    public function canViewHistory(?string $module = null): bool
    {
        $modules = $this->historyModules();
        if ($modules === null) {
            return true;
        }
        return $module ? in_array($module, $modules, true) : $modules !== [];
    }

    /** Can this user open the given admin route? Mirrors the CheckPermission middleware. */
    /**
     * Where this user lands after signing in: their chosen start page, else the dashboard,
     * else the first section they can open, else their own profile. Never a page they can't open.
     */
    public function homeUrl(): string
    {
        $candidates = array_merge([$this->home_route, 'admin.dashboard'], array_keys(Permissions::landingPages()));
        foreach (array_filter($candidates) as $name) {
            if (\Illuminate\Support\Facades\Route::has($name) && $this->canRoute($name)) {
                return route($name, str_ends_with($name, '.index') ? ['restore' => 1] : []);
            }
        }
        return route('admin.profile.edit');
    }

    public function canRoute(string $routeName): bool
    {
        if ($this->isSuperAdmin() || Permissions::isAlwaysAllowed($routeName)) {
            return true;
        }
        if (Permissions::isSuperAdminOnly($routeName)) {
            return false;
        }
        $resolved = Permissions::forRoute($routeName);
        if (!$resolved || !$this->hasPermission(...$resolved)) {
            return false;
        }
        // Starting a stock entry also needs its "New: …" tick (Stock entries).
        $ticks = Permissions::entryTicksFor($routeName);
        if ($ticks && !collect($ticks)->contains(fn ($t) => $this->hasPermission('inventory_entries', $t))) {
            return false;
        }
        // The reorder list is about what the Main Store holds: not for someone limited to their departments.
        if (str_starts_with($routeName, 'admin.inventory.reorder.') && \App\Support\DepartmentLimit::for($this)->active()) {
            return false;
        }
        // Saving Settings, mail accounts and rate types also need the section they belong to (a View tick of Settings sections).
        $section = Permissions::settingsSectionFor($routeName);

        return $section === null || ($section === '*' ? SettingsSections::forms($this) !== [] : SettingsSections::can($this, $section));
    }

    public function getRoleLabelAttribute(): string
    {
        return self::ROLES[$this->role] ?? ucfirst(str_replace('_', ' ', $this->role));
    }

    public function getInitialsAttribute(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('');
    }

    /** The inventory locations this person works in (see App\Support\DepartmentLimit). */
    public function departments(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(InvLocation::class, 'inv_location_user', 'user_id', 'location_id');
    }

    public function blogPosts()
    {
        return $this->hasMany(BlogPost::class);
    }

    /** SMTP account this user sends emails from (null = default account). */
    public function mailAccount(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MailAccount::class);
    }
}
