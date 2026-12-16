<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\SyncChange;
use App\Models\Sheet\SyncRun;
use App\Models\Sheet\SyncWarning;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;
use Illuminate\Http\JsonResponse;
use App\Services\Sheet\SheetMoves;
use App\Models\Sheet\Room;
use App\Services\Sheet\GoogleSheetFetcher;
use App\Services\Sheet\SheetSync;
use App\Services\Sheet\SyncConnectionTest;
use App\Services\Sheet\SyncException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Client Sheet → Excel data → Google Sheet: connect it, sync now, and read the history of every change. */
class SyncController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request)
    {
        $f = $this->filters($request);
        $changes = $this->query($f)->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.sheet.setup.sync', [
            'f'         => $f,
            'changes'   => $changes,
            'runs'      => SyncRun::with('user')->orderByDesc('id')->limit(20)->get(),
            'run'       => $f['run'] ? SyncRun::with('user')->find($f['run']) : null,
            'buildings' => Building::orderBy('name')->pluck('name'),
            'kinds'     => SyncChange::KINDS,
            'total'     => SyncChange::count(),
        ]);
    }

    public function csv(Request $request)
    {
        $f = $this->filters($request);
        $name = 'google-sheet-sync-history-' . today()->toDateString() . '.csv';

        return response()->streamDownload(function () use ($f) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['When', 'Direction', 'Run', 'What', 'Building', 'Room', 'Cell', 'Guest', 'Field', 'Before', 'After', 'Note', 'Changed by', 'Sheet last edited by']);
            $this->query($f)->orderByDesc('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $c) {
                    fputcsv($out, [$c->occurred_at->format('Y-m-d H:i:s'), $c->isPush() ? 'Sent to the sheet' : 'Pulled from the sheet', $c->run_id, $c->label(), $c->building, $c->room, $c->cell, $c->guest, $c->field, $c->old_value, $c->new_value, $c->message, $c->user_name, $c->editor_name]);
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Sheet address and automatic sync on / off. */
    public function settings(Request $request): RedirectResponse
    {
        $request->validate(['sheet' => ['nullable', 'string', 'max:300']]);
        $input = trim((string) $request->input('sheet', ''));
        $id = GoogleSheetFetcher::sheetId($input);
        if ($input !== '' && !$id) {
            return back()->withErrors(['sheet' => 'That is not a Google Sheets address. Paste the link from the browser or the sheet\'s id.'])->withInput();
        }
        if ($id !== GoogleSheetFetcher::sheetId(Setting::get('sheet_google_id', ''))) {
            Setting::set('sheet_sync_hash', '', 'sheet'); // a different sheet is always read in full
            foreach (['sheet_sync_modified_at', 'sheet_sync_downloaded_at', 'sheet_sync_stopped_modified', 'sheet_sync_retry_after'] as $k) {
                Setting::set($k, '', 'sheet');
            }
        }
        Setting::set('sheet_google_id', (string) $id, 'sheet');
        Setting::set('sheet_sync_enabled', $request->boolean('automatic') ? '1' : '0', 'sheet');

        return back()->with('success', $id ? 'The Google Sheet settings were saved.' : 'The Google Sheet was disconnected.');
    }

    /** Test connection: every step of the path to the sheet, nothing written. Uses the address typed in the box if there is one. */
    public function test(Request $request, SyncConnectionTest $test): RedirectResponse
    {
        $request->validate(['sheet' => ['nullable', 'string', 'max:300']]);
        $result = $test->run($request->input('sheet'));

        return redirect(route('admin.sheet-setup.data.index') . '#googleSheet')->with('sheet_sync_test', $result);
    }

    public function run(Request $request, SheetSync $sync): RedirectResponse
    {
        try {
            // A person pressed it: force a fresh read and end anything stuck (SheetSync::takeOver).
            $run = $sync->run('manual', $request->user()->id, $request->boolean('force'), takeOver: true);
        } catch (SyncException $e) {
            return $this->after($request)->with('error', $e->getMessage());
        }
        $to = $this->after($request);
        if (!$run) {
            return $to->with('success', 'The Google Sheet has not changed since the last sync.');
        }
        if ($run->status !== 'ok') {
            return $to->with('error', $run->message);
        }

        return $to->with('success', 'Synced: ' . $run->message);
    }

    /** Back to where Sync now was pressed (the Daily Sheet icon), else to the Google Sheet card. */
    private function after(Request $request): RedirectResponse
    {
        return $request->boolean('back') ? back() : redirect(route('admin.sheet-setup.data.index') . '#googleSheet');
    }

    /** Rooms to choose from in the "Moved" dialog of a removed-row warning. */
    public function moveOptions(SyncWarning $warning, SheetMoves $moves): JsonResponse
    {
        abort_if($warning->resolved_at || !$warning->stay, 404);

        return response()->json($moves->options($warning));
    }

    /** The row left the sheet because the guest changed rooms: record the move. */
    public function moved(Request $request, SyncWarning $warning, SheetMoves $moves): RedirectResponse
    {
        $data = $request->validate([
            'to_room_id' => ['required', 'exists:cs_rooms,id'],
            'moved_on'   => ['required', 'date', 'before_or_equal:today'],
            'amounts'    => ['nullable', 'in:carried,added'],
            'note'       => ['nullable', 'string', 'max:200'],
        ], ['to_room_id.required' => 'Choose the room the guest moved to.']);

        try {
            $move = $moves->move($warning, Room::with('building', 'floor')->findOrFail($data['to_room_id']), Carbon::parse($data['moved_on']), $data['amounts'] ?? null, $data['note'] ?? null, $request->user()->id);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', "{$warning->stay->guest_name} moved from {$move->from_label} to {$move->to_label}.");
    }

    /** Staff dealt with a "row removed without check-out" warning (usually by checking the guest out). */
    public function resolve(Request $request, SyncWarning $warning): RedirectResponse
    {
        $warning->update(['resolved_at' => now(), 'resolved_by' => $request->user()->id, 'resolution' => $warning->stay && $warning->stay->status === 'checked_out' ? 'checked_out' : 'staff']);

        return back()->with('success', 'Warning marked as dealt with.');
    }

    private function filters(Request $request): array
    {
        $date = function ($v) {
            try {
                return $v ? \Illuminate\Support\Carbon::parse((string) $v)->toDateString() : '';
            } catch (\Throwable) {
                return '';
            }
        };

        return [
            'run'      => (int) $request->query('run', 0) ?: 0,
            'kind'     => array_key_exists((string) $request->query('kind'), SyncChange::KINDS) ? (string) $request->query('kind') : '',
            'direction' => in_array($request->query('direction'), ['pull', 'push'], true) ? (string) $request->query('direction') : '',
            'building' => trim((string) $request->query('building', '')),
            'q'        => trim((string) $request->query('q', '')),
            'from'     => $date($request->query('from')),
            'to'       => $date($request->query('to')),
        ];
    }

    private function query(array $f)
    {
        return SyncChange::query()
            ->when($f['run'], fn ($q, $v) => $q->where('run_id', $v))
            ->when($f['kind'], fn ($q, $v) => $q->where('kind', $v))
            ->when($f['direction'], fn ($q, $v) => $q->where('direction', $v))
            ->when($f['building'], fn ($q, $v) => $q->where('building', $v))
            ->when($f['from'], fn ($q, $v) => $q->whereDate('occurred_at', '>=', $v))
            ->when($f['to'], fn ($q, $v) => $q->whereDate('occurred_at', '<=', $v))
            ->when($f['q'], function ($q, $v) {
                $t = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $v) . '%';
                $q->where(fn ($w) => $w->where('guest', 'like', $t)->orWhere('room', 'like', $t)->orWhere('message', 'like', $t));
            });
    }
}
