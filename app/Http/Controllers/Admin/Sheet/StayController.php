<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Services\CollatedInvoice;
use App\Services\StayBilling;
use App\Models\Sheet\Status;
use App\Services\Sheet\StayMerge;
use App\Services\Sheet\StayService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** A guest in a room: check in, edit, check out, reopen, remove. */
class StayController extends Controller
{
    use ReturnsToSheet;

    public function __construct(private StayService $stays, private StayMerge $merges) {}

    /** The panel shown beside the sheet: figures, ledger and forms. */
    public function show(Request $request, Stay $stay)
    {
        $picked = $request->query('date') ? Carbon::parse($request->query('date'))->startOfDay() : null;   // the sheet sends no day while it shows today
        $day = $picked ?? today();
        // A guest still in the house on a sheet that shows today: the bill card shows the whole planned stay (Stay::plannedEnd). 'fig' stays the stay
        // so far: it is what the row, the payment limit, the check-out and the dock use.
        $wholeEnd = $stay->plannedEnd($picked);
        $stay->load(['room.building', 'room.floor', 'room.tags', 'company', 'guest', 'moves.user', 'people', 'charges.creator', 'allocations.payment.allocations.stay.room', 'allocations.payment.creator', 'allocations.payment.refund', 'factures', 'invoices.company']);
        $canMove = $request->user()->canRoute('admin.sheet.stays.move') && in_array($stay->status, ['reserved', 'in_house'], true);
        $rooms = $canMove ? $this->merges->tree($stay, $request->user()->hasPermission('sheet', 'move_keep')) : ['tree' => [], 'merge' => []];

        // Never kept by a browser: the figures are for a day, and a second computer must get the server's answer for this moment, not a copy.
        return response()->view('admin.sheet._panel', [
            'stay'      => $stay,
            'day'       => $day,
            'fig'       => $stay->figures($day),
            'whole'     => $wholeEnd ? $stay->figures($day, $wholeEnd) : null,
            'wholeEnd'  => $wholeEnd,
            'state'     => $stay->state($day),
            'back'      => $request->query('back', route('admin.sheet.index', [], false)),
            'companies' => Company::active()->orderBy('name')->get(['id', 'name']),
            'moveTree'  => $rooms['tree'],
            'moveMerge' => $rooms['merge'],
            'canMove'   => $canMove,
            'syncWarning' => \App\Models\Sheet\SyncWarning::open()->where('stay_id', $stay->id)->first(),
            // The History block (what people did in the app and what the Google Sheet changed) needs Daily Sheet → History.
            'canHistory'  => $canHistory = request()->user()->canRoute('admin.sheet.rooms.history'),
            'history'     => $canHistory ? app(\App\Services\Sheet\StayHistory::class)->for($stay) : collect(),
            // "Card issued" (when the guest's room key was made, and by whom): only the button is here, once Door cards is live and for people who may see
            // Door cards. The details are fetched when it is pressed (sheet.stays.key-cards), so opening a panel costs nothing extra.
            'canKeyCards' => \App\Services\Sheet\DoorCards::isLive() && $request->user()->canRoute('admin.sheet.door-cards.index'),
            'methods'   => Payment::methods(),
            'billing'   => $this->billing($request, $stay),
            'currency'  => Setting::get('currency_symbol', '$'),
        ], 200, ['Cache-Control' => 'no-store, private']);
    }

    /** The panel's Invoices section, or null for someone who may neither see nor make invoices. */
    private function billing(Request $request, Stay $stay): ?array
    {
        $user = $request->user();
        if (!$user->canRoute('admin.invoices.index') && !$user->canRoute('admin.invoices.stay-store')) {
            return null;
        }
        $service = app(StayBilling::class);
        $company = $stay->company;
        $paid = $service->paidByInvoice($stay);
        $unbilled = $service->unbilled($stay);

        return [
            'invoices'  => $stay->invoices->sortBy([['issue_date', 'asc'], ['id', 'asc']])->values(),
            'paid'      => $paid,
            'unbilled'  => $unbilled,
            'upto'      => $stay->countedUntil(today()),
            'inclusive' => Stay::inclusiveDays(),
            'warnings'  => $service->warnings($stay),
            'rate'      => app(CollatedInvoice::class)->stayTaxRate($company),
            'exempt'    => (bool) ($company?->tax_exempt && $company->taxExemptionReady()),
            // the guest's own invoice (not for a company that only takes collated ones) / the company's collated invoice
            'own'       => !$company || $company->invoice_type !== 'collate',
            'collates'  => (bool) ($company && $company->is_active && $company->collates()),
            'hasPayments' => $stay->allocations->isNotEmpty(),
            'terms'     => Setting::get('invoice_terms', 'Thank you for staying with us.'),
        ];
    }

    public function store(Request $request, Room $room)
    {
        $v = Validator::make($request->all(), [
            'guest_initials'    => ['nullable', 'string', 'max:20'],
            'guest_name'        => ['required', 'string', 'max:160'],
            'guest_id'          => ['nullable', 'integer', 'exists:guests,id'],
            'email'             => ['nullable', 'email', 'max:255'],
            'phone'             => ['nullable', 'string', 'max:40'],
            'special_requests'  => ['nullable', 'string', 'max:500'],
            'company_id'        => ['nullable', 'exists:companies,id'],
            'pax'               => ['required', 'integer', 'between:1,20'],
            'arrival_date'      => ['required', 'date'],
            'planned_departure' => ['nullable', 'date', 'after_or_equal:arrival_date'],
            'rate'              => ['required', 'numeric', 'min:0'],
            'arrived'           => ['nullable', 'boolean'],
            'notes'             => ['nullable', 'string', 'max:500'],
            'people'            => ['nullable', 'array', 'max:19'],
            'people.*.guest_id' => ['nullable', 'integer', 'exists:guests,id'],
            'people.*.initials' => ['nullable', 'string', 'max:20'],
            'people.*.name'     => ['nullable', 'string', 'max:160', 'required_with:people.*.email,people.*.phone'],
            'people.*.email'    => ['nullable', 'email', 'max:255'],
            'people.*.phone'    => ['nullable', 'string', 'max:40'],
        ], ['people.*.name.required_with' => 'Type the name of each person you added.'], ['people.*.email' => 'email', 'people.*.phone' => 'phone']);
        if ($v->fails()) {
            return back()->withInput()->withErrors($v, 'stay')->with('open_stay_modal', $room->id);
        }
        $data = $v->validated();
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
            'guest_initials'    => ['nullable', 'string', 'max:20'],
            'guest_name'        => ['required', 'string', 'max:160'],
            'guest_id'          => ['nullable', 'integer', 'exists:guests,id'],
            'email'             => ['nullable', 'email', 'max:255'],
            'phone'             => ['nullable', 'string', 'max:40'],
            'special_requests'  => ['nullable', 'string', 'max:500'],
            'company_id'        => ['nullable', 'exists:companies,id'],
            'pax'               => ['required', 'integer', 'between:1,20'],
            'arrival_date'      => ['required', 'date'],
            'planned_departure' => ['nullable', 'date', 'after_or_equal:arrival_date'],
            'rate'              => ['required', 'numeric', 'min:0'],
            'notes'             => ['nullable', 'string', 'max:500'],
        ]);

        $named = 1 + $stay->people()->count();
        if ($data['pax'] < $named) {
            return $this->backToSheet($request, $stay)->with('error', "{$named} people are named on this stay. Remove one under \"Guests in this room\" first.");
        }

        $room = $stay->room;   // the room changes only through "Move to another room" (reason and audit trail)
        $ends = $stay->checked_out_on ?? (($data['planned_departure'] ?? null) ? Carbon::parse($data['planned_departure']) : null);
        try {
            $this->stays->assertRoomFree($room, Carbon::parse($data['arrival_date']), $ends, $stay->id);
        } catch (ValidationException $e) {
            return $this->backToSheet($request, $stay)->with('error', collect($e->errors())->flatten()->first());
        }
        if ($stay->checked_out_on && Carbon::parse($data['arrival_date'])->gt($stay->checked_out_on)) {
            return $this->backToSheet($request, $stay)->with('error', 'The arrival date cannot be after the check-out date.');
        }

        // only this stay changes: the guest list is never edited from here (a chosen existing guest is copied onto the stay)
        $who = app(\App\Services\Sheet\SheetGuests::class)->forForm($data, $stay);

        // Company: anyone who may edit can ADD one to a guest that has none; changing or clearing one needs sheet.edit_company (super admin always).
        $company = ($data['company_id'] ?? null) ?: null;
        if ($stay->company_id !== null && !$request->user()->hasPermission('sheet', 'edit_company')) {
            $company = $stay->company_id;
        }

        $stay->update($who + [
            'company_id'        => $company,
            'pax'               => $data['pax'],
            'arrival_date'      => $data['arrival_date'],
            'planned_departure' => ($data['planned_departure'] ?? null) ?: null,
            'rate'              => $data['rate'],
            'notes'             => $data['notes'] ?? null,
        ]);

        return $this->backToSheet($request, $stay)->with('success', 'Stay saved.');
    }

    /**
     * Room history → Edit on a guest who has already left: check-in, check-out, days and total, kept consistent.
     *  - Changed dates give the days, counted the hotel way for a guest who has left: the check-out day is not a day (15/12 to 16/12 is 1 day).
     *  - Changed days (dates untouched) move the check-out date.
     *  - A total that is not what the days and the current rate give changes the daily rate: rate = (total - extras) / days.
     * The stay's own figures (rate, dates) are what is recorded, so the sheet, statements and Google Sheet push all follow; History keeps before → after.
     */
    public function updateCheckedOut(Request $request, Stay $stay)
    {
        $inclusive = Stay::inclusiveDays();
        $data = $request->validate([
            'arrival_date'   => ['required', 'date'],
            'checked_out_on' => ['required', 'date', 'after_or_equal:arrival_date', 'before_or_equal:today'],
            'days'           => ['required', 'integer', 'min:' . ($inclusive ? 1 : 0), 'max:3650'],
            'total'          => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ], [
            'checked_out_on.before_or_equal' => 'The check-out date cannot be after today: this guest has already left.',
            'checked_out_on.after_or_equal'  => 'The check-out date cannot be before the check-in date.',
        ]);

        if ($stay->status !== 'checked_out' || !$stay->checked_out_on) {
            return back()->with('error', 'Only a guest who has already left can be corrected here. Use Edit on the Daily Sheet for the others.');
        }
        if ($stay->invoices()->exists()) {
            return back()->with('error', "{$stay->guest_name} is on an invoice, so the dates and total are locked. Delete the invoice first to change them.");
        }

        $arrival = Carbon::parse($data['arrival_date'])->startOfDay();
        $out = Carbon::parse($data['checked_out_on'])->startOfDay();
        $oldDays = $stay->days($stay->checked_out_on);
        $oldRate = (float) $stay->rate;
        $extras = (float) $stay->load('charges')->figures(today())['charges'];

        if (!$arrival->isSameDay($stay->arrival_date) || !$out->isSameDay($stay->checked_out_on)) {
            $days = Stay::daysBetween($arrival, $out);                              // the dates decide
        } elseif ((int) $data['days'] !== $oldDays) {
            $days = (int) $data['days'];                                            // days decide: the check-out date follows
            $out = $arrival->copy()->addDays($days);                                // a guest who left is billed by nights
            if ($out->gt(today())) {
                return back()->with('error', "{$days} days from {$arrival->format('d/m/Y')} would put the check-out after today: this guest has already left.");
            }
        } else {
            $days = $oldDays;
        }

        $total = round((float) $data['total'], 2);
        $rate = $oldRate;
        if (abs($total - round($days * $oldRate + $extras, 2)) > 0.004) {          // the total was typed: the daily rate follows
            if ($days < 1) {
                return back()->with('error', 'A stay of 0 days cannot take a total. Change the dates first.');
            }
            if ($total < $extras - 0.004) {
                return back()->with('error', 'The total cannot be lower than the extras already charged (' . number_format($extras, 2) . ').');
            }
            $rate = round(($total - $extras) / $days, 2);
        }

        try {
            $this->stays->assertRoomFree($stay->room, $arrival, $out, $stay->id);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        $stay->update(['arrival_date' => $arrival, 'checked_out_on' => $out, 'rate' => $rate]);

        $saved = $stay->fresh()->load('charges')->figures(today());

        return back()->with('success', "{$stay->guest_name}: {$saved['days']} " . ($saved['days'] === 1 ? 'day' : 'days') . ' at ' . number_format($rate, 2) . ', total ' . number_format($saved['total'], 2) . '.');
    }

    /** Every room for the dates chosen in the New check-in dialog, as floors of room cells, each flagged free or not (with the reason). */
    public function availability(Request $request)
    {
        $d = $request->validate(['from' => ['required', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = Carbon::parse($d['from'])->startOfDay();
        $to = !empty($d['to']) ? Carbon::parse($d['to'])->startOfDay() : null;

        $buildings = \App\Models\Sheet\Building::active()->with('floors.rooms')->orderBy('sort_order')->orderBy('name')->get();
        $rooms = $buildings->flatMap(fn ($b) => $b->floors->flatMap->rooms);
        $busy = $this->stays->unavailable($rooms, $from, $to);

        $floors = [];
        $free = 0;
        foreach ($buildings as $b) {
            foreach ($b->floors as $f) {
                $cells = $f->rooms->sortBy('number', SORT_NATURAL)->map(fn ($r) => [
                    'id' => $r->id, 'number' => $r->number, 'rate' => $r->default_rate !== null ? (float) $r->default_rate : null, 'url' => route('admin.sheet.stays.store', $r),
                    'free' => !isset($busy[$r->id]), 'reason' => $busy[$r->id] ?? null,
                ])->values();
                if ($cells->isNotEmpty()) {
                    $free += $cells->where('free', true)->count();
                    $floors[] = ['name' => $b->name . ' ' . $f->heading(), 'rooms' => $cells];
                }
            }
        }

        return response()->json(['floors' => $floors, 'free' => $free, 'total' => $rooms->count(), 'busy' => count($busy)]);
    }

    /**
     * Guests already in the guest list with this email or phone, so staff can use them instead of typing a duplicate.
     * Emails and phone numbers are masked for staff who may not see them (they are never filled into the form then).
     */
    public function guestLookup(Request $request)
    {
        $see = \App\Support\Contact::visible();
        $matches = app(\App\Services\Sheet\SheetGuests::class)->matches($request->query('email'), $request->query('phone'), $request->integer('except') ?: null);

        return response()->json(['see' => $see, 'matches' => $matches->map(function (array $m) use ($see) {
            $g = $m['guest'];

            return [
                'id' => $g->id, 'by' => $m['by'], 'source' => $g->sourceLabel(),
                'initials' => (string) $g->initials, 'name' => trim($g->first_name . ' ' . $g->last_name), 'display' => $g->displayName(),
                'email' => $see ? (string) $g->email : \App\Support\Contact::email($g->email),
                'phone' => $see ? (string) $g->phone : \App\Support\Contact::phone($g->phone),
            ];
        })->all()]);
    }

    /**
     * Move the guest to another room during the stay. The reason is required and kept with the move. When the room is held by the SAME
     * guest (the sheet typed them into the new room as a second record) the move is a merge into that record; for somebody else it is
     * refused, unless a super admin ticks Force (the same merge, which deletes this record). See App\Services\Sheet\StayMerge.
     */
    public function move(Request $request, Stay $stay)
    {
        $data = $request->validate([
            'to_room_id' => ['required', 'exists:cs_rooms,id'],
            'moved_on'   => ['required', 'date'],
            'reason'     => ['required', 'string', 'min:3', 'max:255'],
            'amounts'    => ['nullable', 'in:carried,added'],
            'force'      => ['nullable', 'boolean'],
            'keep'       => ['nullable', 'in:target,mover'],   // Force only: which record's details survive (target = the one in the room, today's behaviour)
        ], ['to_room_id.required' => 'Choose the room the guest is moving to.', 'reason.required' => 'Say why the guest is being moved.', 'reason.min' => 'Say why the guest is being moved.']);
        $to = Room::with('building', 'floor')->findOrFail($data['to_room_id']);
        $on = Carbon::parse($data['moved_on']);
        $user = $request->user();
        $was = $stay->room->number;

        try {
            $plan = $this->merges->decide($stay, $to, $on, $request->boolean('force'), $user);
            if ($plan['mode'] === 'move') {
                $move = $this->stays->move($stay, $to, $on, $data['reason'], $user->id);

                return $this->backToSheet($request, $stay)->with('success', "{$stay->guest_name} moved from {$move->from_label} to {$move->to_label}.");
            }
            // the choice of record is for whoever has sheet.move_keep (a super admin always), on the Force path only (decide() has already checked that); anyone else gets the room's record
            $keepMover = $plan['mode'] === 'force' && $request->input('keep') === 'mover';
            $done = $this->merges->merge($stay, $plan['into'], $on, $data['reason'], $data['amounts'] ?? null, $plan['mode'] === 'force', $user->id, $keepMover);
        } catch (ValidationException $e) {
            return $this->backToSheet($request, $stay)->with('error', collect($e->errors())->flatten()->first());
        }

        $into = $plan['into'];

        return $this->backToSheet($request, $done['kept'])->with('success', match (true) {
            $plan['mode'] === 'force' && $keepMover => "{$stay->displayName()} is now in room {$to->number}: this record was kept (arrived {$stay->arrival_date->format('d/m/Y')}) and the record of {$into->displayName()} that was in that room was deleted. Room {$was} is empty.",
            $plan['mode'] === 'force' => "Room {$was} is empty. The record of {$stay->guest_name} was deleted and the record of {$into->displayName()} in room {$to->number} stays.",
            default => "{$stay->guest_name} was already in room {$to->number}: the two records are now one (the one in room {$to->number}). Room {$was} is empty.",
        });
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
        $this->stays->checkOut($stay, $on, now());   // after the hotel's check-out time it is recorded as a late check-out

        $due = $stay->fresh(['charges', 'allocations.payment'])->figures($on)['due'];
        $msg = "{$stay->guest_name} checked out" . ($stay->late_checkout ? ' (late check-out, after ' . StayService::checkOutTime() . ')' : '') . '.';
        if ($due > 0.004) {
            return $this->backToSheet($request, $stay)->with('success', $msg . ' ' . Setting::get('currency_symbol', '$') . number_format($due, 2) . ' is still due.');
        }

        return $this->backToSheet($request, $stay)->with('success', $msg);
    }

    /**
     * Rooms status menu on the sheet: moving a stay to CHECKIN / CONTINUE / CHECKOUT / LATE CHECKOUT does what the words say (check in,
     * undo a check-out, check out, check out after the check-out time); a custom status is only a label with a colour. Both check-outs
     * free the room the same way. JSON in, JSON out (the sheet reloads itself).
     */
    public function setStatus(Request $request, Stay $stay)
    {
        $data = $request->validate(['status_id' => ['required', 'integer']]);
        $st = Status::byId((int) $data['status_id']);
        $fail = fn (string $m) => throw ValidationException::withMessages(['status_id' => $m]);
        if (!$st || $st->kind !== 'room' || !$st->is_active || ($st->isSystem() && !in_array($st->key, Status::WORKFLOW, true))) {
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
                } elseif ($stay->planned_departure && $stay->planned_departure->lt(today())) {
                    // CONTINUE is a label, it never moves the planned departure, so on a guest whose date has passed it could not change the row
                    // (they stay OVERDUE): say so instead of answering "done" and showing nothing.
                    $fail('The planned departure (' . $stay->planned_departure->format('d/m') . ') has passed and CONTINUE does not move it. Change the date in the guest\'s Manage tab to keep them.');
                } elseif ($stay->planned_departure && $stay->planned_departure->isSameDay(today())) {
                    // Due out today: the label makes the row say CONTINUE for today. The planned date stays, so tomorrow they are OVERDUE unless it is changed.
                    $stay->update(['status_id' => $st->id]);
                    $msg = "{$stay->guest_name}: {$st->name}. The planned departure is still {$stay->planned_departure->format('d/m')}, so the row shows " . Status::key('room', 'overdue')->name . ' tomorrow unless the date is changed.';
                } else {
                    $stay->update(['status_id' => null]);   // nothing to hold off: clears any other label
                }
                break;
            case 'checkout':
            case 'latecheckout':
                $stay->status === 'in_house' || $fail('Only a guest who is in the house can be checked out.');
                $on = today();
                $on->lt($stay->arrival_date) && $fail('The check-out date cannot be before the arrival date.');
                $this->stays->checkOut($stay, $on, now(), $st->key === 'latecheckout' ? true : null);
                $due = $stay->fresh(['charges', 'allocations.payment'])->figures($on)['due'];
                $msg = "{$stay->guest_name} checked out" . ($stay->late_checkout ? ' (late check-out)' : '') . '.' . ($due > 0.004 ? ' ' . Setting::get('currency_symbol', '$') . number_format($due, 2) . ' is still due.' : '');
                break;
            default: // a custom status
                $stay->status !== 'checked_out' || $fail('This guest has already left.');
                $stay->update(['status_id' => $st->id]);
        }

        return response()->json(['message' => $msg]);
    }

    /**
     * A payment status put on the guest by hand (the Payment status menu): a custom label, or "back to the automatic status" when the DUE / PAID
     * the amounts give is picked. A status with a trigger (record payment, refund) works through its dialogue instead, never through here.
     */
    public function setPaymentStatus(Request $request, Stay $stay)
    {
        $data = $request->validate(['status_id' => ['required', 'integer']]);
        $st = Status::byId((int) $data['status_id']);
        if (!$st || $st->kind !== 'payment' || !$st->is_active || $st->trigger_key) {
            throw ValidationException::withMessages(['status_id' => 'That status cannot be chosen here.']);
        }

        if (in_array($st->key, ['due', 'paid'], true)) {   // what the amounts say: just take the label off
            $stay->update(['payment_status_id' => null]);
            $msg = "{$stay->guest_name}: back to the automatic payment status.";
        } else {
            $stay->update(['payment_status_id' => $st->id]);
            $msg = "{$stay->guest_name}: {$st->name}.";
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
        if ($stay->charges()->exists() || $stay->allocations()->exists() || $stay->factures()->exists() || $stay->invoices()->exists()) {
            return $this->backToSheet($request, $stay)->with('error', 'This stay has charges, payments, factures or an invoice. Remove those first, or check the guest out instead.');
        }
        $name = $stay->guest_name;
        $stay->delete();

        return $this->backToSheet($request)->with('success', "Stay of {$name} removed.");
    }
}
