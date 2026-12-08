<?php
namespace App\Models;

use App\Support\Permissions;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'name', 'email', 'phone', 'job_title', 'password', 'role', 'permissions', 'avatar', 'is_active', 'last_login_at', 'mail_account_id', 'home_route',
    ];

    protected $hidden = [
        'password', 'remember_token',
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step', 'two_factor_device_key',
    ];

    /** Two-factor fields never appear in History (App\Services\HistoryRecorder). */
    public array $historyHidden = ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step', 'two_factor_device_key'];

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
        ];
    }

    public const ROLES = [
        'super_admin' => 'Super Admin',
        'staff'       => 'Staff',
    ];

    /** May this user enter the admin panel at all? */
    public function isAdmin(): bool
    {
        return $this->is_active && in_array($this->role, ['super_admin', 'manager', 'staff'], true);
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

    /** e.g. hasPermission('rooms', 'edit') or hasPermission('rooms.edit') */
    public function hasPermission(string $module, ?string $action = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        $key = $action ? "$module.$action" : $module;
        return in_array($key, $this->permissions ?? [], true);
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
        return $resolved ? $this->hasPermission(...$resolved) : false;
    }

    public function getRoleLabelAttribute(): string
    {
        return self::ROLES[$this->role] ?? ucfirst(str_replace('_', ' ', $this->role));
    }

    public function getInitialsAttribute(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('');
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
