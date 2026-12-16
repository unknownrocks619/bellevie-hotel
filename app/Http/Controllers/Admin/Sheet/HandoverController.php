<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\Handover;
use App\Services\Sheet\HandoverList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Daily Sheet → Hand over (permission sheet.handover): the guests in the house and arriving today, per building, to tick and print with the
 * user's name and a signature line. Pressing Print records the print (POST store → cs_handovers + History) before the browser's print dialog
 * opens on show(), which renders the recorded rows, so what is printed is exactly what was recorded.
 */
class HandoverController extends Controller
{
    /** Past hand-overs shown in the dialog. */
    public const HISTORY = 30;

    /** The dialog's data: today's date, the building filters and the rows (the checkbox for everything on the sheet asks again with ?everything=1). */
    public function list(Request $request, HandoverList $list): JsonResponse
    {
        $everything = $request->boolean('everything');

        return response()->json([
            'date'       => today()->format('d/m/Y'),
            'everything' => $everything,
            'buildings'  => $list->buildings()->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values(),
            'rows'       => $list->rows(today(), $everything)->all(),
            'states'     => HandoverList::STATES,
        ])->header('Cache-Control', 'no-store');
    }

    /** Record a print: the chosen rows, taken again from the live list so only guests who are really on it (and in the chosen building) count. */
    public function store(Request $request, HandoverList $list): JsonResponse
    {
        $data = $request->validate([
            'building'   => ['nullable'],
            'everything' => ['nullable', 'boolean'],
            'stays'      => ['required', 'array', 'min:1', 'max:1000'],
            'stays.*'    => ['integer'],
        ]);
        $everything = $request->boolean('everything');

        $building = null;
        $raw = $data['building'] ?? null;
        if ($raw !== null && $raw !== '' && $raw !== 'all') {
            $building = $list->buildings()->firstWhere('id', (int) $raw);
            if (!$building) {
                throw ValidationException::withMessages(['building' => 'That building is not on the Daily Sheet.']);
            }
        }

        $picked = array_flip(array_map('intval', $data['stays']));
        $rows = $list->rows(today(), $everything, $building?->id)->filter(fn (array $r) => isset($picked[$r['id']]))->values();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['stays' => 'Tick at least one guest to print.']);
        }

        $user = $request->user();
        $handover = Handover::create([
            'user_id'        => $user->id,
            'user_name'      => $user->name,
            'building_id'    => $building?->id,
            'building_label' => $building?->name ?? 'All buildings',
            'everything'     => $everything,
            'rows'           => $rows->all(),
        ] + HandoverList::totals($rows));

        return response()->json(['id' => $handover->id, 'url' => route('admin.sheet.handover.show', $handover) . '?print=1']);
    }

    /** A recorded hand-over as a printable page (standalone, so it prints even for staff whose admin pages cannot be printed). */
    public function show(Request $request, Handover $handover)
    {
        $sections = collect($handover->rows)->groupBy('building_id')->map(fn ($rows) => [
            'name'   => $rows->first()['building'],
            'rows'   => $rows->values()->all(),
            'totals' => HandoverList::totals($rows),
        ])->values();

        return view('admin.sheet.handover-print', [
            'handover' => $handover,
            'sections' => $sections,
            'grand'    => HandoverList::totals($handover->rows),
            'states'   => HandoverList::STATES,
            'hotel'    => Setting::get('hotel_name', 'Bellevie Hotel'),
            'autoprint' => $request->boolean('print'),
        ]);
    }

    /**
     * The saved page was printed again (its Print button, or Ctrl+P): nothing is saved, History gets "Reprinted handover ..." for the person
     * who did it (the middleware reads the hand-over from the route). The page that Print in the dialog just recorded does not call this.
     */
    public function reprint(Handover $handover): JsonResponse
    {
        return response()->json(['ok' => true]);
    }

    /** The last hand-overs, newest first (the "Past hand-overs" list in the dialog). */
    public function history(): JsonResponse
    {
        $items = Handover::latest('id')->limit(self::HISTORY)->get()->map(fn (Handover $h) => [
            'id'     => $h->id,
            'when'   => $h->printedAt()->format('d/m/Y H:i'),
            'by'     => $h->user_name,
            'filter' => $h->building_label . ($h->everything ? ' · everything on the sheet' : ''),
            'rooms'  => $h->rooms,
            'pax'    => $h->pax,
            'others' => $h->others,
            'url'    => route('admin.sheet.handover.show', $h),
        ]);

        return response()->json(['handovers' => $items->values()])->header('Cache-Control', 'no-store');
    }
}
