<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Docs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Help & docs. Open to every signed-in person (Permissions::ALWAYS_ALLOWED); what they get is decided per article and per
 * block by App\Support\Docs.
 */
class DocsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);

        return view('admin.docs.home', [
            'q' => $q,
            'results' => $q === '' ? [] : Docs::search($user, $q),
            'groups' => $q === '' ? collect(Docs::forUser($user))->groupBy('group') : collect(),
        ]);
    }

    public function show(Request $request, string $article)
    {
        $user = $request->user();
        $found = Docs::find($article);
        abort_unless($found, 404);
        if (!Docs::visible($user, $found)) {
            return response()->view('admin.errors.permission-denied', ['needed' => Docs::needs($found['access'])], 403);
        }

        // "Open this page": the first screen of the article that needs no record.
        $open = collect($found['pages'])->first(fn ($p) => !str_contains($p, '*') && Route::has($p)
            && !Route::getRoutes()->getByName($p)->parameterNames() && $user->canRoute($p));

        return view('admin.docs.show', [
            'article' => $found,
            'doc' => Docs::render($user, $found),
            'siblings' => collect(Docs::forUser($user))->where('group', $found['group'])->except($found['slug']),
            'open' => $open ? route($open, str_ends_with($open, '.index') ? ['restore' => 1] : []) : null,
        ]);
    }

    /** A screenshot, only for someone whose own version of the article contains it. */
    public function shot(Request $request, string $article, string $shot)
    {
        $user = $request->user();
        $found = Docs::find($article);
        abort_unless($found, 404);
        abort_unless(Docs::visible($user, $found) && in_array($shot, Docs::render($user, $found)['shots'], true), 403);

        $path = Docs::shotPath($shot);
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=3600']);
    }
}
