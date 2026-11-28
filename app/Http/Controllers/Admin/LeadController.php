<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadItem;
use App\Models\Proforma;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\User;
use App\Services\LeadAlertService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    public function __construct(private LeadAlertService $alerts) {}

    public function index(Request $request)
    {
        $query = Lead::with('assignee')
            ->when($request->status === 'open', fn ($q) => $q->open())
            ->when($request->status === 'attention', fn ($q) => $q->needsAttention())
            ->when($request->status && isset(Lead::STATUSES[$request->status]), fn ($q) => $q->where('status', $request->status))
            ->when($request->source, fn ($q, $v) => $q->where('source', $v))
            ->when($request->priority, fn ($q, $v) => $q->where('priority', $v))
            ->when($request->assigned, fn ($q, $v) => $v === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', $v))
            ->when($request->search, function ($q, $s) {
                $q->where(fn ($q) => $q->where('contact_name', 'like', "%$s%")
                    ->orWhere('organization', 'like', "%$s%")
                    ->orWhere('email', 'like', "%$s%")
                    ->orWhere('phone', 'like', "%$s%")
                    ->orWhere('reference', 'like', "%$s%"));
            });

        $view = $request->get('view', 'list') === 'board' ? 'board' : 'list';

        if ($view === 'board') {
            $leads = $query->orderByRaw("FIELD(priority,'hot','warm','cold')")->latest()->limit(500)->get()->groupBy('status');
        } else {
            $leads = $query->orderByRaw('next_follow_up_at IS NULL, next_follow_up_at')->latest()->paginate(25)->withQueryString();
        }

        $closedThisMonth = Lead::whereIn('status', ['won', 'lost'])->where('closed_at', '>=', now()->startOfMonth());
        $wonThisMonth = (clone $closedThisMonth)->where('status', 'won');
        $closedCount = $closedThisMonth->count();

        $stats = [
            'open'        => Lead::open()->count(),
            'attention'   => Lead::needsAttention()->count(),
            'pipeline'    => Lead::open()->sum('estimated_value'),
            'weighted'    => Lead::open()->get(['status', 'estimated_value'])->sum->weighted_value,
            'won_count'   => $wonThisMonth->count(),
            'won_value'   => $wonThisMonth->sum('estimated_value'),
            'win_rate'    => $closedCount ? round($wonThisMonth->count() / $closedCount * 100) : null,
            'new_week'    => Lead::where('created_at', '>=', now()->subDays(7))->count(),
        ];

        return view('admin.leads.index', [
            'leads'    => $leads,
            'view'     => $view,
            'stats'    => $stats,
            'users'    => User::orderBy('name')->get(['id', 'name']),
            'currency' => Setting::get('currency_symbol', '$'),
        ]);
    }

    public function create(Request $request)
    {
        $lead = new Lead([
            'source'       => 'phone',
            'enquiry_type' => 'rooms',
            'priority'     => 'warm',
            'status'       => 'new',
            'assigned_to'  => auth()->id(),
            'next_follow_up_at' => now()->addDay()->setTime(10, 0),
        ]);
        return view('admin.leads.create', $this->formData($lead));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $lead = DB::transaction(function () use ($data, $request) {
            $lead = Lead::create(Arr::except($data, ['items']));
            $this->syncItems($lead, $data['items'] ?? []);
            $rooms = $lead->items()->where('category', 'room')->get();
            $lead->log('system', 'Enquiry recorded (' . (Lead::SOURCES[$lead->source] ?? $lead->source) . ')'
                . ($rooms->isNotEmpty() ? "\nRooms requested: " . $rooms->map->summary->join('; ') : ''));
            if ($request->filled('initial_note')) {
                $lead->log('note', $request->initial_note);
            }
            return $lead;
        });

        $this->alerts->newLead($lead->load('assignee'));

        return redirect()->route('admin.leads.show', $lead)->with('success', "Lead {$lead->reference} created.");
    }

    public function show(Lead $lead)
    {
        $lead->load(['items.roomType', 'items.room', 'activities.user', 'proformas', 'assignee', 'guest', 'booking', 'visitorSession.pageViews']);

        return view('admin.leads.show', [
            'lead'     => $lead,
            'currency' => Setting::get('currency_symbol', '$'),
            'users'    => User::orderBy('name')->get(['id', 'name']),
            'defaults' => [
                'service_charge_rate' => Setting::get('service_charge_rate', 0),
                'tax_rate'            => Setting::get('tax_rate', 10),
                'terms'               => Setting::get('proforma_terms', "1. This is a proforma invoice and not a tax invoice.\n2. Rates are subject to availability at the time of confirmation.\n3. 50% advance payment is required to confirm the reservation."),
            ],
        ]);
    }

    public function edit(Lead $lead)
    {
        $lead->load('items');
        return view('admin.leads.edit', $this->formData($lead));
    }

    public function update(Request $request, Lead $lead)
    {
        $data = $this->validated($request, $lead);
        $oldStatus = $lead->status;
        $before = $this->snapshot($lead->load('items'));

        DB::transaction(function () use ($lead, $data) {
            $lead->update(Arr::except($data, ['items', 'status']));
            $this->syncItems($lead, $data['items'] ?? []);
        });

        $this->logChanges($lead, $before, $this->snapshot($lead->fresh()->load('items')));

        if (($data['status'] ?? $oldStatus) !== $oldStatus) {
            $this->changeStatus($lead, $data['status'], $data['lost_reason'] ?? null);
        }

        return redirect()->route('admin.leads.show', $lead)->with('success', 'Lead updated.');
    }

    public function destroy(Lead $lead)
    {
        $lead->delete();
        return redirect()->route('admin.leads.index')->with('success', "Lead {$lead->reference} deleted.");
    }

    /** Move a lead to another pipeline stage (from the lead page or the board). */
    public function updateStatus(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'status'      => ['required', Rule::in(array_keys(Lead::STATUSES))],
            'lost_reason' => ['nullable', 'required_if:status,lost', Rule::in(array_keys(Lead::LOST_REASONS))],
            'note'        => 'nullable|string|max:2000',
        ]);

        if ($data['status'] !== $lead->status) {
            $this->changeStatus($lead, $data['status'], $data['lost_reason'] ?? null, $data['note'] ?? null);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $lead->status, 'label' => $lead->status_label]);
        }
        return back()->with('success', "Stage changed to {$lead->status_label}.");
    }

    public function addActivity(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'type'              => ['required', Rule::in(LeadActivity::LOGGABLE)],
            'body'              => 'required|string|max:5000',
            'next_follow_up_at' => 'nullable|date',
            'clear_follow_up'   => 'nullable|boolean',
        ]);

        $lead->log($data['type'], $data['body']);

        $updates = [];
        if ($data['type'] !== 'note') {
            $updates['last_contacted_at'] = now();
            if ($lead->status === 'new') {
                $this->changeStatus($lead, 'contacted');
            }
        }
        if (!empty($data['next_follow_up_at'])) {
            $updates['next_follow_up_at'] = $data['next_follow_up_at'];
            $updates['reminder_sent_at'] = null;
        } elseif ($request->boolean('clear_follow_up')) {
            $updates['next_follow_up_at'] = null;
        }
        if ($updates) {
            $lead->update($updates);
        }

        return back()->with('success', 'Activity logged.');
    }

    public function assign(Request $request, Lead $lead)
    {
        $data = $request->validate(['assigned_to' => 'nullable|exists:users,id']);
        $lead->update($data);
        $lead->log('system', 'Assigned to ' . ($lead->fresh('assignee')->assignee?->name ?? 'nobody'));
        return back()->with('success', 'Lead assigned.');
    }

    // ── Proforma invoices ───────────────────────────────────────

    public function storeProforma(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'issue_date'          => 'required|date',
            'valid_until'         => 'nullable|date|after_or_equal:issue_date',
            'discount'            => 'nullable|numeric|min:0',
            'service_charge_rate' => 'nullable|numeric|min:0|max:100',
            'tax_rate'            => 'nullable|numeric|min:0|max:100',
            'notes'               => 'nullable|string|max:3000',
            'terms'               => 'nullable|string|max:5000',
        ]);

        $lead->load('items.roomType');
        if ($lead->items->isEmpty()) {
            return back()->withErrors(['proforma' => 'Add at least one room / hall / food item to the lead before issuing a proforma.']);
        }

        $items = $lead->items->map(fn (LeadItem $i) => [
            'category'    => $i->category,
            'description' => $i->description . ($i->roomType && !str_contains($i->description, $i->roomType->name) ? ' — ' . $i->roomType->name : ''),
            'qty_label'   => $i->quantity_label,
            'quantity'    => (float) $i->quantity,
            'duration'    => (float) $i->duration,
            'unit_price'  => (float) $i->unit_price,
            'amount'      => (float) $i->amount,
        ])->values()->all();

        $totals = Proforma::calculate(
            $lead->items->sum('amount'),
            (float) ($data['discount'] ?? 0),
            (float) ($data['service_charge_rate'] ?? 0),
            (float) ($data['tax_rate'] ?? 0),
            $lead->tax_exempt,
        );

        $proforma = $lead->proformas()->create(array_merge($totals, [
            'issue_date'          => $data['issue_date'],
            'valid_until'         => $data['valid_until'] ?? null,
            'items'               => $items,
            'service_charge_rate' => $data['service_charge_rate'] ?? 0,
            'tax_rate'            => $lead->tax_exempt ? 0 : ($data['tax_rate'] ?? 0),
            'tax_exempt'          => $lead->tax_exempt,
            'notes'               => $data['notes'] ?? null,
            'terms'               => $data['terms'] ?? null,
            'created_by'          => auth()->id(),
        ]));

        $lead->log('proforma', "Proforma {$proforma->number} issued for " . Setting::get('currency_symbol', '$') . number_format($proforma->total, 2), ['proforma_id' => $proforma->id]);

        if (in_array($lead->status, ['new', 'contacted'], true)) {
            $this->changeStatus($lead, 'quoted');
        }

        return redirect()->route('admin.leads.proformas.show', [$lead, $proforma]);
    }

    public function showProforma(Lead $lead, Proforma $proforma)
    {
        abort_unless($proforma->lead_id === $lead->id, 404);

        return view('admin.leads.proforma', [
            'lead'     => $lead,
            'proforma' => $proforma,
            'currency' => Setting::get('currency_symbol', '$'),
            'hotel'    => [
                'name'    => Setting::get('hotel_name', 'Bellevie Hotel'),
                'address' => trim(Setting::get('hotel_address', '') . ', ' . Setting::get('hotel_city', ''), ', '),
                'phone'   => Setting::get('hotel_phone'),
                'email'   => Setting::get('hotel_email'),
                'pan'     => Setting::get('hotel_pan_number'),
                'logo'    => Setting::get('logo_url'),
                'bank'    => Setting::get('proforma_bank_details'),
            ],
        ]);
    }

    public function destroyProforma(Lead $lead, Proforma $proforma)
    {
        abort_unless($proforma->lead_id === $lead->id, 404);
        $lead->log('proforma', "Proforma {$proforma->number} deleted");
        $proforma->delete();
        return back()->with('success', 'Proforma deleted.');
    }

    // ── Internals ───────────────────────────────────────────────

    private function changeStatus(Lead $lead, string $status, ?string $lostReason = null, ?string $note = null): void
    {
        $from = $lead->status_label;
        $updates = ['status' => $status];

        if (in_array($status, ['won', 'lost'], true)) {
            $updates['closed_at'] = now();
            $updates['next_follow_up_at'] = null;
            $updates['lost_reason'] = $status === 'lost' ? $lostReason : null;
        } else {
            $updates['closed_at'] = null;
            $updates['lost_reason'] = null;
        }

        // Won leads become guests in the CRM
        if ($status === 'won' && !$lead->guest_id && $lead->email) {
            $parts = preg_split('/\s+/', trim($lead->contact_name), 2);
            $guest = Guest::firstOrCreate(['email' => $lead->email], [
                'first_name' => $parts[0] ?? $lead->contact_name,
                'last_name'  => $parts[1] ?? '',
                'phone'      => $lead->phone,
                'internal_notes' => trim(($lead->position ? $lead->position . ', ' : '') . ($lead->organization ?? '')) ?: null,
            ]);
            $updates['guest_id'] = $guest->id;
        }

        $lead->update($updates);

        $body = "{$from} → {$lead->status_label}";
        if ($status === 'lost' && $lostReason) {
            $body .= ' (' . (Lead::LOST_REASONS[$lostReason] ?? $lostReason) . ')';
        }
        if ($note) {
            $body .= "\n" . $note;
        }
        $lead->log('status', $body, ['to' => $status]);

        if (in_array($status, ['won', 'lost'], true)) {
            $this->alerts->closed($lead->load('assignee'));
        }
    }

    /** Fields whose changes are written to the lead timeline, with display labels. */
    private const TRACKED = [
        'contact_name' => 'Name', 'position' => 'Position', 'organization' => 'Institution', 'phone' => 'Phone',
        'email' => 'Email', 'enquiry_type' => 'Enquiry for', 'check_in' => 'Check-in', 'check_out' => 'Check-out',
        'adults' => 'Adults', 'children' => 'Children', 'needs_conference' => 'Conference needed',
        'conference_pax' => 'Conference pax', 'conference_days' => 'Conference days', 'conference_start_date' => 'Conference date',
        'conference_start_time' => 'Conference start', 'conference_end_time' => 'Conference end', 'seating_arrangement' => 'Seating',
        'payment_mode' => 'Payment mode', 'tax_exempt' => 'Tax exempt', 'tax_document_received' => 'Tax document received',
        'priority' => 'Priority', 'assigned_to' => 'Assigned to', 'expected_decision_date' => 'Confirm by',
        'next_follow_up_at' => 'Next follow-up', 'special_requirements' => 'Special requirements',
    ];

    private function snapshot(Lead $lead): array
    {
        $fields = [];
        foreach (array_keys(self::TRACKED) as $f) {
            $fields[$f] = $this->display($f, $lead->$f);
        }
        $items = [];
        foreach ($lead->items as $i) {
            $items[$i->category][] = $i->summary;
        }
        return ['fields' => $fields, 'items' => $items, 'value' => (float) $lead->estimated_value];
    }

    private function display(string $field, $v): string
    {
        if ($v === null || $v === '') return '—';
        if (is_bool($v)) return $v ? 'Yes' : 'No';
        if ($v instanceof \Carbon\CarbonInterface) {
            return $field === 'next_follow_up_at' ? $v->format('d M Y H:i') : $v->format('d M Y');
        }
        return match ($field) {
            'enquiry_type'        => Lead::ENQUIRY_TYPES[$v] ?? $v,
            'seating_arrangement' => Lead::SEATING[$v] ?? $v,
            'payment_mode'        => Lead::PAYMENT_MODES[$v] ?? $v,
            'priority'            => Lead::PRIORITIES[$v]['label'] ?? $v,
            'assigned_to'         => User::find($v)?->name ?? '—',
            'conference_start_time', 'conference_end_time' => substr((string) $v, 0, 5),
            default               => \Illuminate\Support\Str::limit((string) $v, 80),
        };
    }

    /** Write one "Updated" timeline entry describing what changed (fields, rooms and other line items). */
    private function logChanges(Lead $lead, array $before, array $after): void
    {
        $lines = [];
        foreach (self::TRACKED as $f => $label) {
            if ($before['fields'][$f] !== $after['fields'][$f]) {
                $lines[] = "{$label}: {$before['fields'][$f]} → {$after['fields'][$f]}";
            }
        }
        $cats = array_unique(array_merge(array_keys($before['items']), array_keys($after['items'])));
        foreach ($cats as $cat) {
            $old = $before['items'][$cat] ?? [];
            $new = $after['items'][$cat] ?? [];
            if ($old === $new) continue;
            $label = $cat === 'room' ? 'Rooms' : (LeadItem::CATEGORIES[$cat]['label'] ?? ucfirst($cat));
            $removed = array_values(array_diff($old, $new));
            $added   = array_values(array_diff($new, $old));
            $lines[] = "{$label} changed:" . ($removed ? "\n  − " . implode("\n  − ", $removed) : '') . ($added ? "\n  + " . implode("\n  + ", $added) : '');
        }
        if ($before['value'] !== $after['value']) {
            $cur = Setting::get('currency_symbol', '$');
            $lines[] = "Estimated value: {$cur}" . number_format($before['value'], 2) . " → {$cur}" . number_format($after['value'], 2);
        }
        if ($lines) {
            $lead->log('change', implode("\n", $lines));
        }
    }

    private function syncItems(Lead $lead, array $items): void
    {
        $lead->items()->delete();
        foreach (array_values($items) as $i => $item) {
            if (blank($item['description'] ?? null) && blank($item['room_type_id'] ?? null) && blank($item['room_id'] ?? null)) {
                continue;
            }
            $room = !empty($item['room_id']) ? Room::with('roomType')->find($item['room_id']) : null;
            $qty = (float) ($item['quantity'] ?? 1);
            $dur = (float) ($item['duration'] ?? 1);
            $price = (float) ($item['unit_price'] ?? 0);
            $description = $item['description'] ?? '';
            if (blank($description) && $room) {
                $description = $room->name . ($room->room_number ? " #{$room->room_number}" : '');
            } elseif (blank($description) && !empty($item['room_type_id'])) {
                $description = RoomType::find($item['room_type_id'])?->name ?? 'Room';
            }
            $lead->items()->create([
                'category'     => $item['category'],
                'room_type_id' => $item['category'] === 'room' ? ($room?->room_type_id ?? ($item['room_type_id'] ?? null) ?: null) : null,
                'room_id'      => $item['category'] === 'room' ? $room?->id : null,
                'description'  => $description,
                'quantity'     => $qty,
                'duration'     => $dur,
                'unit_price'   => $price,
                'amount'       => round($qty * $dur * $price, 2),
                'sort_order'   => $i,
            ]);
        }
        $lead->recalculateValue();
    }

    private function validated(Request $request, ?Lead $lead = null): array
    {
        $data = $request->validate([
            'contact_name'          => 'required|string|max:255',
            'position'              => 'nullable|string|max:255',
            'organization'          => 'nullable|string|max:255',
            'organization_type'     => ['nullable', Rule::in(array_keys(Lead::ORGANIZATION_TYPES))],
            'phone'                 => 'nullable|string|max:50|required_without:email',
            'alt_phone'             => 'nullable|string|max:50',
            'email'                 => 'nullable|email|max:255|required_without:phone',
            'address'               => 'nullable|string|max:255',
            'enquiry_type'          => ['required', Rule::in(array_keys(Lead::ENQUIRY_TYPES))],
            'source'                => ['required', Rule::in(array_keys(Lead::SOURCES))],
            'check_in'              => 'nullable|date',
            'check_out'             => 'nullable|date|after:check_in',
            'adults'                => 'nullable|integer|min:0',
            'children'              => 'nullable|integer|min:0',
            'needs_conference'      => 'nullable|boolean',
            'conference_pax'        => 'nullable|integer|min:1',
            'conference_days'       => 'nullable|integer|min:1',
            'conference_start_date' => 'nullable|date',
            'conference_start_time' => 'nullable|date_format:H:i',
            'conference_end_time'   => 'nullable|date_format:H:i',
            'seating_arrangement'   => ['nullable', Rule::in(array_keys(Lead::SEATING))],
            'conference_equipment'  => 'nullable|string|max:2000',
            'special_requirements'  => 'nullable|string|max:5000',
            'payment_mode'          => ['nullable', Rule::in(array_keys(Lead::PAYMENT_MODES))],
            'tax_exempt'            => 'nullable|boolean',
            'tax_exempt_document'   => 'nullable|string|max:255',
            'tax_document_received' => 'nullable|boolean',
            'status'                => ['nullable', Rule::in(array_keys(Lead::STATUSES))],
            'lost_reason'           => ['nullable', 'required_if:status,lost', Rule::in(array_keys(Lead::LOST_REASONS))],
            'priority'              => ['required', Rule::in(array_keys(Lead::PRIORITIES))],
            'assigned_to'           => 'nullable|exists:users,id',
            'expected_decision_date'=> 'nullable|date',
            'next_follow_up_at'     => 'nullable|date',
            'items'                 => 'nullable|array',
            'items.*.category'      => ['required_with:items', Rule::in(array_keys(LeadItem::CATEGORIES))],
            'items.*.room_type_id'  => 'nullable|exists:room_types,id',
            'items.*.room_id'       => 'nullable|exists:rooms,id',
            'items.*.description'   => 'nullable|string|max:255',
            'items.*.quantity'      => 'nullable|numeric|min:0',
            'items.*.duration'      => 'nullable|numeric|min:0',
            'items.*.unit_price'    => 'nullable|numeric|min:0',
        ], [
            'phone.required_without' => 'Enter at least a phone number or an email.',
            'email.required_without' => 'Enter at least a phone number or an email.',
        ]);

        foreach (['needs_conference', 'tax_exempt', 'tax_document_received'] as $bool) {
            $data[$bool] = $request->boolean($bool);
        }
        if (!$data['needs_conference']) {
            foreach (['conference_pax', 'conference_days', 'conference_start_date', 'conference_start_time', 'conference_end_time', 'seating_arrangement', 'conference_equipment'] as $f) {
                $data[$f] = null;
            }
        }
        if (!$data['tax_exempt']) {
            $data['tax_exempt_document'] = null;
            $data['tax_document_received'] = false;
        }
        if ($lead && $lead->next_follow_up_at?->ne($data['next_follow_up_at'] ?? null)) {
            $data['reminder_sent_at'] = null;
        }
        if (!$lead) {
            $data['status'] = $data['status'] ?? 'new';
        }

        return $data;
    }

    private function formData(Lead $lead): array
    {
        return [
            'lead'      => $lead,
            'roomTypes' => RoomType::orderBy('name')->get(),
            'rooms'     => Room::with('roomType')->orderBy('room_type_id')->orderBy('name')->get(),
            'users'     => User::orderBy('name')->get(['id', 'name']),
            'currency'  => Setting::get('currency_symbol', '$'),
            'roomRates' => \App\Models\Room::query()->selectRaw('room_type_id, MIN(price_per_night) as rate')->groupBy('room_type_id')->pluck('rate', 'room_type_id'),
        ];
    }
}
