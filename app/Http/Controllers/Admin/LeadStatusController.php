<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\LeadStatusTrigger;
use App\Support\SettingsSections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Settings → Statuses → Lead status: the stages of a lead. Everything here is AJAX (the screen lives inside the settings page, whose own
 * Save button does not cover it). Permissions are the "Lead status" row under Settings → Statuses (App\Support\Permissions): adding needs
 * Create, rename / recolour / reorder / triggers need Edit, deleting needs Delete, and all of it needs Statuses → Edit as well.
 *
 * Confirmed and Lost are the two outcomes (App\Models\LeadStatus::OUTCOMES): renamed and recoloured, never deleted or moved, and they
 * stay last. Every other status is an open stage that can be added, reordered and deleted; deleting one that leads still use moves
 * those leads to a status the admin picks.
 */
class LeadStatusController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:40'],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ], ['color.regex' => 'Pick a colour.']);
        $name = trim($data['name']);
        $this->assertUniqueName($name, null);

        $status = LeadStatus::create([
            'key'         => LeadStatus::keyFor($name),
            'name'        => $name,
            'color'       => strtoupper($data['color']),
            'tint'        => LeadStatus::tintFor($data['color']),
            'icon'        => 'bi-circle',
            'probability' => 0,
            'sort_order'  => 100000, // last of the open stages once renumbered, before Confirmed and Lost
        ]);
        LeadStatus::renumber();

        return response()->json(['ok' => true, 'message' => "Status “{$name}” added.", 'row' => $this->row($status->refresh())]);
    }

    public function update(Request $request, LeadStatus $leadStatus): JsonResponse
    {
        $data = $request->validate([
            'name'        => ['sometimes', 'required', 'string', 'max:40'],
            'color'       => ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'probability' => ['sometimes', 'required', 'integer', 'min:0', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:160'],
            'optional'    => ['sometimes', 'boolean'],
        ], ['color.regex' => 'Pick a colour.']);

        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
            $this->assertUniqueName($data['name'], $leadStatus->id);
        }
        if (isset($data['color'])) {
            $data['color'] = strtoupper($data['color']);
            $data['tint'] = LeadStatus::tintFor($data['color']);
        }
        if (array_key_exists('description', $data)) {
            $data['description'] = trim((string) $data['description']) ?: null;
        }
        if ($leadStatus->isOutcome()) {
            unset($data['probability'], $data['optional']); // Confirmed is always 100% and Lost 0%; neither is a step that can be skipped
        }
        $leadStatus->update($data);

        return response()->json(['ok' => true, 'message' => 'Saved.', 'status' => $this->payload($leadStatus->refresh())]);
    }

    /** The order of the open statuses (Confirmed and Lost are always last, whatever is posted). */
    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['order' => ['required', 'array'], 'order.*' => ['string']]);
        $open = LeadStatus::book()->openKeys();
        $order = array_values(array_unique(array_filter($data['order'], fn ($k) => in_array($k, $open, true))));
        LeadStatus::renumber($order);

        return response()->json(['ok' => true, 'message' => 'Order saved.'] + $this->state());
    }

    /**
     * Which steps move a lead into this status on its own (the "Progress movement" trigger).
     * Posted: type = progress, events = { step: { from: [status keys] } } for every step that should be ON for this status.
     * A step points at one status only: turning it on here turns it off where it was. The "new enquiry" step must always have a status.
     */
    public function triggers(Request $request, LeadStatus $leadStatus): JsonResponse
    {
        $type = LeadStatusTrigger::PROGRESS;
        $steps = array_keys(LeadStatusTrigger::TYPES[$type]['events']);
        $request->validate([
            'events'          => ['present', 'array'],
            'events.*'        => ['nullable', 'array'],
            'events.*.from'   => ['nullable', 'array'],
            'events.*.from.*' => ['string'],
        ]);
        if ($leadStatus->isOutcome()) {
            throw ValidationException::withMessages(['events' => "“{$leadStatus->name}” is an outcome: leads are moved into it by hand."]);
        }
        // (read from the request: validated() leaves out an empty list, which is how "no step ticked" arrives)
        $on = array_intersect_key($request->input('events', []), array_flip($steps));
        $open = LeadStatus::book()->openKeys();

        DB::transaction(function () use ($leadStatus, $type, $steps, $on, $open) {
            foreach ($steps as $step) {
                $mine = LeadStatusTrigger::where(['lead_status_id' => $leadStatus->id, 'type' => $type, 'event' => $step])->first();
                if (!array_key_exists($step, $on)) {
                    if ($mine && $step === LeadStatusTrigger::ENTRY_EVENT) {
                        throw ValidationException::withMessages(['events' => 'New enquiries must start in some status: tick “' . LeadStatusTrigger::eventLabel($type, $step) . '” on another status to move it there.']);
                    }
                    $mine?->delete();
                    continue;
                }
                // The entry step has no "from"; for the others an empty list means "from any open status" (stored as null).
                $from = null;
                if ($step !== LeadStatusTrigger::ENTRY_EVENT) {
                    $picked = array_values(array_unique(array_filter($on[$step]['from'] ?? [], fn ($k) => $k !== $leadStatus->key && in_array($k, $open, true))));
                    $from = $picked ?: null;
                }
                // One status per step: take it off whichever status had it.
                LeadStatusTrigger::where(['type' => $type, 'event' => $step])->where('lead_status_id', '!=', $leadStatus->id)->delete();
                $mine ? $mine->update(['from_keys' => $from]) : LeadStatusTrigger::create(['lead_status_id' => $leadStatus->id, 'type' => $type, 'event' => $step, 'from_keys' => $from]);
            }
        });
        LeadStatus::forget();

        return response()->json(['ok' => true, 'message' => 'Trigger saved.'] + $this->state());
    }

    public function destroy(Request $request, LeadStatus $leadStatus): JsonResponse
    {
        if ($leadStatus->isOutcome()) {
            throw ValidationException::withMessages(['status' => "“{$leadStatus->name}” can't be deleted: bookings, invoices and the Lead Report depend on it. You can rename and recolour it."]);
        }
        if (LeadStatusTrigger::where(['lead_status_id' => $leadStatus->id, 'event' => LeadStatusTrigger::ENTRY_EVENT])->exists()) {
            throw ValidationException::withMessages(['status' => "New enquiries start in “{$leadStatus->name}”. Tick “" . LeadStatusTrigger::eventLabel(LeadStatusTrigger::PROGRESS, LeadStatusTrigger::ENTRY_EVENT) . '” on another status first, then delete this one.']);
        }

        $count = Lead::withTrashed()->where('status', $leadStatus->key)->count();
        $target = null;
        if ($count > 0) {
            $data = $request->validate(['move_to' => ['required', 'string']], ['move_to.required' => "Choose the status the {$count} " . ($count === 1 ? 'lead' : 'leads') . ' go to.']);
            $target = LeadStatus::book()->open()->get($data['move_to']);
            if (!$target || $target->id === $leadStatus->id) {
                throw ValidationException::withMessages(['move_to' => 'Choose another open status for those leads.']);
            }
        }

        DB::transaction(function () use ($leadStatus, $target, $count) {
            if ($target) {
                $now = now();
                $body = "{$leadStatus->name} → {$target->name} (the status “{$leadStatus->name}” was deleted)";
                $meta = json_encode(['from' => $leadStatus->key, 'to' => $target->key, 'deleted_status' => true]);
                Lead::withTrashed()->where('status', $leadStatus->key)->orderBy('id')->chunkById(500, function ($leads) use ($target, $body, $meta, $now) {
                    DB::table('lead_activities')->insert($leads->map(fn ($l) => [
                        'lead_id' => $l->id, 'user_id' => auth()->id(), 'type' => 'status', 'body' => $body, 'meta' => $meta, 'created_at' => $now, 'updated_at' => $now,
                    ])->all());
                });
                Lead::withTrashed()->where('status', $leadStatus->key)->update(['status' => $target->key]);
            }
            // Triggers of other statuses that only fired for leads at this one no longer name it.
            LeadStatusTrigger::query()->get()->each(function (LeadStatusTrigger $t) use ($leadStatus) {
                if ($t->from_keys && in_array($leadStatus->key, $t->from_keys, true)) {
                    $t->update(['from_keys' => array_values(array_diff($t->from_keys, [$leadStatus->key])) ?: null]);
                }
            });
            $leadStatus->delete(); // its own triggers go with it
        });
        LeadStatus::renumber();

        return response()->json([
            'ok' => true,
            'message' => "Status “{$leadStatus->name}” deleted" . ($count ? " and {$count} " . ($count === 1 ? 'lead' : 'leads') . " moved to “{$target->name}”." : '.'),
        ] + $this->state());
    }

    // ── Helpers ─────────────────────────────────────────────────

    /** Names must differ (ignoring case). */
    private function assertUniqueName(string $name, ?int $ignore): void
    {
        $clash = LeadStatus::query()->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))->get()
            ->first(fn (LeadStatus $s) => mb_strtolower(trim($s->name)) === mb_strtolower($name));
        if ($clash) {
            throw ValidationException::withMessages(['name' => "There is already a status called “{$clash->name}”."]);
        }
    }

    /** What a screen needs to redraw one status. */
    private function payload(LeadStatus $s): array
    {
        return ['key' => $s->key, 'name' => $s->name, 'color' => $s->color, 'tint' => $s->tint, 'fg' => $s->fg, 'probability' => $s->probability, 'description' => $s->description, 'optional' => $s->optional];
    }

    /**
     * What the screen redraws after a change that can touch other statuses (a step moves between statuses, a status is deleted):
     * the trigger of every status (key => step => from keys), its one-line text, and how many leads each status has.
     */
    private function state(): array
    {
        $book = LeadStatus::book();

        return [
            'summaries' => $book->all()->map(fn (LeadStatus $s) => self::triggerSummary($s))->all(),
            'triggers'  => $book->all()->map(fn (LeadStatus $s) => (object) $book->triggersOf($s)->where('type', LeadStatusTrigger::PROGRESS)->mapWithKeys(fn ($t) => [$t->event => $t->from_keys])->all())->all(),
            'counts'    => self::counts(),
        ];
    }

    /** Leads per status key, spam and deleted leads included (they keep a status too). */
    public static function counts(): array
    {
        return Lead::withTrashed()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }

    private function row(LeadStatus $s): string
    {
        $user = auth()->user();   // the person who just added it may be able to Create but not Edit or Delete

        return view('admin.settings._lead-status-row', ['s' => $s, 'count' => 0, 'summary' => self::triggerSummary($s),
            'canEdit' => SettingsSections::card($user, 'lead', 'edit'), 'canDelete' => SettingsSections::card($user, 'lead', 'delete')])->render();
    }

    /** "New leads start here" / "Moves here when a proforma is issued" / "" (no trigger). */
    public static function triggerSummary(LeadStatus $s): string
    {
        $triggers = LeadStatus::book()->triggersOf($s)->where('type', LeadStatusTrigger::PROGRESS);
        $parts = [];
        if ($triggers->contains('event', LeadStatusTrigger::ENTRY_EVENT)) {
            $parts[] = 'New leads start here';
        }
        $steps = $triggers->where('event', '!=', LeadStatusTrigger::ENTRY_EVENT)
            ->map(fn (LeadStatusTrigger $t) => lcfirst(LeadStatusTrigger::eventLabel($t->type, $t->event)))->values();
        if ($steps->isNotEmpty()) {
            $parts[] = ($parts ? 'moves' : 'Moves') . ' here when ' . $steps->join(', ', ' or ');
        }

        return implode(', ', $parts);
    }
}
