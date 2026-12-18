<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Guest;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadActivityFile;
use App\Models\LeadItem;
use App\Models\LeadStatus;
use App\Models\Proforma;
use App\Models\RateType;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\User;
use App\Services\LeadBooking;
use App\Services\LeadFiles;
use App\Services\LeadAlertService;
use App\Services\LeadCompany;
use App\Services\LeadProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    public function __construct(private LeadAlertService $alerts) {}

    public function index(Request $request)
    {
        $me = auth()->user();
        $statusKeys = LeadStatus::book()->keys();
        $stages = array_values(array_intersect((array) $request->input('stage', []), $statusKeys));

        $spamTab = $request->status === 'spam';
        $query = Lead::visibleTo($me, $spamTab)->when($spamTab, fn ($q) => $q->spam())->with(['assignee', 'creator:id,name', 'booking:id,booking_reference', 'createdBookings:id,lead_id,booking_reference'])
            ->when($request->status === 'open', fn ($q) => $q->open())
            ->when($request->status === 'mine', fn ($q) => $q->open()->where('assigned_to', auth()->id()))
            ->when($request->status === 'attention', fn ($q) => $q->needsAttention())
            ->when($request->status === 'conference', fn ($q) => $q->open()->where('needs_conference', true))
            ->when($request->status && in_array($request->status, $statusKeys, true), fn ($q) => $q->where('status', $request->status))
            ->when($stages, fn ($q) => $q->whereIn('status', $stages))
            ->when($request->from, fn ($q, $v) => $q->where(fn ($q) => $q->whereDate('check_in', '>=', $v)->orWhereDate('conference_start_date', '>=', $v)))
            ->when($request->to, fn ($q, $v) => $q->where(fn ($q) => $q->whereDate('check_in', '<=', $v)->orWhereDate('conference_start_date', '<=', $v)))
            ->when($request->source, fn ($q, $v) => $q->where('source', $v))
            ->when($request->priority, fn ($q, $v) => $q->where('priority', $v))
            ->when($request->assigned, fn ($q, $v) => $v === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', $v))
            ->when($request->search, function ($q, $s) {
                $q->where(function ($q) use ($s) {
                    $q->where('contact_name', 'like', "%$s%")
                        ->orWhere('organization', 'like', "%$s%")
                        ->orWhere('reference', 'like', "%$s%");
                    \App\Support\Contact::orWhereEmail($q, 'email', $s);
                    \App\Support\Contact::orWherePhone($q, 'phone', $s);
                });
            });

        $view = $request->get('view', 'list') === 'board' && !$spamTab ? 'board' : 'list';

        $query->withSum(['items as room_qty' => fn ($q) => $q->where('category', 'room')], 'quantity');

        if ($view === 'board') {
            $leads = $query->with('items')->orderByRaw("FIELD(priority,'hot','warm','cold')")->latest()->limit(500)->get()->groupBy('status');
        } else {
            $leads = $query
                ->orderByRaw('next_follow_up_at IS NULL, next_follow_up_at')->latest()->paginate(25)->withQueryString();
        }

        $closedThisMonth = Lead::visibleTo($me)->whereIn('status', ['won', 'lost'])->where('closed_at', '>=', now()->startOfMonth());
        $wonThisMonth = (clone $closedThisMonth)->where('status', 'won');
        $closedCount = $closedThisMonth->count();
        $wonLastMonth = Lead::visibleTo($me)->where('status', 'won')
            ->whereBetween('closed_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->startOfMonth()])
            ->sum('estimated_value');

        $stats = [
            'lost_count'  => $closedCount - $wonThisMonth->count(),
            'won_last_value' => (float) $wonLastMonth,
            'open'        => Lead::visibleTo($me)->open()->count(),
            'attention'   => Lead::visibleTo($me)->needsAttention()->count(),
            'pipeline'    => Lead::visibleTo($me)->open()->sum('estimated_value'),
            'weighted'    => Lead::visibleTo($me)->open()->get(['status', 'estimated_value'])->sum->weighted_value,
            'won_count'   => $wonThisMonth->count(),
            'won_value'   => $wonThisMonth->sum('estimated_value'),
            'win_rate'    => $closedCount ? round($wonThisMonth->count() / $closedCount * 100) : null,
            'new_week'    => Lead::visibleTo($me)->where('created_at', '>=', now()->subDays(7))->count(),
        ];

        $counts = [
            'open'       => $stats['open'],
            'mine'       => Lead::visibleTo($me)->open()->where('assigned_to', auth()->id())->count(),
            'attention'  => $stats['attention'],
            'conference' => Lead::visibleTo($me)->open()->where('needs_conference', true)->count(),
            'won'        => Lead::visibleTo($me)->where('status', 'won')->count(),
            'lost'       => Lead::visibleTo($me)->where('status', 'lost')->count(),
            'all'        => Lead::visibleTo($me)->count(),
            'spam'       => Lead::visibleTo($me, true)->spam()->count(),
        ];

        return view('admin.leads.index', [
            'invoicedIds' => Lead::invoicedIds(collect($leads instanceof \Illuminate\Support\Collection ? $leads->flatten(1) : $leads->items())->pluck('id')->all()),
            'leads'    => $leads,
            'view'     => $view,
            'stats'    => $stats,
            'counts'   => $counts,
            'stages'   => $stages,
            'users'    => User::orderBy('name')->get(['id', 'name']),
            'seesAll'  => $me->hasPermission('leads', 'view_all'),
            'currency' => Setting::get('currency_symbol', '$'),
        ]);
    }

    public function create(Request $request)
    {
        $lead = new Lead([
            'source'       => 'phone',
            'enquiry_type' => 'rooms',
            'enquiry_types' => ['rooms'],
            'priority'     => 'warm',
            'status'       => LeadStatus::book()->entryKey(),
            'assigned_to'  => auth()->id(),
            'next_follow_up_at' => now()->addDay()->setTime(10, 0),
            'first_contact_at'  => now(),
        ]);

        // "New lead" on a company's account page: start from that company's name and billing contact.
        if ($request->filled('company') && ($company = Company::find($request->integer('company')))) {
            $lead->fill([
                'company_id' => $company->id, 'organization' => $company->name, 'organization_type' => $company->organization_type, 'contact_name' => $company->contact_name,
                'email' => $company->email, 'phone' => $company->phone, 'address' => $company->address, 'tax_number' => $company->tax_number,
            ]);
        }

        return view('admin.leads.create', $this->formData($lead));
    }

    /** "Create company from this lead" on the lead page: a company from the organization text and contact, and the link. */
    public function createCompany(Request $request, Lead $lead)
    {
        abort_unless($request->user()->canRoute('admin.companies.store'), 403, 'You cannot add companies.');

        $result = app(LeadCompany::class)->createFromLead($lead, $request->user()->id);
        if (!$result) {
            return back()->with('error', trim((string) $lead->organization) === ''
                ? 'Enter the organization first: the company is made from it.'
                : 'Two companies answer to this name. Pick the right one in the Organization field.');
        }
        [$company, $created] = $result;

        return back()->with('success', $created ? "Company {$company->name} created and linked." : "Linked to the company {$company->name}.");
    }

    /** Tick "Also add as a company" on the lead form: make and link the company once the lead is saved. */
    private function maybeCreateCompany(Request $request, Lead $lead): void
    {
        if (!$request->boolean('create_company') || $lead->company_id || trim((string) $lead->organization) === ''
            || !$request->user()->canRoute('admin.companies.store')) {
            return;
        }
        app(LeadCompany::class)->createFromLead($lead, $request->user()->id);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        // A new lead has no documents yet, so a tax-exempt one can't start as Confirmed.
        if (($data['status'] ?? null) === 'won' && !empty($data['tax_exempt'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => 'A ' . \App\Models\Setting::vatLabel() . ' exempt lead can\'t be confirmed yet: save it, upload the exemption document in its Documents tab, then mark it Confirmed.']);
        }

        $booked = collect();
        $lead = DB::transaction(function () use ($data, $request, &$booked) {
            $lead = Lead::create(Arr::except($data, ['items']) + ['created_by' => auth()->id()]);
            $this->maybeCreateCompany($request, $lead);
            $this->syncItems($lead, $data['items'] ?? []);
            $rooms = $lead->items()->where('category', 'room')->get();
            $lead->log('system', 'Enquiry recorded (' . (Lead::SOURCES[$lead->source] ?? $lead->source) . ')'
                . ($rooms->isNotEmpty() ? "\nRooms requested: " . $rooms->map->summary->join('; ') : ''));
            if ($request->filled('initial_note')) {
                $lead->log('note', $request->initial_note);
            }
            if ($lead->status === 'won' && $request->boolean('create_booking')) {
                $booked = app(LeadBooking::class)->create($lead);
            }
            return $lead;
        });

        $this->alerts->newLead($lead->load('assignee'));

        return redirect()->route('admin.leads.show', $lead)->with('success', "Lead {$lead->reference} created." . $this->bookedMessage($booked));
    }

    public function show(Lead $lead)
    {
        // The page itself needs only this much. The timeline, sent emails, stays and website journey are loaded by their own
        // tabs the first time they are opened (tabActivity / tabStays / tabJourney), so they are not queried here.
        $lead->load(['items.roomType', 'items.room', 'proformas', 'assignee', 'creator', 'guest', 'booking', 'visitorSession']);
        if ($lead->status === 'lost') {
            // "Lost at <stage>" comes from the status entries only, never the whole timeline.
            $lead->setRelation('activities', $lead->activities()->where('type', 'status')->get());
        }

        $mailer = app(\App\Services\LeadMailer::class);
        $user = auth()->user();

        return view('admin.leads.show', [
            'lead'     => $lead,
            'rooms'    => Room::with('roomType:id,name')->orderBy('name')->get(['id', 'name', 'room_number', 'room_type_id', 'price_per_night', 'price_includes_vat', 'is_active']),
            'mailAccounts'   => $mailer->accountsFor($user),
            'mailAccount'    => $mailer->resolveAccount($user, null),
            'emailTemplates' => $mailer->templateOptions($lead, $user),
            'attachableDocs' => $docs = $mailer->attachableDocs($lead, $user),
            'docMessages'    => $mailer->documentMessages($lead, $user, $docs),
            'replySubject'   => fn ($activity = null) => $mailer->suggestedSubject($lead, $activity),
            'replyable'      => fn ($activity) => $mailer->replyable($activity),
            // The customer's first message (a website enquiry's text, or the first note): one row, not the timeline.
            'enquiryNote'   => $lead->activities()->where('type', 'note')->with('user:id,name')->orderBy('created_at')->orderBy('id')->first(),
            'activityCount' => $lead->activities()->count(),
            'staysCount'    => $lead->relatedBookings()->count(),
            'currency' => Setting::get('currency_symbol', '$'),
            'users'    => User::orderBy('name')->get(['id', 'name']),
            'defaults' => [
                'service_charge_rate' => Setting::get('service_charge_rate', 0),
                'tax_rate'            => Setting::get('tax_rate', 10),
                'terms'               => Setting::get('proforma_terms', "1. This is a proforma invoice and not a tax invoice.\n2. Rates are subject to availability at the time of confirmation.\n3. 50% advance payment is required to confirm the reservation."),
            ],
        ]);
    }

    /** Activity tab, loaded the first time it is opened: the composer and the timeline. Same lead visibility rules as show(). */
    public function tabActivity(Lead $lead)
    {
        $lead->load(['activities.user', 'activities.files']);
        $mailer = app(\App\Services\LeadMailer::class);

        return response(view('admin.leads.tabs.activity', [
            'lead'         => $lead,
            'replySubject' => fn ($activity = null) => $mailer->suggestedSubject($lead, $activity),
            'replyable'    => fn ($activity) => $mailer->replyable($activity),
        ])->render());
    }

    /** Stays and reviews tab, loaded on demand. */
    public function tabStays(Lead $lead)
    {
        return response(view('admin.leads.tabs.stays', [
            'lead'  => $lead,
            'stays' => $lead->relatedBookings()->with(['room', 'review'])->latest('check_in')->limit(10)->get(),
        ])->render());
    }

    /** Website journey tab, loaded on demand. */
    public function tabJourney(Lead $lead)
    {
        $lead->load('visitorSession.pageViews');
        abort_unless($lead->visitorSession, 404);

        return response(view('admin.leads.tabs.journey', ['lead' => $lead, 'vs' => $lead->visitorSession])->render());
    }

    public function edit(Lead $lead)
    {
        $lead->load('items');
        return view('admin.leads.edit', $this->formData($lead));
    }

    public function update(Request $request, Lead $lead)
    {
        $booked = $this->save($request, $lead);

        return redirect()->route('admin.leads.show', $lead)->with('success', 'Lead updated.' . $this->bookedMessage($booked));
    }

    /** Checkbox fields per lead-page section (absent from the request when unticked). */
    private const SECTION_BOOLEANS = [
        'enquiry'    => ['tax_exempt', 'tax_document_received'],
        'conference' => ['needs_conference'],
    ];

    /**
     * Save one section edited in place on the lead page. The posted fields are laid over the lead's
     * current values, then validated and saved exactly like the full edit form.
     */
    public function quickUpdate(Request $request, Lead $lead)
    {
        $section = (string) $request->input('_section');
        $posted = $request->except(['_token', '_method', '_section']);
        foreach (self::SECTION_BOOLEANS[$section] ?? [] as $b) {
            $posted[$b] = $request->boolean($b) ? 1 : 0;
        }
        if ($section === 'rates') {
            $posted['items'] = array_values($posted['items'] ?? []);
        }

        $request->attributes->set('lead_section', $section);
        $request->replace(array_merge($this->currentInput($lead->load('items')), $posted));
        $this->save($request, $lead);

        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : redirect()->to(route('admin.leads.show', $lead) . '#overview')->with('success', 'Saved.');
    }

    private function save(Request $request, Lead $lead): \Illuminate\Support\Collection
    {
        $data = $this->validated($request, $lead);
        $oldStatus = $lead->status;
        $before = $this->snapshot($lead->load('items'));

        // A requirement version that has a proforma is locked: its lines can't change any more.
        $locked = $lead->exists && $lead->requirementsLockedFor($request->user());
        if ($locked && $request->has('items') && $this->itemsChanged($lead, $data['items'] ?? [])) {
            $pf = $lead->proformas()->where('requirement_version', $lead->requirement_version)->latest('id')->value('number');
            throw \Illuminate\Validation\ValidationException::withMessages([
                'items' => "These requirements are locked by proforma {$pf}. Start a new requirement version to change them.",
            ]);
        }

        return DB::transaction(function () use ($request, $lead, $data, $locked, $before, $oldStatus) {
            $lead->update(Arr::except($data, ['items', 'status']));
            $this->maybeCreateCompany($request, $lead);
            if (!$locked) {
                $this->syncItems($lead, $data['items'] ?? []);
            }

            $this->logChanges($lead, $before, $this->snapshot($lead->fresh()->load('items')));

            $booked = collect();
            if (($data['status'] ?? null) === 'won' && $request->boolean('create_booking')) {
                $booked = app(LeadBooking::class)->create($lead);
            }
            if (($data['status'] ?? $oldStatus) !== $oldStatus) {
                $this->changeStatus($lead, $data['status'], $data['lost_reason'] ?? null);
            }

            return $booked;
        });
    }

    /** The lead as edit-form input (so a partial save keeps everything else as it is). */
    private function currentInput(Lead $lead): array
    {
        $date = fn ($d, $f = 'Y-m-d') => $d?->format($f);
        return [
            'contact_name' => $lead->contact_name, 'position' => $lead->position, 'organization' => $lead->organization,
            'company_id' => $lead->company_id,
            'organization_type' => $lead->organization_type, 'phone' => $lead->phone, 'alt_phone' => $lead->alt_phone,
            'email' => $lead->email, 'address' => $lead->address, 'first_contact_at' => $date($lead->first_contact_at, 'Y-m-d H:i:s'),
            'enquiry_types' => $lead->enquiryKeys(), 'source' => $lead->source,
            'check_in' => $date($lead->check_in), 'check_out' => $date($lead->check_out),
            'adults' => $lead->adults, 'children' => $lead->children,
            'needs_conference' => $lead->needs_conference ? 1 : 0, 'conference_pax' => $lead->conference_pax,
            'conference_days' => $lead->conference_days, 'conference_start_date' => $date($lead->conference_start_date),
            'conference_start_time' => $lead->conference_start_time ? substr($lead->conference_start_time, 0, 5) : null,
            'conference_end_time' => $lead->conference_end_time ? substr($lead->conference_end_time, 0, 5) : null,
            'seating_arrangement' => $lead->seating_arrangement, 'conference_equipment' => $lead->conference_equipment,
            'special_requirements' => $lead->special_requirements, 'payment_mode' => $lead->payment_mode,
            'tax_exempt' => $lead->tax_exempt ? 1 : 0, 'tax_exempt_document' => $lead->tax_exempt_document, 'tax_number' => $lead->tax_number,
            'tax_document_received' => $lead->tax_document_received ? 1 : 0,
            'status' => $lead->status, 'lost_reason' => $lead->lost_reason, 'priority' => $lead->priority,
            'assigned_to' => $lead->assigned_to, 'expected_decision_date' => $date($lead->expected_decision_date),
            'next_follow_up_at' => $date($lead->next_follow_up_at, 'Y-m-d H:i:s'),
            'items' => $lead->items->map(fn ($i) => [
                'category' => $i->category, 'room_type_id' => $i->room_type_id, 'room_id' => $i->room_id,
                'description' => $i->description, 'quantity' => $i->quantity, 'duration' => $i->duration, 'unit_price' => $i->unit_price,
                'check_in' => $date($i->check_in), 'check_out' => $date($i->check_out),
            ])->all(),
        ];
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
            'status'      => ['required', Rule::in(LeadStatus::book()->keys())],
            'lost_reason' => ['nullable', 'required_if:status,lost', Rule::in(array_keys(Lead::LOST_REASONS))],
            'note'        => 'nullable|string|max:2000',
            'create_booking' => 'nullable|boolean',
            'check_in'    => 'nullable|date|required_with:check_out',
            'check_out'   => 'nullable|date|after:check_in|required_with:check_in',
        ]);

        // Winning with "create booking" is all or nothing: if a room isn't available the stage stays put.
        $bookings = DB::transaction(function () use ($request, $data, $lead) {
            $bookings = collect();
            if ($data['status'] === 'won' && $request->boolean('create_booking')) {
                if (!empty($data['check_in'])) {
                    $before = $this->snapshot($lead->load('items'));
                    $lead->update(Arr::only($data, ['check_in', 'check_out']));
                    $this->logChanges($lead, $before, $this->snapshot($lead));
                }
                $bookings = app(LeadBooking::class)->create($lead);
            }
            if ($data['status'] !== $lead->status) {
                $this->changeStatus($lead, $data['status'], $data['lost_reason'] ?? null, $data['note'] ?? null);
            }
            return $bookings;
        });

        $message = "Status changed to {$lead->status_label}." . $this->bookedMessage($bookings);
        if ($request->expectsJson()) {
            session()->flash('success', $message);
            return response()->json(['ok' => true, 'status' => $lead->status, 'label' => $lead->status_label, 'message' => $message]);
        }
        return back()->with('success', $message);
    }

    private function bookedMessage(\Illuminate\Support\Collection $bookings): string
    {
        return $bookings->isEmpty() ? '' : ' Booking ' . $bookings->pluck('booking_reference')->join(', ') . ' created.';
    }

    public function addActivity(Request $request, Lead $lead, LeadFiles $leadFiles)
    {
        $data = $request->validate([
            'type'              => ['required', Rule::in(LeadActivity::LOGGABLE)],
            'body'              => 'nullable|string|max:5000',
            'next_follow_up_at' => 'nullable|date',
            'clear_follow_up'   => 'nullable|boolean',
            'files'             => 'nullable|array|max:' . LeadFiles::MAX_FILES,
            'files.*'           => 'file|mimes:' . LeadFiles::MIMES . '|max:' . LeadFiles::MAX_KB,
        ], [
            'files.max'     => 'Attach up to ' . LeadFiles::MAX_FILES . ' files at a time.',
            'files.*.mimes' => 'Files must be photos (JPG, PNG, WebP, HEIC) or PDFs.',
            'files.*.max'   => 'Each file can be up to ' . (LeadFiles::MAX_KB / 1024) . ' MB.',
            'files.*.file'  => 'One of the files could not be uploaded. Please try again.',
        ]);
        $uploads = array_values(array_filter($request->file('files', []) ?? []));
        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '' && !$uploads) {
            return back()->withInput()->withErrors(['body' => 'Write what happened, or attach a file.']);
        }

        // Upload first: if Cloudinary refuses, nothing is logged and what was typed stays in the box.
        $stored = [];
        try {
            foreach ($uploads as $f) {
                $stored[] = $leadFiles->store($f);
            }
        } catch (\Throwable $e) {
            report($e);
            $leadFiles->forget($stored);

            return back()->withInput()->with('error', "A file couldn't be saved to storage ({$e->getMessage()}). Nothing was logged; please try again.");
        }
        try {
            DB::transaction(function () use ($lead, $data, $body, $stored, $request) {
                $activity = $lead->log($data['type'], $body !== '' ? $body : null);
                foreach ($stored as $s) {
                    $activity->files()->create($s + ['uploaded_by' => $request->user()->id]);
                }
            });
        } catch (\Throwable $e) {
            $leadFiles->forget($stored);
            throw $e;
        }

        $updates = [];
        if ($data['type'] !== 'note') {
            $updates['last_contacted_at'] = now();
            LeadProgress::fire($lead, 'contact_made'); // New → Contacted unless Settings → Statuses says otherwise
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

        return back()->with('success', $stored ? 'Activity logged with ' . count($stored) . ($stored && count($stored) === 1 ? ' file.' : ' files.') : 'Activity logged.');
    }

    /** Open a file attached to an activity: a 5-minute signed link to the private Cloudinary asset. */
    public function activityFile(Lead $lead, LeadActivityFile $file, LeadFiles $leadFiles)
    {
        abort_unless($file->activity && (int) $file->activity->lead_id === (int) $lead->id, 404);

        return redirect()->away($leadFiles->signedUrl($file));
    }

    /** Change the owner. Route needs the "Assign to staff" permission (leads.assign). */
    public function assign(Request $request, Lead $lead)
    {
        $data = $request->validate(['assigned_to' => 'nullable|exists:users,id']);
        $lead->update($data);
        $lead->log('system', 'Assigned to ' . ($lead->fresh('assignee')->assignee?->name ?? 'nobody'));
        return back()->with('success', 'Lead assigned.');
    }

    /** Take an unassigned lead for yourself — allowed to anyone who can see leads. */
    public function claim(Request $request, Lead $lead)
    {
        $user = $request->user();
        if (!$lead->canBeClaimedBy($user)) {
            return back()->with('error', 'This lead is already assigned to ' . ($lead->assignee->name ?? 'someone') . '.');
        }
        $lead->update(['assigned_to' => $user->id]);
        $lead->log('system', $user->name . ' took this lead');
        return $request->expectsJson()
            ? response()->json(['ok' => true])
            : back()->with('success', 'Lead assigned to you.');
    }

    // ── Spam ────────────────────────────────────────────────────

    /** File a lead as spam: out of the pipeline, counts, reports and reminders, but kept in the Spam tab. */
    public function markSpam(Request $request, Lead $lead)
    {
        if ($blocker = $lead->spamBlocker()) {
            return back()->with('error', $blocker);
        }
        if ($lead->isSpam()) {
            return back();
        }
        $user = $request->user();
        $lead->markSpam('Marked as spam by ' . $user->name . '.', $user->id);
        $lead->log('system', $user->name . ' marked this lead as spam.');
        return redirect()->route('admin.leads.index', ['restore' => 1])->with('success', "Lead {$lead->reference} moved to Spam.");
    }

    public function notSpam(Request $request, Lead $lead)
    {
        if (!$lead->isSpam()) {
            return back();
        }
        $lead->restoreFromSpam();
        $lead->update(['next_follow_up_at' => $lead->next_follow_up_at ?? now()->addHours(4)]);
        $lead->log('system', $request->user()->name . ' restored this lead: not spam.');
        return back()->with('success', "Lead {$lead->reference} restored to the pipeline.");
    }

    /** Delete every lead in the Spam tab the user can see (soft delete, like any lead). */
    public function purgeSpam(Request $request)
    {
        $n = 0;
        Lead::visibleTo($request->user(), true)->spam()->get()->each(function (Lead $lead) use (&$n) {
            $lead->delete();
            $n++;
        });
        return redirect()->route('admin.leads.index', ['restore' => 1])->with('success', $n . ' spam ' . \Illuminate\Support\Str::plural('lead', $n) . ' deleted.');
    }

    // ── Proforma invoices ───────────────────────────────────────

    /**
     * Start a new requirement version: the current lines (locked by a proforma) are kept as the
     * starting point and become editable; the proformas keep the old version's exact lines.
     * A quote being amended after it was sent means the deal is in negotiation.
     */
    public function amendRequirements(Request $request, Lead $lead)
    {
        $back = route('admin.leads.show', $lead) . '#' . ($request->input('_tab') === 'quote' ? 'quote' : 'overview');
        $lead->load('proformas');
        if (!$lead->requirementsLocked()) {
            return redirect()->to($back)->with('success', 'These requirements are not locked yet: edit them directly.');
        }

        $from = $lead->requirement_version;
        $quotedIn = $lead->currentProformas()->pluck('number')->join(', ');
        $lead->forceFill(['requirement_version' => $from + 1])->save();
        $lead->log('proforma', "Started requirement version " . ($from + 1) . " (copied from version {$from}, quoted in {$quotedIn}) to amend the quote");

        LeadProgress::fire($lead, 'quote_amended'); // Proforma Sent → Negotiation unless Settings → Statuses says otherwise

        return redirect()->to($back)->with('success', 'Requirement version ' . ($from + 1) . ' started from version ' . $from . '. Change it, then generate a new proforma.');
    }

    /** Whether posted item lines differ from the lead's current ones (ignoring blank rows). */
    private function itemsChanged(Lead $lead, array $posted): bool
    {
        $norm = fn ($rows) => collect($rows)
            ->filter(fn ($i) => !(blank($i['description'] ?? null) && blank($i['room_type_id'] ?? null) && blank($i['room_id'] ?? null)))
            ->map(fn ($i) => [
                (string) ($i['category'] ?? ''),
                ($i['category'] ?? '') === 'room' ? (int) ($i['room_id'] ?? 0) : 0,
                trim((string) ($i['description'] ?? '')),
                round((float) ($i['quantity'] ?? 1), 2),
                round((float) ($i['duration'] ?? 1), 2),
                round((float) ($i['unit_price'] ?? 0), 2),
                ($i['category'] ?? '') === 'room' ? substr((string) ($i['check_in'] ?? ''), 0, 10) : '',
                ($i['category'] ?? '') === 'room' ? substr((string) ($i['check_out'] ?? ''), 0, 10) : '',
            ])->values()->all();

        $current = $lead->items->map(fn ($i) => [
            'category' => $i->category, 'room_id' => $i->room_id, 'room_type_id' => $i->room_type_id, 'description' => $i->description,
            'quantity' => $i->quantity, 'duration' => $i->duration, 'unit_price' => $i->unit_price,
            'check_in' => $i->check_in?->toDateString(), 'check_out' => $i->check_out?->toDateString(),
        ])->all();

        return $norm($posted) !== $norm($current);
    }

    public function storeProforma(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'issue_date'          => 'required|date',
            'valid_until'         => 'nullable|date|after_or_equal:issue_date',
            'rate_type_id'        => 'nullable|integer|exists:rate_types,id',
            'discount'            => 'nullable|numeric|min:0',
            'service_charge_rate' => 'nullable|numeric|min:0|max:100',
            'tax_rate'            => 'nullable|numeric|min:0|max:100',
            'notes'               => 'nullable|string|max:3000',
            'terms'               => 'nullable|string|max:5000',
        ]);

        if ($lead->requirementsLockedFor($request->user())) {
            return back()->withErrors(['proforma' => 'These requirements already have a proforma. Start a new requirement version before generating another one.']);
        }

        if ($why = $lead->taxDocumentBlocker()) {
            return back()->withErrors(['proforma' => $why]);
        }

        $lead->load('items.roomType');
        if ($lead->items->isEmpty()) {
            return back()->withErrors(['proforma' => 'Add at least one room / hall / food item to the lead before issuing a proforma.']);
        }

        $items = $lead->proformaLines();

        $taxRate = $lead->tax_exempt ? 0.0 : (float) ($data['tax_rate'] ?? 0);
        // Tax-exempt clients still get VAT taken out of VAT-inclusive room prices.
        $inclusiveRate = $lead->tax_exempt ? (float) Setting::get('tax_rate', 10) : $taxRate;
        $discount = (float) ($data['discount'] ?? 0);
        // A rate type with a percentage sets the discount to that share of the lines (the typed amount is not used then).
        $rate = !empty($data['rate_type_id']) ? RateType::find($data['rate_type_id']) : null;
        if ($rate && (float) $rate->discount_percent > 0) {
            $discount = round(Proforma::calculate($items, 0, 0, $taxRate, $lead->tax_exempt, $inclusiveRate)['subtotal'] * (float) $rate->discount_percent / 100, 2);
        }
        $totals = Proforma::calculate($items, $discount, (float) ($data['service_charge_rate'] ?? 0), $taxRate, $lead->tax_exempt, $inclusiveRate);
        $items = $totals['items'];
        unset($totals['items']);

        $proforma = $lead->proformas()->create(array_merge($totals, [
            'requirement_version' => $lead->requirement_version,
            'rate_type_id'        => $rate?->id,
            'rate_type_name'      => $rate?->name,
            'rate_type_percent'   => $rate ? (float) $rate->discount_percent : null,
            'issue_date'          => $data['issue_date'],
            'valid_until'         => $data['valid_until'] ?? null,
            'items'               => $items,
            'service_charge_rate' => $data['service_charge_rate'] ?? 0,
            'tax_rate'            => $taxRate,
            'tax_label'           => Setting::vatLabel(),
            'tax_exempt'          => $lead->tax_exempt,
            'notes'               => $data['notes'] ?? null,
            'terms'               => $data['terms'] ?? null,
            'created_by'          => auth()->id(),
        ]));

        $lead->log('proforma', "Proforma {$proforma->number} issued for " . Setting::get('currency_symbol', '$') . number_format($proforma->total, 2) . ($rate ? ' at ' . $rate->label() : ''), ['proforma_id' => $proforma->id]);

        LeadProgress::fire($lead, 'proforma_issued'); // New / Contacted → Proforma Sent unless Settings → Statuses says otherwise

        // "Email it after generating": back to the lead page with the email window open, PDF attached.
        if ($request->boolean('email_after') && $lead->email && $request->user()->canRoute('admin.leads.emails.store')) {
            return redirect()->to(route('admin.leads.show', $lead) . '#quote')->with('open_email', "proforma:{$proforma->id}");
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
            'hotel'    => Setting::hotelProfile(),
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
        // An invoiced lead: while open it can only be marked Confirmed or Lost; once closed its stage is locked.
        if ($status !== $lead->status && ($numbers = $lead->invoiceNumbers())->isNotEmpty()
            && !in_array($status, $lead->invoicedStatusChoices(), true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'status' => 'This lead is invoiced (' . $numbers->join(', ') . '), so '
                    . ($lead->invoicedStatusChoices() ? 'it can only be marked Confirmed or Lost.' : 'its status is locked.')
                    . ' Delete the invoice to change it.',
            ]);
        }
        // A tax-exempt lead can't be won before its exemption document is uploaded.
        if ($status === 'won' && $status !== $lead->status && ($why = $lead->taxDocumentBlocker())) {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => $why]);
        }
        $from = $lead->status_label;
        $fromKey = $lead->status;
        $updates = ['status' => $status];

        if (in_array($status, ['won', 'lost'], true)) {
            $updates['closed_at'] = now();
            $updates['next_follow_up_at'] = null;
            $updates['lost_reason'] = $status === 'lost' ? $lostReason : null;
        } else {
            $updates['closed_at'] = null;
            $updates['lost_reason'] = null;
        }

        // Confirmed leads become guests in the CRM
        if ($status === 'won' && !$lead->guest_id && $lead->email) {
            $parts = preg_split('/\s+/', trim($lead->contact_name), 2);
            $guest = Guest::firstOrCreate(['email' => $lead->email], [
                'first_name' => $parts[0] ?? $lead->contact_name,
                'last_name'  => $parts[1] ?? '',
                'phone'      => $lead->phone,
                'internal_notes' => trim(($lead->position ? $lead->position . ', ' : '') . ($lead->organization ?? '')) ?: null,
                'source'     => 'staff',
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
        $lead->log('status', $body, ['from' => $fromKey, 'to' => $status]);

        if (in_array($status, ['won', 'lost'], true)) {
            $this->alerts->closed($lead->load('assignee'));
        }
    }

    /** Fields whose changes are written to the lead timeline, with display labels. */
    private const TRACKED = [
        'contact_name' => 'Name', 'position' => 'Position', 'organization' => 'Institution', 'phone' => 'Phone',
        'email' => 'Email', 'first_contact_at' => 'First contact', 'enquiry_types' => 'Enquiry for', 'check_in' => 'Check-in', 'check_out' => 'Check-out',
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
            $fields[$f] = $this->display($f, $f === 'enquiry_types' ? $lead->enquiryKeys() : $lead->$f);
        }
        $items = [];
        foreach ($lead->items as $i) {
            $items[$i->category][] = $i->summary;
        }
        return ['fields' => $fields, 'items' => $items, 'value' => (float) $lead->estimated_value];
    }

    private function display(string $field, $v): string
    {
        if ($v === null || $v === '' || $v === []) return '—';
        if (is_bool($v)) return $v ? 'Yes' : 'No';
        if ($field === 'enquiry_types') return collect($v)->map(fn ($k) => Lead::ENQUIRY_SERVICES[$k] ?? $k)->join(' + ');
        if ($v instanceof \Carbon\CarbonInterface) {
            return in_array($field, ['next_follow_up_at', 'first_contact_at'], true) ? $v->format('d M Y H:i') : $v->format('d M Y');
        }
        return match ($field) {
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
            // A room's own stay sets its nights.
            $own = $item['category'] === 'room' && !empty($item['check_in']) && !empty($item['check_out']);
            if ($own) {
                $dur = (float) Carbon::parse($item['check_in'])->diffInDays(Carbon::parse($item['check_out']));
            }
            $description = $item['description'] ?? '';
            if (blank($description) && $room) {
                $description = $room->name;
            } elseif (blank($description) && !empty($item['room_type_id'])) {
                $description = RoomType::find($item['room_type_id'])?->name ?? 'Room';
            }
            $lead->items()->create([
                'category'     => $item['category'],
                'room_type_id' => $item['category'] === 'room' ? ($room?->room_type_id ?? ($item['room_type_id'] ?? null) ?: null) : null,
                'room_id'      => $item['category'] === 'room' ? $room?->id : null,
                'description'  => $description,
                'check_in'     => $own ? $item['check_in'] : null,
                'check_out'    => $own ? $item['check_out'] : null,
                'quantity'     => $qty,
                'duration'     => $dur,
                'unit_price'   => $price,
                'price_includes_vat' => $item['category'] === 'room' && $room ? (bool) $room->price_includes_vat : false,
                'amount'       => round($qty * $dur * $price, 2),
                'sort_order'   => $i,
            ]);
        }
        $lead->recalculateValue();
    }

    private function validated(Request $request, ?Lead $lead = null): array
    {
        // Hidden contact details (no "See emails & phone numbers"): blank keeps the stored value.
        \App\Support\Contact::keep($request, $lead, ['email', 'phone', 'alt_phone']);

        // What they ask for: the ticked list (`enquiry_types[]`). Older callers post one `enquiry_type`, which stands for its services.
        $types = array_values(array_filter((array) $request->input('enquiry_types', []), fn ($t) => filled($t)));
        if (!$types && $request->filled('enquiry_type')) {
            $types = Lead::expandEnquiry((string) $request->input('enquiry_type'));
        }
        $request->merge(['enquiry_types' => $types]);

        // Room enquiries need stay dates: asked on the new / edit form and the Enquiry card, not when
        // another card is saved (older and website leads may not have them yet).
        $dates = in_array('rooms', $types, true)
            && in_array($request->attributes->get('lead_section'), [null, 'enquiry'], true) ? 'required' : 'nullable';

        $data = $request->validate([
            'contact_name'          => 'required|string|max:255',
            'position'              => 'nullable|string|max:255',
            'organization'          => 'nullable|string|max:255',
            'company_id'            => 'nullable|integer',
            'organization_type'     => ['nullable', Rule::in(array_keys(Lead::ORGANIZATION_TYPES))],
            'phone'                 => 'nullable|string|max:50|required_without:email',
            'alt_phone'             => 'nullable|string|max:50',
            'email'                 => 'nullable|email|max:255|required_without:phone',
            'address'               => 'nullable|string|max:255',
            'first_contact_at'      => 'nullable|date|before_or_equal:now',
            'enquiry_types'         => ['required', 'array', 'min:1'],
            'enquiry_types.*'       => ['string', Rule::in(array_keys(Lead::ENQUIRY_SERVICES))],
            'source'                => ['required', Rule::in(array_keys(Lead::SOURCES))],
            'check_in'              => "{$dates}|date",
            'check_out'             => "{$dates}|date|after:check_in",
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
            'tax_number'            => 'nullable|string|max:60',
            'tax_document_received' => 'nullable|boolean',
            'status'                => ['nullable', Rule::in(LeadStatus::book()->keys())],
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
            'items.*.check_in'      => 'nullable|date|required_with:items.*.check_out',
            'items.*.check_out'     => 'nullable|date|after:items.*.check_in|required_with:items.*.check_in',
        ], [
            'items.*.check_in.required_with'  => 'Give this room both dates, or neither.',
            'items.*.check_out.required_with' => 'Give this room both dates, or neither.',
            'items.*.check_out.after'         => 'A room\'s check-out must be after its check-in.',
            'first_contact_at.before_or_equal' => 'The first contact cannot be in the future.',
            'enquiry_types.required' => 'Tick at least one thing the client is asking for.',
            'enquiry_types.min'      => 'Tick at least one thing the client is asking for.',
            'phone.required_without' => 'Enter at least a phone number or an email.',
            'email.required_without' => 'Enter at least a phone number or an email.',
            'check_in.required'      => 'Enter the check-in date for a room enquiry.',
            'check_out.required'     => 'Enter the check-out date for a room enquiry.',
        ]);

        foreach (['needs_conference', 'tax_exempt'] as $bool) {
            $data[$bool] = $request->boolean($bool);
        }
        $data['enquiry_types'] = array_values(array_unique($data['enquiry_types']));
        $data['enquiry_type'] = Lead::primaryEnquiry($data['enquiry_types']);   // the single value older screens read

        // The company this organization is: the one picked (while the text still is its name), or the one company of that exact name.
        if (array_key_exists('organization', $data)) {
            $sameAsSaved = $lead && !empty($data['company_id']) && (int) $data['company_id'] === (int) $lead->company_id
                && trim((string) $data['organization']) === trim((string) $lead->organization); // untouched: keeps the link even if the company was renamed
            $company = $sameAsSaved ? null : app(LeadCompany::class)->resolve($data['organization'], $data['company_id'] ?? null);
            $data['company_id'] = $sameAsSaved ? $lead->company_id : $company?->id;
            // A lead that has just been linked to a company takes its organization type when it has none of its own (a copy, not a link).
            if ($company && (int) $company->id !== (int) $lead?->company_id && blank($data['organization_type'] ?? null) && filled($company->organization_type)) {
                $data['organization_type'] = $company->organization_type;
            }
        } else {
            unset($data['company_id']);
        }

        // Owner: only staff with "Assign to staff" may pick anyone. Others may take an
        // unassigned lead (or a new one) for themselves; otherwise the owner stays as it is.
        $user = auth()->user();
        if ($user && !$user->hasPermission('leads', 'assign')) {
            $wanted = isset($data['assigned_to']) ? (int) $data['assigned_to'] : null;
            $current = $lead?->assigned_to;
            $data['assigned_to'] = match (true) {
                !$lead                               => $wanted ? $user->id : null,
                !$current && $wanted === $user->id   => $user->id,
                default                              => $current,
            };
        }
        if (!$data['needs_conference']) {
            foreach (['conference_pax', 'conference_days', 'conference_start_date', 'conference_start_time', 'conference_end_time', 'seating_arrangement', 'conference_equipment'] as $f) {
                $data[$f] = null;
            }
        }
        if (!$data['tax_exempt']) {
            $data['tax_exempt_document'] = null;
            $data['tax_document_received'] = false;
        } else {
            // Only companies are tax exempt, not people: the organization is needed (its tax number is optional).
            $errs = [];
            if (trim((string) ($data['organization'] ?? '')) === '') {
                $errs['organization'] = 'Enter the organization: only companies can be tax exempt, not individuals.';
            }
            if ($errs) {
                throw \Illuminate\Validation\ValidationException::withMessages($errs);
            }
        }
        if ($lead && $lead->next_follow_up_at?->ne($data['next_follow_up_at'] ?? null)) {
            $data['reminder_sent_at'] = null;
        }
        // Never blanked: a new lead gets the moment it is entered (Lead::booted), an existing one keeps what it had.
        if (blank($data['first_contact_at'] ?? null)) {
            unset($data['first_contact_at']);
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
