<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminNav;
use Illuminate\Http\Request;

/** A sidebar section as a grid of its pages: where Back leads from those pages. */
class SectionController extends Controller
{
    public function __invoke(Request $request, string $section)
    {
        $group = AdminNav::groupFromSlug($section);
        abort_unless($group, 404);
        $links = AdminNav::menu($request->user())[$group] ?? [];
        if (!$links) {
            return redirect($request->user()->homeUrl());
        }

        return view('admin.section.show', ['group' => $group, 'links' => $links]);
    }
}
