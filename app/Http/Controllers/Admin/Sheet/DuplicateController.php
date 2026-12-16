<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Sheet\Stay;
use App\Services\Sheet\StayMerge;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Super admin only (App\Support\Permissions::SUPER_ADMIN_ONLY): the "Duplicate guests" list on the Daily Sheet. A guest who is in two
 * rooms (the sheet typed them into a new room and the old record stayed) is fixed by clicking the room that is the final one.
 */
class DuplicateController extends Controller
{
    use ReturnsToSheet;

    public function merge(Request $request, StayMerge $merges)
    {
        $data = $request->validate([
            'keep'    => ['required', 'exists:cs_stays,id'],
            'amounts' => ['nullable', 'in:carried,added'],
        ], ['keep.required' => 'Click the room that is the final one.']);

        try {
            $done = $merges->mergeDuplicates(Stay::findOrFail($data['keep']), $data['amounts'] ?? null, $request->user()->id);
        } catch (ValidationException $e) {
            return $this->backToSheet($request)->with('error', collect($e->errors())->flatten()->first());
        }

        return $this->backToSheet($request)->with('success', $done['text']);
    }
}
