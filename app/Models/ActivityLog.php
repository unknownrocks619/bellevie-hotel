<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A read-only history entry. Written by App\Services\HistoryRecorder only. */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** History-only "modules" that are not in the permission matrix (super admin sees them). */
    public const EXTRA_MODULES = [
        'staff'   => 'Staffs',
        'profile' => 'My Account',
        'auth'    => 'Login / Logout / Two-factor',
        'media'   => 'Image Library',
        'other'   => 'Other',
    ];

    public const ACTIONS = [
        'create' => ['label' => 'Created',  'color' => '#16a34a', 'icon' => 'bi-plus-circle'],
        'edit'   => ['label' => 'Changed',  'color' => '#2563eb', 'icon' => 'bi-pencil'],
        'delete' => ['label' => 'Deleted',  'color' => '#dc2626', 'icon' => 'bi-trash'],
        'view'   => ['label' => 'Exported', 'color' => '#6b7280', 'icon' => 'bi-download'],
        'login'  => ['label' => 'Login',    'color' => '#C9A227', 'icon' => 'bi-box-arrow-in-right'],
        'logout' => ['label' => 'Logout',   'color' => '#6b7280', 'icon' => 'bi-box-arrow-right'],
        'two_factor' => ['label' => 'Two-factor', 'color' => '#0D1B2A', 'icon' => 'bi-shield-lock'],
        'device_access' => ['label' => 'Device access', 'color' => '#7c3aed', 'icon' => 'bi-pc-display'],
    ];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function moduleLabel(?string $key): string
    {
        return Permissions::modules()[$key]['label'] ?? self::EXTRA_MODULES[$key] ?? ucfirst(str_replace('_', ' ', (string) $key));
    }

    public function getModuleLabelAttribute(): string
    {
        return self::moduleLabel($this->module);
    }
}
