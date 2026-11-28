<?php
namespace App\Models;

use App\Support\Permissions;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'name', 'email', 'phone', 'job_title', 'password', 'role', 'permissions', 'avatar', 'is_active', 'last_login_at',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'permissions'       => 'array',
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

    /** Can this user open the given admin route? Mirrors the CheckPermission middleware. */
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
}
