<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\Handover;
use App\Services\Sheet\HandoverList;
use App\Services\Sheet\HousekeepingList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Daily Sheet → Hand over (permission sheet.handover). Two lists, chosen in the dialog (`kind`):
 *  - Restaurant (the default): the guests in the house and arriving today, per building, to tick and print with the user's name and a signature line;
 *  - Housekeeping: a status for every room (CLIENT / EMPTY / CHECK OUT), per building, laid out like the hotel's Excel room status report.
 * Pressing Print records the print (POST store → cs_handovers + History) before the browser's print dialog opens on show(), which renders the
 * recorded rows, so what is printed is exactly what was recorded.
 */
class HandoverController extends Controller
{
    /** Past hand-overs shown in the dialog. */
    public const HISTORY = 30;

    /** The dialog's data: today's date, the building filters and the rows (the checkbox for everything on the sheet asks again with ?everything=1). */
    public function list(Request $request, HandoverList $list, HousekeepingList $rooms): JsonResponse
    {
        $kind = $this->kind($request);
        if ($kind === 'housekeeping') {
            return response()->json([
                'kind'      => $kind,
                'date'      => today()->format('d/m/Y'),
                'weekday'   => today()->format('l'),
                'buildings' => $list->buildings()->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values(),
                'blocks'    => $rooms->blocks(today()),
                'statuses'  => HousekeepingList::STATUSES,
            ])->header('Cache-Control', 'no-store');
        }

        $everything = $request->boolean('everything');

        return response()->json([
            'date'       => today()->format('d/m/Y'),
            'everything' => $everything,
            'buildings'  => $list->buildings()->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values(),
            'rows'       => $list->rows(today(), $everything)->all(),
            'states'     => HandoverList::STATES,
        ])->header('Cache-Control', 'no-store');
    }

    /** The list asked for: restaurant when nothing is said (older pages), housekeeping, or a 422 for anything else. */
    private function kind(Request $request): string
    {
        return $request->validate(['kind' => ['nullable', 'string', Rule::in(array_keys(Handover::KINDS))]])['kind'] ?? 'restaurant';
    }

    /** The chosen building (null = all of them): it has to be one of the active buildings of the Daily Sheet. */
    private function building(Request $request, HandoverList $list): ?\App\Models\Sheet\Building
    {
        $raw = $request->input('building');
        if ($raw === null || $raw === '' || $raw === 'all') {
            return null;
        }
        $building = $list->buildings()->firstWhere('id', (int) $raw);
        if (!$building) {
            throw ValidationException::withMessages(['building' => 'That building is not on the Daily Sheet.']);
        }

        return $building;
    }

    /** Record a print of the Housekeeping list: every room of the chosen building(s) as the sheet says it is right now. */
    private function storeHousekeeping(Request $request, HandoverList $list, HousekeepingList $rooms): JsonResponse
    {
        $request->validate(['building' => ['nullable']]);
        $building = $this->building($request, $list);
        $blocks = $rooms->blocks(today(), $building?->id);
        if (!$blocks) {
            throw ValidationException::withMessages(['building' => 'There are no rooms to list.']);
        }

        $t = HousekeepingList::totals($blocks);
        $user = $request->user();
        $handover = Handover::create([
            'user_id'        => $user->id,
            'user_name'      => $user->name,
            'kind'           => 'housekeeping',
            'building_id'    => $building?->id,
            'building_label' => $building?->name ?? 'All buildings',
            'everything'     => false,
            'for_date'       => today()->toDateString(),
            'rows'           => $blocks,
            'rooms'          => $t['occupancy'],
            'others'         => $t['checkout'],
            'pax'            => 0,
            'others_pax'     => 0,
        ]);

        return response()->json(['id' => $handover->id, 'url' => route('admin.sheet.handover.show', $handover) . '?print=1']);
    }

    /** Record a print: the chosen rows, taken again from the live list so only guests who are really on it (and in the chosen building) count. */
    public function store(Request $request, HandoverList $list, HousekeepingList $rooms): JsonResponse
    {
        if ($this->kind($request) === 'housekeeping') {
            return $this->storeHousekeeping($request, $list, $rooms);
        }

        $data = $request->validate([
            'building'   => ['nullable'],
            'everything' => ['nullable', 'boolean'],
            'stays'      => ['required', 'array', 'min:1', 'max:1000'],
            'stays.*'    => ['integer'],
        ]);
        $everything = $request->boolean('everything');

        $building = $this->building($request, $list);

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
            'for_date'       => today()->toDateString(),
            'rows'           => $rows->all(),
        ] + HandoverList::totals($rows));

        return response()->json(['id' => $handover->id, 'url' => route('admin.sheet.handover.show', $handover) . '?print=1']);
    }

    /** A recorded hand-over as a printable page (standalone, so it prints even for staff whose admin pages cannot be printed). */
    public function show(Request $request, Handover $handover)
    {
        if ($handover->isHousekeeping()) {
            return view('admin.sheet.housekeeping-print', [
                'handover'  => $handover,
                'blocks'    => $handover->rows,
                'statuses'  => HousekeepingList::STATUSES,
                'perRow'    => HousekeepingList::FLOORS_PER_ROW,
                'hotel'     => Setting::get('hotel_name', 'Bellevie Hotel'),
                'autoprint' => $request->boolean('print'),
            ]);
        }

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
            'id'         => $h->id,
            'when'       => $h->printedAt()->format('d/m/Y H:i'),
            'by'         => $h->user_name,
            'kind'       => $h->kind,
            'kind_label' => $h->kindLabel(),
            'filter'     => $h->building_label . ($h->everything ? ' · everything on the sheet' : ''),
            'summary'    => $h->summary(),
            'rooms'      => $h->rooms,
            'pax'        => $h->pax,
            'others'     => $h->others,
            'url'        => route('admin.sheet.handover.show', $h),
        ]);

        return response()->json(['handovers' => $items->values()])->header('Cache-Control', 'no-store');
    }
}
