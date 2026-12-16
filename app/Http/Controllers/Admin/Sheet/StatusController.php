<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Client Sheet → Statuses: names and colours of the Rooms status (CHECKIN, CONTINUE, CHECKOUT …) and the payment Status (DUE / PAID),
 * which room status a running stay shows by default, and custom room statuses staff can put on a stay. Rows are tinted by their colour.
 */
class StatusController extends Controller
{
    public function index()
    {
        return view('admin.sheet.setup.statuses', [
            'room'    => Status::where('kind', 'room')->orderBy('sort_order')->orderBy('id')->get(),
            'payment' => Status::where('kind', 'payment')->orderBy('sort_order')->get(),
            'inUse'   => Stay::whereNotNull('status_id')->selectRaw('status_id, count(*) n')->groupBy('status_id')->pluck('n', 'status_id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:30'],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);
        $this->assertUnique('room', $data['name'], null);
        Status::create(['kind' => 'room', 'name' => trim($data['name']), 'color' => strtoupper($data['color']), 'sort_order' => (int) Status::where('kind', 'room')->max('sort_order') + 1]);
        Status::flush();

        return redirect()->route('admin.sheet-setup.statuses.index')->with('success', "Status “{$data['name']}” added.");
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'statuses'             => ['required', 'array'],
            'statuses.*.name'      => ['required', 'string', 'max:30'],
            'statuses.*.color'     => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'statuses.*.is_active' => ['nullable', 'boolean'],
            'default'              => ['required', 'integer'],
        ]);
        $all = Status::cached()->keyBy('id');
        $default = $all->get((int) $data['default']);
        if (!$default || $default->kind !== 'room' || in_array($default->key, ['empty', 'block', 'latecheckout'], true)) {
            throw ValidationException::withMessages(['default' => 'Choose which room status is the default.']);
        }

        foreach ($data['statuses'] as $id => $d) {
            $st = $all->get((int) $id);
            if (!$st) {
                continue;
            }
            $this->assertUnique($st->kind, $d['name'], $st->id, $data['statuses']);
            $st->name = trim($d['name']);
            $st->color = strtoupper($d['color']);
            if (!$st->isSystem()) {
                $st->is_active = (bool) ($d['is_active'] ?? false);
            }
            $st->is_default = $st->kind === 'room' && $st->id === $default->id && $st->is_active;
            $st->save();
        }
        Status::flush();

        return redirect()->route('admin.sheet-setup.statuses.index')->with('success', 'Statuses saved.');
    }

    public function destroy(Status $status)
    {
        if ($status->isSystem()) {
            return back()->with('error', "“{$status->name}” is part of how the sheet works and can't be deleted. You can rename and recolour it.");
        }
        $n = Stay::where('status_id', $status->id)->count();
        $status->delete(); // stays that carried it go back to the status the sheet works out
        Stay::where('status_id', $status->id)->update(['status_id' => null]);
        Status::flush();

        return redirect()->route('admin.sheet-setup.statuses.index')->with('success', "Status “{$status->name}” deleted" . ($n ? " ({$n} " . ($n === 1 ? 'stay goes' : 'stays go') . ' back to its normal status).' : '.'));
    }

    /** Names must be different within a kind (ignoring case). */
    private function assertUnique(string $kind, string $name, ?int $ignore, ?array $posted = null): void
    {
        $name = mb_strtolower(trim($name));
        $clash = Status::where('kind', $kind)->get()->first(function (Status $s) use ($name, $ignore, $posted) {
            if ($s->id === $ignore) {
                return false;
            }
            $theirs = $posted[$s->id]['name'] ?? $s->name;

            return mb_strtolower(trim($theirs)) === $name;
        });
        if ($clash) {
            throw ValidationException::withMessages([$posted ? "statuses.{$ignore}.name" : 'name' => "There is already a status called “{$clash->name}”."]);
        }
    }
}
