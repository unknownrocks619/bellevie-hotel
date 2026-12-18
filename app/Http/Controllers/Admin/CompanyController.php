<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Setting;
use App\Services\CompanyLifecycle;
use App\Services\CompanyTimeline;
use App\Services\Sheet\CompanyStatements;
use App\Support\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** System → Companies: client companies bookings are billed to, their invoice type and collation schedule. */
class CompanyController extends Controller
{
    public function index(Request $request)
    {
        $type = $request->query('type');
        $companies = Company::query()
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('legal_name', 'like', "%$s%")->orWhere('tax_number', 'like', "%$s%")))
            ->when(isset(Company::INVOICE_TYPES[$type]), fn ($q) => $q->where('invoice_type', $type))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->when($request->query('status') !== 'all', fn ($q2) => $q2->where('is_active', true)))
            ->withCount(['bookings as month_bookings' => fn ($q) => $q->whereBetween('check_in', [today()->startOfMonth(), today()->endOfMonth()])])
            ->orderBy('name')->paginate(25)->withQueryString();

        $balances = $this->balances($companies->pluck('id')->all());
        $statuses = $companies->getCollection()->mapWithKeys(fn (Company $c) => [$c->id => $c->collationStatus()]);

        return view('admin.companies.index', [
            'companies' => $companies,
            'balances'  => $balances,
            'statuses'  => $statuses,
            'alerts'    => Company::collationAlerts(),
            'totals'    => [
                'all'      => Company::active()->count(),
                'collate'  => Company::active()->collating()->count(),
            ],
            'currency'  => Setting::get('currency_symbol', '$'),
        ]);
    }

    public function create()
    {
        return view('admin.companies.form', ['company' => new Company(['invoice_type' => 'individual', 'collate_day' => Company::DEFAULT_COLLATE_DAY, 'is_active' => true, 'country' => Setting::get('hotel_country')]), 'insights' => null]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        $company = new Company($data);
        $company->created_by = auth()->id();
        $company->save();

        return redirect()->route('admin.companies.edit', $company)->with('success', "Company {$company->name} added.");
    }

    /** The company's account page. ?tab= overview (default) | timeline | leads | details; ?type= filters the timeline. */
    public function edit(Request $request, Company $company)
    {
        $me = $request->user();
        $insights = $this->insights($company);
        $tabs = ['overview', 'timeline', 'leads', 'details'];
        $tab = in_array($request->query('tab'), $tabs, true) ? $request->query('tab') : 'overview';
        if ($tab === 'leads' && !$me->canRoute('admin.leads.index')) {
            $tab = 'overview';
        }

        $data = ['company' => $company, 'insights' => $insights, 'tab' => $tab];

        $timeline = new CompanyTimeline($company, $me);
        if ($tab === 'timeline') {
            $type = $request->query('type');
            $data += ['timeline' => $timeline->rows($type), 'timelineCounts' => $timeline->counts(), 'timelineTypes' => $timeline->allowedTypes(), 'timelineType' => $type];
        }
        if ($tab === 'overview') {
            $data['lifecycle'] = app(CompanyLifecycle::class)->groups($company, $me, $insights);
        }
        if ($tab === 'leads') {
            $data['leads'] = Lead::visibleTo($me)->where('company_id', $company->id)->with('assignee:id,name')->latest()->get();
        }
        $data['leadCount'] = $me->canRoute('admin.leads.index') ? Lead::visibleTo($me)->where('company_id', $company->id)->count() : null;

        return view('admin.companies.form', $data);
    }

    /** Client financial status (Up to date / Minor delay / Dispute-credit hold), set by staff with the "Set client financial status" extra. */
    public function financialStatus(Request $request, Company $company)
    {
        $data = $request->validate(['financial_status' => ['required', Rule::in(array_keys(Company::FINANCIAL_STATUSES))]]);
        $company->update($data);
        $label = Company::FINANCIAL_STATUSES[$company->financial_status]['label'];

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'label' => $label])
            : back()->with('success', "Financial status: {$label}.");
    }

    public function update(Request $request, Company $company)
    {
        Contact::keep($request, $company, ['email', 'phone']);
        $company->update($this->validated($request, $company));

        return back()->with('success', 'Company saved.');
    }

    /** Create the company's exemption certificate document (category "Tax exemption"); the PDF is uploaded on the document page. */
    public function taxDocument(Request $request, Company $company)
    {
        abort_unless($request->user()->canRoute('admin.documents.store'), 403, 'You cannot create documents.');
        if ($company->taxDocument()) {
            return back()->with('error', 'This company already has its exemption certificate.');
        }
        $draft = $company->documents()->reorder()->where('category', Document::TAX_CATEGORY)->whereNull('current_version_id')->where('status', 'draft')->latest('id')->first();
        $doc = $draft ?? Document::create([
            'title' => 'Tax exemption certificate – ' . ($company->legal_name ?: $company->name), 'category' => Document::TAX_CATEGORY,
            'company_id' => $company->id, 'status' => 'draft', 'created_by' => $request->user()->id,
            'signer_company' => $company->legal_name ?: $company->name, 'signer_name' => $company->contact_name, 'signer_email' => $company->email,
        ]);

        return $request->user()->canRoute('admin.documents.show')
            ? redirect()->route('admin.documents.show', $doc)->with('success', 'Upload the certificate PDF here, then mark it completed.')
            : back()->with('success', 'Certificate document created.');
    }

    public function destroy(Company $company)
    {
        $company->forceFill(['deleted_by' => auth()->id()])->save();
        $company->delete();
        // Stays waiting in its collation queue go back to normal individual billing.
        Booking::where('company_id', $company->id)->whereNotNull('collate_queued_at')->update(['collate_queued_at' => null, 'collate_queued_by' => null]);

        return redirect()->route('admin.companies.index')->with('success', "Company {$company->name} deleted. Its bookings and invoices keep the name.");
    }

    /** Select2 picker: `{results: [{id, text}], more}`, 20 per page, active companies only. */
    public function search(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless($u->canRoute('admin.bookings.create') || $u->canRoute('admin.bookings.company') || $u->canRoute('admin.companies.index')
            || $u->canRoute('admin.invoices.collate') || $u->canRoute('admin.invoices.index')
            || $u->canRoute('admin.leads.store') || $u->canRoute('admin.leads.quick-update') || $u->canRoute('admin.leads.update'), 403);
        $term = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $collating = $request->boolean('collating');

        $rows = Company::active()
            ->when($collating, fn ($q) => $q->collating())
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . addcslashes($term, '%_\\') . '%')->orWhere('legal_name', 'like', '%' . addcslashes($term, '%_\\') . '%')))
            ->orderBy('name')->skip(($page - 1) * 20)->take(21)->get(['id', 'name', 'invoice_type', 'organization_type', 'city', 'country', 'contact_name']);

        // ?names=1 (lead forms): the company's name is the value, so a typed name and a chosen one are saved the same way;
        // company_id tells the form which company it is (the lead is linked to it), hint is a second line in the list.
        if ($request->boolean('names')) {
            return response()->json([
                'results' => $rows->take(20)->map(fn (Company $c) => [
                    'id' => $c->name, 'text' => $c->name, 'company_id' => $c->id, 'organization_type' => $c->organization_type,
                    'hint' => collect([$c->city ?: $c->country, $c->contact_name])->filter()->join(' · '),
                ])->values(),
                'more'    => $rows->count() > 20,
            ]);
        }

        return response()->json([
            'results' => $rows->take(20)->map(fn (Company $c) => ['id' => $c->id, 'text' => $c->name . ' · ' . $c->typeLabel(), 'mode' => $c->defaultCollateMode(), 'type' => $c->invoice_type])->values(),
            'more'    => $rows->count() > 20,
        ]);
    }

    private function validated(Request $request, ?Company $company): array
    {
        // The form sends a month ("2026-11"): the period ends on its last day.
        if (preg_match('/^\d{4}-\d{2}$/', (string) $request->input('last_collated_until'))) {
            $request->merge(['last_collated_until' => $request->input('last_collated_until') . '-01']);
        }
        $data = $request->validate([
            'name'         => ['required', 'string', 'max:160', Rule::unique('companies', 'name')->ignore($company?->id)->whereNull('deleted_at')],
            'legal_name'   => 'nullable|string|max:200',
            'organization_type' => ['nullable', Rule::in(array_keys(Lead::ORGANIZATION_TYPES))],
            'tax_number'   => 'nullable|string|max:60',
            'rccm'         => 'nullable|string|max:60',
            'id_nat'       => 'nullable|string|max:60',
            'address'      => 'nullable|string|max:255',
            'city'         => 'nullable|string|max:100',
            'country'      => 'nullable|string|max:100',
            'contact_name' => 'nullable|string|max:120',
            'email'        => 'nullable|email|max:160',
            'phone'        => 'nullable|string|max:60',
            'notes'        => 'nullable|string|max:3000',
            'invoice_type' => ['required', Rule::in(array_keys(Company::INVOICE_TYPES))],
            'contract_amount' => 'nullable|numeric|min:0|max:99999999999',
            'collate_day'  => 'nullable|integer|min:1|max:28',
            'last_collated_until' => 'nullable|date|before_or_equal:' . today()->endOfMonth()->toDateString(),
            'is_active'    => 'nullable|boolean',
            'tax_exempt'   => 'nullable|boolean',
        ], [
            'name.unique' => 'A company with this name already exists.',
            'contract_amount.numeric' => 'The contractual amount must be a number.',
            'collate_day.max' => 'Pick a day between 1 and 28 (every month has it).',
        ], ['last_collated_until' => 'last collated up to']);

        $data['is_active'] = $request->boolean('is_active');
        $data['tax_exempt'] = $request->boolean('tax_exempt');
        if ($data['tax_exempt']) {
            // Only companies are exempt, so they must be identifiable on the invoice.
            $errs = [];
            foreach (Company::EXEMPT_DETAILS as $field => $label) {
                if (trim((string) ($data[$field] ?? '')) === '') {
                    $errs[$field] = 'A tax exempt company needs its ' . $label . '.';
                }
            }
            if ($errs) {
                throw \Illuminate\Validation\ValidationException::withMessages($errs);
            }
        }
        $collates = $data['invoice_type'] !== 'individual';
        $data['collate_day'] = $collates ? ($data['collate_day'] ?? Company::DEFAULT_COLLATE_DAY) : ($data['collate_day'] ?? null);
        // The system keeps "last collated up to" once the company has a collated invoice; before that it can be set by hand
        // (for companies already billed outside the system). A super admin can always correct it.
        $locked = $company && $company->invoices()->where('type', 'collated')->exists() && !auth()->user()->isSuperAdmin();
        if ($locked || !$request->has('last_collated_until')) {
            unset($data['last_collated_until']);
        } elseif (!empty($data['last_collated_until'])) {
            $data['last_collated_until'] = \Illuminate\Support\Carbon::parse($data['last_collated_until'])->endOfMonth()->toDateString();
        }

        return $data;
    }

    /** company id => outstanding balance on checked-out stays. */
    private function balances(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        return Booking::query()->withMoney()->whereIn('company_id', $ids)->where('status', 'checked_out')->get()
            ->groupBy('company_id')
            ->map(fn ($rows) => round($rows->sum(fn ($b) => max(0, (float) $b->due_amount - (float) $b->paid_amount)), 2))
            ->all();
    }

    /**
     * Figures for the account page. Stays come from two places, website bookings and the daily sheet, and both count here:
     * revenue (checked out this year), balance (what is still owed), stays this month / year, the 6-month chart and the recent list.
     */
    private function insights(Company $company): array
    {
        $year = today()->startOfYear();
        $stays = Booking::query()->withMoney()->where('company_id', $company->id)->with('room:id,name')->latest('check_in')->get();
        $done = $stays->where('status', 'checked_out');

        // Daily-sheet stays of the company, with their figures as of today (the same ones Company Statements shows).
        $statements = app(CompanyStatements::class);
        $sheetRows = $statements->rows($statements->query($company)->latest('arrival_date')->get(), today());
        $sheetSum = $statements->summarise($sheetRows);
        $leftOn = fn ($r) => $r['stay']->checked_out_on ?? $r['stay']->planned_departure ?? $r['stay']->arrival_date;
        $sheetDone = $sheetRows->filter(fn ($r) => $r['stay']->status === 'checked_out');

        // Monthly revenue (invoiced amount, else booking total; the sheet's billed total) for the last 6 months, by check-out.
        $months = collect(range(5, 0))->map(fn ($i) => today()->startOfMonth()->subMonthsNoOverflow($i));
        $chart = $months->map(fn ($m) => [
            'label' => $m->format('M'),
            'value' => round($done->filter(fn ($b) => $b->check_out->isSameMonth($m))->sum(fn ($b) => (float) $b->due_amount)
                + $sheetDone->filter(fn ($r) => $leftOn($r)->isSameMonth($m))->sum(fn ($r) => $r['fig']['total']), 2),
        ])->values();

        // Newest first: website bookings and sheet stays in one list.
        $recent = $stays->take(6)->map(fn ($b) => [
            'label' => $b->booking_reference, 'who' => $b->guest_name, 'from' => $b->check_in, 'to' => $b->check_out,
            'owed' => max(0, round((float) $b->due_amount - (float) $b->paid_amount, 2)), 'route' => 'admin.bookings.show', 'param' => ['booking' => $b],
        ])->concat($sheetRows->take(6)->map(fn ($r) => [
            'label' => 'Sheet · room ' . ($r['stay']->room?->number ?? '?'), 'who' => $r['stay']->guest_name, 'from' => $r['stay']->arrival_date, 'to' => $leftOn($r),
            'owed' => max(0, round((float) $r['fig']['due'], 2)), 'route' => 'admin.sheet.stays.show', 'param' => ['stay' => $r['stay']],
        ]))->sortByDesc('from')->take(6)->values();

        return [
            'stays_month'   => $stays->filter(fn ($b) => $b->check_in->isSameMonth(today()))->count()
                + $sheetRows->filter(fn ($r) => $r['stay']->arrival_date->isSameMonth(today()))->count(),
            'stays_year'    => $stays->filter(fn ($b) => $b->check_in->gte($year))->count()
                + $sheetRows->filter(fn ($r) => $r['stay']->arrival_date->gte($year))->count(),
            'revenue_year'  => round($done->filter(fn ($b) => $b->check_out->gte($year))->sum(fn ($b) => (float) $b->due_amount)
                + $sheetDone->filter(fn ($r) => $leftOn($r)->gte($year))->sum(fn ($r) => $r['fig']['total']), 2),
            'balance'       => round($done->sum(fn ($b) => max(0, (float) $b->due_amount - (float) $b->paid_amount)) + $sheetSum['outstanding'], 2),
            'unpaid_stays'  => $done->filter(fn ($b) => (float) $b->due_amount - (float) $b->paid_amount > 0.009)->count() + $sheetSum['owing_stays'],
            'queued'        => $stays->whereNotNull('collate_queued_at')->filter(fn ($b) => !$b->isInvoiced())->values(),
            'not_invoiced'  => $done->filter(fn ($b) => !$b->isInvoiced() && !$b->collate_queued_at)->count(),
            'status'        => $company->collationStatus(),
            'last_stay'     => collect([
                $stays->whereNotIn('status', ['cancelled', 'no_show'])->filter(fn ($b) => $b->check_in->lte(today()))->max('check_in'),
                $sheetRows->filter(fn ($r) => $r['stay']->arrival_date->lte(today()))->max(fn ($r) => $r['stay']->arrival_date),
            ])->filter()->map(fn ($d) => \Illuminate\Support\Carbon::parse($d))->max(),
            'last_collated' => $company->invoices()->where('type', 'collated')->latest('id')->first(),
            'invoices'      => Invoice::query()->where(fn ($q) => $q->where('company_id', $company->id)
                                    ->orWhereIn('booking_id', $stays->pluck('id')))->with('booking:id,booking_reference')->latest('id')->limit(8)->get(),
            'recent'        => $recent,
            'chart'         => $chart,
            'currency'      => Setting::get('currency_symbol', '$'),
        ];
    }
}
