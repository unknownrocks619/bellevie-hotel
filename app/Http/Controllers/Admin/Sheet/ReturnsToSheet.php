<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Models\Sheet\Stay;
use Illuminate\Http\Request;

trait ReturnsToSheet
{
    /**
     * Back to the page the form came from (kept to /admin/sheet), reopening the guest's panel on it.
     * When the form was posted from the page without leaving it (the guest panel, or a dialog open over it: fetch with Accept: application/json)
     * the answer is a SheetReply instead: the same chain, as JSON, and the panel refreshes itself.
     */
    protected function backToSheet(Request $request, ?Stay $stay = null, ?string $focus = null)
    {
        if ($request->expectsJson()) {
            return new SheetReply($stay?->id, $focus);
        }
        $to = (string) $request->input('_back', '');
        $parts = parse_url($to);
        $path = $parts['path'] ?? '';
        if (!str_starts_with($path, '/admin/sheet')) {
            return $stay ? redirect()->route('admin.sheet.index', ['open' => $stay->id]) : redirect()->route('admin.sheet.index');
        }
        parse_str($parts['query'] ?? '', $q);
        unset($q['open'], $q['focus']);
        if ($stay && $path === '/admin/sheet') {
            $q['open'] = $stay->id;
            if ($focus) {
                $q['focus'] = $focus;
            }
        }

        return redirect($path . ($q ? '?' . http_build_query($q) : ''));
    }
}
