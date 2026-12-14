<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\UserPreference;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The Daily Sheet's per-user extras: saved views (a name + the filters of that moment) and screen preferences
 * (floor map shown, row density, extras column). Stored in UserPreference (keys "views" and "ui"). Private to each user,
 * never recorded in History.
 */
class SheetViewController extends Controller
{
    public const MAX_VIEWS = 20;

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);
        $query = SheetController::normalise($request->input('query', []) ?: []);
        $name = trim($data['name']);

        $views = collect(UserPreference::read($request->user(), SheetController::AREA, 'views', []) ?: [])
            ->reject(fn ($v) => mb_strtolower($v['name']) === mb_strtolower($name))->values(); // the same name replaces the old view
        if ($views->count() >= self::MAX_VIEWS) {
            return back()->with('error', 'You can keep up to ' . self::MAX_VIEWS . ' views. Delete one first.');
        }
        $id = Str::random(8);
        $views->push(['id' => $id, 'name' => $name, 'query' => $query]);
        UserPreference::write($request->user(), SheetController::AREA, $views->all(), 'views');

        // the new view opens with the filters and sorting it was saved with, and keeps them from now on
        return redirect()->route('admin.sheet.index', ['view' => $id, 'sync' => 1] + $query + array_filter(['date' => $request->input('date')]))->with('success', "View “{$name}” saved.");
    }

    public function destroy(Request $request, string $view)
    {
        $views = collect(UserPreference::read($request->user(), SheetController::AREA, 'views', []) ?: []);
        $gone = $views->firstWhere('id', $view);
        UserPreference::write($request->user(), SheetController::AREA, $views->reject(fn ($v) => $v['id'] === $view)->values()->all(), 'views');

        return back()->with('success', $gone ? "View “{$gone['name']}” deleted." : 'View deleted.');
    }

    /** Screen preferences, saved as they are changed (fetch). */
    public function preferences(Request $request)
    {
        $data = $request->validate([
            'map'     => ['sometimes', 'boolean'],
            'density' => ['sometimes', 'in:comfortable,compact'],
            'extras'  => ['sometimes', 'in:sum,split'],
            'merge'   => ['sometimes', 'boolean'],
            'empty'   => ['sometimes', 'boolean'],
        ]);
        $ui = array_merge(SheetController::UI_DEFAULTS, UserPreference::read($request->user(), SheetController::AREA, 'ui', []) ?: [], $data);
        UserPreference::write($request->user(), SheetController::AREA, $ui, 'ui');

        return response()->json($ui);
    }
}
