<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use App\Services\Sheet\StayService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** A guest in a room: check in, edit, check out, reopen, remove. */
class StayController extends Controller
{
    use ReturnsToSheet;

    public function __construct(private StayService $stays) {}

    /** The panel shown beside the sheet: figures, ledger and forms. */
    public function show(Request $request, Stay $stay)
    {
        $day = $request->query('date') ? Carbon::parse($request->query('date'))->startOfDay() : today();
        $stay->load(['room.building', 'room.floor', 'room.tags', 'company', 'charges', 'allocations.payment', 'factures']);

        return view('admin.sheet._panel', [
            'stay'      => $stay,
            'day'       => $day,
            'fig'       => $stay->figures($day),
            'state'     => $stay->state($day),
            'back'      => $request->query('back', route('admin.sheet.index', [], false)),
            'companies' => Company::active()->orderBy('name')->get(['id', 'name']),
            'rooms'     => Room::with('building', 'floor')->whereHas('building', fn ($q) => $q->where('is_active', true))->get()->sortBy(fn ($r) => $r->building->name . str_pad($r->number, 8, '0', STR_PAD_LEFT)),
            'syncWarning' => \App\Models\Sheet\SyncWarning::open()->where('stay_id', $stay->id)->first(),
            'syncChanges' => \App\Models\Sheet\SyncChange::where('stay_id', $stay->id)->orderByDesc('id')->limit(40)->get(),
            'methods'   => Payment::methods(),
            'currency'  => Setting::get('currency_symbol', '$'),
        ]);
    }

    public function store(Request $request, Room $room)
    {
        $data = $request->validate([
            'guest_name'        => ['required', 'string', 'max:160'],
            'company_id'        => ['nullable', 'exists:companies,id'],
            'pax'               => ['required', 'integer', 'between:1,20'],
            'arrival_date'      => ['required', 'date'],
            'planned_departure' => ['nullable', 'date', 'after_or_equal:arrival_date'],
            'rate'              => ['required', 'numeric', 'min:0'],
            'arrived'           => ['nullable', 'boolean'],
            'notes'             => ['nullable', 'string', 'max:500'],
        ]);
        $data['arrived'] = $request->boolean('arrived', true);

        try {
            $stay = $this->stays->create($room, $data, $request->user()->id);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors(), 'stay')->with('open_stay_modal', $room->id);
        }

        return $this->backToSheet($request)->with('success', "{$stay->guest_name} " . ($stay->status === 'in_house' ? 'checked in to' : 'expected in') . " room {$room->number}.");
    }

    public function update(Request $request, Stay $stay)
    {
        $data = $request->validate([
            'room_id'           => ['required', 'exists:cs_rooms,id'],
            'guest_name'        => ['required', 'string', 'max:160'],
            'company_id'        => ['nullable', 'exists:companies,id'],
            'pax'               => ['required', 'integer', 'between:1,20'],
            'arrival_date'      => ['required', 'date'],
            'planned_departure' => ['nullable', 'date', 'after_or_equal:arrival_date'],
            'rate'              => ['required', 'numeric', 'min:0'],
            'notes'             => ['nullable', 'string', 'max:500'],
        ]);

        $room = Room::findOrFail($data['room_id']);
        $ends = $stay->checked_out_on ?? ($data['planned_departure'] ? Carbon::parse($data['planned_departure']) : null);
        try {
            $this->stays->assertRoomFree($room, Carbon::parse($data['arrival_date']), $ends, $stay->id);
        } catch (ValidationException $e) {
            return $this->backToSheet($request, $stay)->with('error', collect($e->errors())->flatten()->first());
        }
        if ($stay->checked_out_on && Carbon::parse($data['arrival_date'])->gt($stay->checked_out_on)) {
            return $this->backToSheet($request, $stay)->with('error', 'The arrival date cannot be after the check-out date.');
        }

        $stay->update([
            'room_id'           => $room->id,
            'guest_name'        => trim($data['guest_name']),
            'company_id'        => $data['company_id'] ?: null,
            'pax'               => $data['pax'],
            'arrival_date'      => $data['arrival_date'],
            'planned_departure' => $data['planned_departure'] ?: null,
            'rate'              => $data['rate'],
            'notes'             => $data['notes'] ?? null,
        ]);

        return $this->backToSheet($request, $stay)->with('success', 'Stay saved.');
    }

    public function checkIn(Request $request, Stay $stay)
    {
        if ($stay->status !== 'reserved') {
            return $this->backToSheet($request, $stay)->with('error', 'This guest is already checked in.');
        }
        $this->stays->checkIn($stay);

        return $this->backToSheet($request, $stay)->with('success', "{$stay->guest_name} checked in.");
    }

    public function checkOut(Request $request, Stay $stay)
    {
        $data = $request->validate(['date' => ['nullable', 'date']]);
        $on = Carbon::parse($data['date'] ?? today())->startOfDay();
        if ($stay->status !== 'in_house') {
            return $this->backToSheet($request, $stay)->with('error', 'Only a guest who is in the house can be checked out.');
        }
        if ($on->lt($stay->arrival_date)) {
            return $this->backToSheet($request, $stay)->with('error', 'The check-out date cannot be before the arrival date.');
        }
        $this->stays->checkOut($stay, $on);

        $due = $stay->fresh(['charges', 'allocations.payment'])->figures($on)['due'];
        $msg = "{$stay->guest_name} checked out.";
        if ($due > 0.004) {
            return $this->backToSheet($request, $stay)->with('success', $msg . ' ' . Setting::get('currency_symbol', '$') . number_format($due, 2) . ' is still due.');
        }

        return $this->backToSheet($request, $stay)->with('success', $msg);
    }

    /**
     * Rooms status menu on the sheet: moving a stay to CHECKIN / CONTINUE / CHECKOUT does what the words say (check in, undo a
     * check-out, check out); a custom status is only a label with a colour. JSON in, JSON out (the sheet reloads itself).
     */
    public function setStatus(Request $request, Stay $stay)
    {
        $data = $request->validate(['status_id' => ['required', 'integer']]);
        $st = Status::byId((int) $data['status_id']);
        $fail = fn (string $m) => throw ValidationException::withMessages(['status_id' => $m]);
        if (!$st || $st->kind !== 'room' || !$st->is_active || ($st->isSystem() && !in_array($st->key, ['checkin', 'continue', 'checkout'], true))) {
            $fail('That status cannot be chosen.');
        }

        $msg = "{$stay->guest_name}: {$st->name}.";
        switch ($st->key) {
            case 'checkin':
                $stay->status === 'reserved' || $fail('This guest is already checked in.');
                $this->stays->checkIn($stay);
                $msg = "{$stay->guest_name} checked in.";
                break;
            case 'continue':
                $stay->status !== 'reserved' || $fail('This guest has not arrived yet.');
                if ($stay->status === 'checked_out') {
                    $this->stays->reopen($stay);
                    $msg = "{$stay->guest_name}'s check-out was undone.";
                } else {
                    $stay->update(['status_id' => null]);
                }
                break;
            case 'checkout':
                $stay->status === 'in_house' || $fail('Only a guest who is in the house can be checked out.');
                $on = today();
                $on->lt($stay->arrival_date) && $fail('The check-out date cannot be before the arrival date.');
                $this->stays->checkOut($stay, $on);
                $due = $stay->fresh(['charges', 'allocations.payment'])->figures($on)['due'];
                $msg = "{$stay->guest_name} checked out." . ($due > 0.004 ? ' ' . Setting::get('currency_symbol', '$') . number_format($due, 2) . ' is still due.' : '');
                break;
            default: // a custom status
                $stay->status !== 'checked_out' || $fail('This guest has already left.');
                $stay->update(['status_id' => $st->id]);
        }

        return response()->json(['message' => $msg]);
    }

    public function reopen(Request $request, Stay $stay)
    {
        if ($stay->status !== 'checked_out') {
            return $this->backToSheet($request, $stay)->with('error', 'This guest has not been checked out.');
        }
        try {
            $this->stays->reopen($stay);
        } catch (ValidationException $e) {
            return $this->backToSheet($request, $stay)->with('error', collect($e->errors())->flatten()->first());
        }

        return $this->backToSheet($request, $stay)->with('success', "{$stay->guest_name} is back in the house.");
    }

    public function destroy(Request $request, Stay $stay)
    {
        if ($stay->charges()->exists() || $stay->allocations()->exists() || $stay->factures()->exists()) {
            return $this->backToSheet($request, $stay)->with('error', 'This stay has charges, payments or factures. Remove those first, or check the guest out instead.');
        }
        $name = $stay->guest_name;
        $stay->delete();

        return $this->backToSheet($request)->with('success', "Stay of {$name} removed.");
    }
}
