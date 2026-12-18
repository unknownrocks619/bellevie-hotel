<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use App\Support\SettingsSections;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Daily Sheet statuses: names and colours of the Rooms status (CHECKIN, CONTINUE, CHECKOUT …) and the payment Status (DUE / PAID),
 * which room status a running stay shows by default, and custom room statuses staff can put on a stay. Rows are tinted by their colour.
 *
 * The screen moved from Client Sheet → Statuses to Settings → Statuses (the "Daily Sheet" cards, next to Lead status); it is the same
 * forms posting to the same routes. The routes need Settings → Statuses (View to open, Edit to change); each card inside has its own
 * permission row (Daily Sheet · Rooms status, Daily Sheet · Payment status: View / Create / Edit / Delete), checked here for the kind of
 * status being touched. The old address redirects. Errors go to the "sheetStatuses" bag so the settings page can show them in its Statuses tab.
 */
class StatusController extends Controller
{
    /** Where the screen lives now. */
    private function home(): string
    {
        return route('admin.settings.index') . '#statuses';
    }

    /** The old Client Sheet → Statuses address (bookmarks, older links). */
    public function index()
    {
        return redirect()->to($this->home());
    }

    /** What the Settings → Statuses tab shows for the Daily Sheet. */
    public static function viewData(): array
    {
        return [
            'room'    => Status::where('kind', 'room')->orderBy('sort_order')->orderBy('id')->get(),
            'payment' => Status::where('kind', 'payment')->orderBy('sort_order')->get(),
            'inUse'   => Stay::whereNotNull('status_id')->selectRaw('status_id, count(*) n')->groupBy('status_id')->pluck('n', 'status_id')
                ->union(Stay::whereNotNull('payment_status_id')->selectRaw('payment_status_id AS status_id, count(*) n')->groupBy('payment_status_id')->pluck('n', 'status_id')->all()),
        ];
    }

    /** 403 unless this person has $action on the Rooms / Payment card of $kind. */
    private function authorizeKind(string $kind, string $action): void
    {
        abort_unless(SettingsSections::card(auth()->user(), $kind, $action), 403, 'You do not have permission to ' . $action . ' ' . $kind . ' statuses.');
    }

    public function store(Request $request)
    {
        $this->authorizeKind($request->input('kind') === 'payment' ? 'payment' : 'room', 'create');   // "Add a room status" / "Add a payment status"
        $data = $request->validateWithBag('sheetStatuses', [
            'kind'    => ['nullable', Rule::in(['room', 'payment'])],
            'name'    => ['required', 'string', 'max:30'],
            'color'   => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'trigger' => ['nullable', Rule::in(array_keys(Status::TRIGGERS))],   // payment statuses only
        ]);
        $kind = $data['kind'] ?? 'room';
        $this->assertUnique($kind, $data['name'], null);
        Status::create([
            'kind' => $kind, 'name' => trim($data['name']), 'color' => strtoupper($data['color']),
            'trigger_key' => $kind === 'payment' ? ($data['trigger'] ?? null) : null,
            'sort_order' => (int) Status::where('kind', $kind)->max('sort_order') + 1,
        ]);
        Status::flush();

        return redirect()->to($this->home())->with('success', "Status “{$data['name']}” added.");
    }

    public function update(Request $request)
    {
        // One form carries both cards; a kind this person cannot edit is left as it is, whatever is posted.
        $kinds = array_values(array_filter(['room', 'payment'], fn (string $k) => SettingsSections::card($request->user(), $k, 'edit')));
        abort_unless($kinds, 403, 'You do not have permission to edit the Daily Sheet statuses.');
        $roomsToo = in_array('room', $kinds, true);

        $data = $request->validateWithBag('sheetStatuses', [
            'statuses'             => ['required', 'array'],
            'statuses.*.name'      => ['required', 'string', 'max:30'],
            'statuses.*.color'     => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'statuses.*.is_active' => ['nullable', 'boolean'],
            'statuses.*.trigger'   => ['nullable', Rule::in(array_keys(Status::TRIGGERS))],   // payment statuses only
            'default'              => [$roomsToo ? 'required' : 'nullable', 'integer'],   // the room card's radio; not posted without it
        ]);
        $all = Status::cached()->keyBy('id');
        $default = null;
        if ($roomsToo) {
            $default = $all->get((int) $data['default']);
            if (!$default || $default->kind !== 'room' || in_array($default->key, ['empty', 'block', 'latecheckout'], true)) {
                throw ValidationException::withMessages(['default' => 'Choose which room status is the default.'])->errorBag('sheetStatuses');
            }
        }

        foreach ($data['statuses'] as $id => $d) {
            $st = $all->get((int) $id);
            if (!$st || !in_array($st->kind, $kinds, true)) {
                continue;
            }
            $this->assertUnique($st->kind, $d['name'], $st->id, $data['statuses']);
            $st->name = trim($d['name']);
            $st->color = strtoupper($d['color']);
            if (!$st->isSystem()) {
                $st->is_active = (bool) ($d['is_active'] ?? false);
            }
            // What picking a payment status does: DUE is worked out from the amounts and takes none; only the form of a payment row posts one.
            if ($st->kind === 'payment' && $st->key !== 'due' && array_key_exists('trigger', $d)) {
                $st->trigger_key = $d['trigger'] ?: null;
            }
            $st->is_default = $st->kind === 'room' && $st->id === $default->id && $st->is_active;   // only reached for a kind they may edit; room rows need $default
            $st->save();
        }
        Status::flush();

        return redirect()->to($this->home())->with('success', 'Statuses saved.');
    }

    public function destroy(Status $status)
    {
        $this->authorizeKind($status->kind, 'delete');
        if ($status->isSystem()) {
            return redirect()->to($this->home())->with('error', "“{$status->name}” is part of how the sheet works and can't be deleted. You can rename and recolour it.");
        }
        $column = $status->kind === 'payment' ? 'payment_status_id' : 'status_id';
        $n = Stay::where($column, $status->id)->count();
        $status->delete(); // stays that carried it go back to the status the sheet works out
        Stay::where($column, $status->id)->update([$column => null]);
        Status::flush();

        return redirect()->to($this->home())->with('success', "Status “{$status->name}” deleted" . ($n ? " ({$n} " . ($n === 1 ? 'stay goes' : 'stays go') . ' back to its normal status).' : '.'));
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
            throw ValidationException::withMessages([$posted ? "statuses.{$ignore}.name" : 'name' => "There is already a status called “{$clash->name}”."])->errorBag('sheetStatuses');
        }
    }
}
