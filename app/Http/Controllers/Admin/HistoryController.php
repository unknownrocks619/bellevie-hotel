<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\DepartmentLimit;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** Read-only History of everything users did in the admin panel. */
class HistoryController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $allowed = $user->historyModules(); // null = every module (super admin)

        if ($allowed === []) {
            return response()->view('admin.errors.permission-denied', ['needed' => 'History permission on at least one section'], 403);
        }

        $module = $request->query('module');
        if ($module && $allowed !== null && !in_array($module, $allowed, true)) {
            $label = ActivityLog::moduleLabel($module);
            return response()->view('admin.errors.permission-denied', ['needed' => "History — {$label}"], 403);
        }

        $limit = DepartmentLimit::for($user);
        $logs = $limit->history(ActivityLog::query())
            ->when($allowed !== null, fn ($q) => $q->whereIn('module', $allowed))
            ->when($module, fn ($q, $v) => $q->where('module', $v))
            ->when($request->query('user'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->query('action'), fn ($q, $v) => $q->where('action', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($request->query('subject_type') && $request->query('subject_id'), fn ($q) => $q
                ->where('subject_type', $request->query('subject_type'))
                ->where('subject_id', $request->query('subject_id')))
            ->when($request->query('search'), function ($q, $v) {
                $q->where(fn ($q) => $q->where('description', 'like', "%{$v}%")
                    ->orWhere('subject_label', 'like', "%{$v}%")
                    ->orWhere('user_name', 'like', "%{$v}%"));
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString();
        $logs->getCollection()->each(fn (ActivityLog $log) => $log->changes = $limit->historyChanges($log->changes)); // shown only, never saved

        // Module filter options: the matrix modules (in sidebar order) plus history-only ones for super admins.
        $modules = collect(Permissions::modules())->map(fn ($d) => $d['label']);
        if ($allowed === null) {
            $modules = $modules->merge(ActivityLog::EXTRA_MODULES);
        } else {
            $modules = $modules->only($allowed);
        }

        return view('admin.history.index', [
            'logs'        => $logs,
            'modules'     => $modules,
            'users'       => User::orderBy('name')->get(['id', 'name']),
            'module'      => $module,
            'sectionLink' => $module ? self::sectionRoute($module) : null,
        ]);
    }

    /** The page a module's "back to section" tab points at. */
    public static function sectionRoute(string $module): ?string
    {
        foreach (Permissions::modules()[$module]['routes'] ?? [] as $pattern) {
            $candidates = str_ends_with($pattern, '.') ? [$pattern . 'index', $pattern . 'edit'] : [$pattern];
            foreach ($candidates as $name) {
                if (Route::has($name) && !Route::getRoutes()->getByName($name)->parameterNames()) {
                    return $name;
                }
            }
        }
        return null;
    }
}
