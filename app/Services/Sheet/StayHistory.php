<?php

namespace App\Services\Sheet;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\SyncChange;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Everything that happened to one guest's record, newest first, for the History block of the Daily Sheet panel: what people did in the app
 * (charges, payments, factures, edits, check-in/out, moves, merges: the App\Services\HistoryRecorder entries whose subject is this stay) and
 * what the Google Sheet sync changed or sent (cs_sync_changes). A record nobody has touched since it was loaded simply has none.
 */
class StayHistory
{
    /** Colour of the label per kind of app entry (the same pills as the sheet's). */
    private const TONES = ['create' => 'green', 'edit' => 'blue', 'delete' => 'red'];

    /** The label of an app entry by what the request was (the route's last word), before falling back to create / edit / delete. */
    private const EVENTS = [
        'store' => ['Added', 'green'], 'destroy' => ['Removed', 'red'], 'update' => ['Changed', 'blue'], 'move' => ['Moved', 'navy'],
        'check-in' => ['Checked in', 'green'], 'check-out' => ['Checked out', 'navy'], 'reopen' => ['Reopened', 'blue'],
        'status' => ['Status', 'blue'], 'checkout-details' => ['Corrected', 'blue'], 'send-to-sheet' => ['Sent', 'green'],
    ];

    /**
     * @return Collection<int, array{key: string, at: \Illuminate\Support\Carbon, source: string, label: string, tone: string, text: string, details: array<int, string>, by: string}>
     */
    public function for(Stay $stay, int $limit = 60): Collection
    {
        $app = ActivityLog::where('subject_type', Stay::class)->where('subject_id', $stay->id)->orderByDesc('id')->limit($limit)->get()
            ->map(fn (ActivityLog $l) => [
                'key'     => 'app-' . $l->id,   // never changes, however many newer events arrive: the open drawer matches its rows by it (see _live-drawer-js)
                'at'      => $l->created_at,
                'source'  => 'app',
                'label'   => self::EVENTS[$l->event][0] ?? ActivityLog::ACTIONS[$l->action]['label'] ?? Str::headline((string) $l->action),
                'tone'    => self::EVENTS[$l->event][1] ?? self::TONES[$l->action] ?? '',
                'text'    => (string) $l->description,
                'details' => $this->details($l, $stay),
                'by'      => $l->user_name ?: 'the system',
            ]);

        $sheet = SyncChange::where('stay_id', $stay->id)->orderByDesc('id')->limit($limit)->get()
            ->map(fn (SyncChange $c) => [
                'key'     => 'sheet-' . $c->id,
                'at'      => $c->occurred_at,
                'source'  => 'sheet',
                'label'   => $c->label(),
                'tone'    => $c->tone(),
                'text'    => $c->field ? Str::headline((string) $c->field) . ': ' . $this->show($c->old_value) . ' → ' . $this->show($c->new_value) : (string) $c->message,
                'details' => [],
                'by'      => $c->isPush()
                    ? 'sent to the sheet' . ($c->cell ? ' (' . $c->cell . ')' : '') . ', changed by ' . ($c->user_name ?: 'the system')
                    : 'from the Google Sheet' . ($c->editor_name ? ', edited by ' . $c->editor_name : ''),
            ]);

        return $app->concat($sheet)->sortByDesc(fn ($h) => $h['at']?->getTimestamp() ?? 0)->take($limit)->values();
    }

    /** What changed on this stay itself (field: before → after), and for a move the rooms; the description already says the rest. */
    private function details(ActivityLog $log, Stay $stay): array
    {
        $lines = [];
        $hasMove = collect((array) $log->changes)->contains(fn ($c) => ($c['model'] ?? '') === 'Stay Move');
        foreach ((array) $log->changes as $change) {
            $fields = (array) ($change['fields'] ?? []);
            if (($change['model'] ?? '') === 'Stay' && (int) ($change['id'] ?? 0) === $stay->id && ($change['event'] ?? '') === 'updated') {
                foreach ($fields as $field => $pair) {
                    if ($field === 'room_id' && $hasMove) {
                        continue;   // the move line below says it with the room names
                    }
                    if (str_ends_with((string) $field, '_id') && !in_array($field, ['company_id', 'room_id'], true)) {
                        continue;   // a bare number says nothing
                    }
                    $name = fn ($v) => $this->show(match ($field) {
                        'company_id' => $v ? (Company::find($v)?->name ?? "#{$v}") : null,
                        'room_id'    => $v ? ($this->roomLabel((int) $v)) : null,
                        default      => $v,
                    });
                    $lines[] = Str::lower(Str::headline(preg_replace('/_id$/', '', (string) $field))) . ': ' . $name($pair[0] ?? null) . ' → ' . $name($pair[1] ?? null);
                }
            } elseif (($change['model'] ?? '') === 'Stay Move' && ($change['event'] ?? '') === 'created' && isset($fields['from_label'], $fields['to_label'])) {
                $lines[] = 'room: ' . $this->show($fields['from_label'][1] ?? null) . ' → ' . $this->show($fields['to_label'][1] ?? null);
            }
        }

        return array_slice($lines, 0, 8);
    }

    private function roomLabel(int $id): string
    {
        $room = Room::with('building')->find($id);

        return $room ? ($room->building->name . ' · Room ' . $room->number) : "#{$id}";
    }

    private function show(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '–';
        }

        return Str::limit(is_scalar($v) ? (string) $v : (string) json_encode($v), 60);
    }
}
