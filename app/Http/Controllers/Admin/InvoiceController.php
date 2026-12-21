<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\CollatedInvoice;
use App\Services\InvoicePdf;
use App\Services\StayBilling;
use App\Support\InvoiceNumbering;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Reservations → Invoices: every invoice (booking, lead, Normalisée-only, collated) with insights, filters and CSV,
 * the collate dialog, a daily-sheet guest's own invoices, Normalisée numbers, and the collation queue on bookings.
 */
class InvoiceController extends Controller
{
    use \App\Http\Controllers\Admin\Sheet\ReturnsToSheet;

    public const NORMALISEE_URL = 'https://edef.dgirdc.cd/esfe/pos';

    public function __construct(private CollatedInvoice $collated, private InvoicePdf $pdf) {}

    public static function normaliseeUrl(): string
    {
        return Setting::get('normalisee_url', self::NORMALISEE_URL) ?: self::NORMALISEE_URL;
    }

    /** View tabs: key => [label, filter]. */
    private function tabs(): array
    {
        return [
            ''           => ['All', fn (Builder $q) => $q],
            'internal'   => ['Internal', fn (Builder $q) => $q->where('type', 'internal')],
            'normalisee' => ['Normalisée', fn (Builder $q) => $q->whereNotNull('normalisee_number')],
            'collated'   => ['Collated', fn (Builder $q) => $q->where('type', 'collated')],
            'missing'    => ['Missing Normalisée', fn (Builder $q) => $q->whereNull('normalisee_number')],
        ];
    }

    private function filtered(Request $request): Builder
    {
        $tabs = $this->tabs();
        $tab = $tabs[(string) $request->query('view')] ?? $tabs[''];
        $super = $request->user()->isSuperAdmin();
        $s = trim((string) $request->query('search', ''));

        return $tab[1](Invoice::query())
            ->when($super && $request->boolean('deleted'), fn ($q) => $q->onlyTrashed())
            ->when($s !== '', fn ($q) => $q->where(function ($w) use ($s) {
                $like = '%' . addcslashes($s, '%_\\') . '%';
                $w->where('number', 'like', $like)->orWhere('normalisee_number', 'like', $like)
                    ->orWhereHas('bookings', fn ($b) => $b->where('booking_reference', 'like', $like)
                        ->orWhereRaw("CONCAT(guest_first_name, ' ', guest_last_name) like ?", [$like]))
                    ->orWhereHas('company', fn ($c) => $c->where('name', 'like', $like))
                    ->orWhereHas('stays', fn ($t) => $t->where('guest_name', 'like', $like)->orWhereHas('people', fn ($p) => $p->where('name', 'like', $like)))
                    ->orWhereHas('lead', fn ($l) => $l->where('reference', 'like', $like)->orWhere('organization', 'like', $like));
            }))
            ->when(in_array($request->query('type'), ['internal', 'normalisee', 'collated', 'stay'], true), fn ($q) => $q->where('type', $request->query('type')))
            ->when($request->query('type') === 'lead', fn ($q) => $q->whereNotNull('lead_id')->whereNull('booking_id'))
            ->when($request->query('normalisee') === 'has', fn ($q) => $q->whereNotNull('normalisee_number'))
            ->when($request->query('normalisee') === 'missing', fn ($q) => $q->whereNull('normalisee_number'))
            ->when($request->integer('company'), fn ($q, $id) => $q->where(fn ($w) => $w->where('company_id', $id)
                ->orWhereHas('bookings', fn ($b) => $b->where('company_id', $id))))
            ->when(isset(BookingPayment::METHODS[$request->query('method')]) || isset(Booking::PAYMENT_METHODS[$request->query('method')]),
                fn ($q) => $q->where(fn ($w) => $w->whereHas('bookings.payments', fn ($p) => $p->where('method', $request->query('method')))
                    ->orWhereHas('lead.payments', fn ($p) => $p->where('method', $request->query('method')))))
            ->when($request->query('from'), fn ($q, $v) => $q->whereDate('issue_date', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->whereDate('issue_date', '<=', $v))
            ->when($request->integer('created_by'), fn ($q, $id) => $q->where('created_by', $id));
    }

    public function index(Request $request)
    {
        $view = (string) $request->query('view');
        $user = $request->user();
        $waitingViews = ['waiting', 'queued'];

        $invoices = null;
        $waiting = null;
        $totals = null;
        if (in_array($view, $waitingViews, true)) {
            // Checked-out stays with no invoice: not queued (waiting) or queued for collation.
            $waiting = Booking::query()->withMoney()->where('status', 'checked_out')->whereDoesntHave('invoices')
                ->when($view === 'queued', fn ($q) => $q->whereNotNull('collate_queued_at'), fn ($q) => $q->whereNull('collate_queued_at'))
                ->when($request->integer('company'), fn ($q, $id) => $q->where('company_id', $id))
                ->with(['company:id,name,invoice_type', 'room:id,name'])->orderByDesc('check_out')->paginate(25)->withQueryString();
        } else {
            $invoices = $this->filtered($request)
                ->with(['booking:id,booking_reference,guest_first_name,guest_last_name,company_id', 'booking.company:id,name', 'booking.payments:id,booking_id', 'lead.payments:id,lead_id', 'bookings.payments:id,booking_id', 'lead:id,reference,organization,contact_name',
                    'company:id,name', 'creator:id,name', 'normaliseeUser:id,name'])
                ->withCount(['bookings', 'stays'])
                ->orderByDesc('issue_date')->orderByDesc('id')
                ->paginate(25)->withQueryString();
            // Totals of every invoice matching the filters (all pages), shown under the table.
            $sums = $this->filtered($request)->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(total), 0) AS total, COALESCE(SUM(tax), 0) AS tax')->first();
            $totals = ['count' => (int) $sums->n, 'total' => (float) $sums->total, 'tax' => (float) $sums->tax,
                'page_total' => (float) $invoices->getCollection()->sum('total'), 'page_tax' => (float) $invoices->getCollection()->sum('tax')];
        }

        $payments = $invoices ? $this->paymentsFor($invoices->getCollection()) : [];

        // Insights (whole hotel, not filtered).
        $month = [today()->startOfMonth(), today()->endOfMonth()];
        $last = [today()->startOfMonth()->subMonthNoOverflow(), today()->startOfMonth()->subMonthNoOverflow()->endOfMonth()];
        $invoicedBookings = Booking::query()->withMoney()->whereHas('invoices')->get(['bookings.id', 'bookings.total_amount']);
        $kpis = [
            'month_total' => (float) Invoice::whereBetween('issue_date', $month)->sum('total'),
            'month_count' => Invoice::whereBetween('issue_date', $month)->count(),
            'last_total'  => (float) Invoice::whereBetween('issue_date', $last)->sum('total'),
            'missing'     => Invoice::whereNull('normalisee_number')->count(),
            'waiting'     => Booking::where('status', 'checked_out')->whereDoesntHave('invoices')->whereNull('collate_queued_at')->count(),
            'queued'      => Booking::where('status', 'checked_out')->whereDoesntHave('invoices')->whereNotNull('collate_queued_at')->count(),
            'balance'     => round($invoicedBookings->sum(fn ($b) => max(0, (float) $b->due_amount - (float) $b->paid_amount)), 2),
            'unpaid'      => $invoicedBookings->filter(fn ($b) => (float) $b->due_amount - (float) $b->paid_amount > 0.009)->count(),
        ];

        $tabCounts = [];
        foreach ($this->tabs() as $k => [$label, $fn]) {
            $tabCounts[$k] = $fn(Invoice::query())->count();
        }

        $collateCompany = $request->integer('collate') ? Company::active()->collating()->find($request->integer('collate')) : null;

        return view('admin.invoices.index', [
            'invoices'   => $invoices,
            'totals'     => $totals,
            'tax'        => Setting::vatLabel(),
            'waiting'    => $waiting,
            'payments'   => $payments,
            'kpis'       => $kpis,
            'tabs'       => collect($this->tabs())->map(fn ($t) => $t[0])->all(),
            'tabCounts'  => $tabCounts,
            'alerts'     => Company::collationAlerts(),
            'company'    => $request->integer('company') ? Company::withTrashed()->find($request->integer('company')) : null,
            'creators'   => $user->isSuperAdmin() ? User::whereIn('id', Invoice::withTrashed()->whereNotNull('created_by')->distinct()->pluck('created_by'))->orderBy('name')->get(['id', 'name']) : collect(),
            'collateCompany' => $collateCompany,
            'currency'   => Setting::get('currency_symbol', '$'),
            'normaliseeUrl' => self::normaliseeUrl(),
        ]);
    }

    /** invoice id => ['methods' => [labels], 'last' => ?Carbon, 'paid' => float] from the payments of the stays it covers. */
    private function paymentsFor($invoices): array
    {
        $ids = $invoices->pluck('id')->all();
        if (!$ids) {
            return [];
        }
        $links = DB::table('invoice_booking')->whereIn('invoice_id', $ids)->get(['invoice_id', 'booking_id']);
        $pays = BookingPayment::whereIn('booking_id', $links->pluck('booking_id')->unique())->get(['booking_id', 'method', 'amount', 'paid_at'])->groupBy('booking_id');
        $legacy = Booking::whereIn('id', $links->pluck('booking_id')->unique())->pluck('payment_method', 'id');

        $out = [];
        foreach ($links->groupBy('invoice_id') as $invId => $rows) {
            $p = $rows->flatMap(fn ($r) => $pays[$r->booking_id] ?? []);
            $methods = $p->map(fn ($x) => $x->methodLabel())->unique()->values();
            if ($methods->isEmpty()) {
                // Payments recorded before payment details existed: the booking's method, if any.
                $methods = $rows->map(fn ($r) => $legacy[$r->booking_id] ?? null)->filter()
                    ->map(fn ($m) => BookingPayment::METHODS[$m]['label'] ?? Booking::PAYMENT_METHODS[$m] ?? $m)->unique()->values();
            }
            $out[$invId] = ['methods' => $methods->all(), 'last' => $p->max('paid_at'), 'paid' => round((float) $p->sum('amount'), 2)];
        }

        // Daily-sheet stays billed here (collated and guest invoices): what counts on this invoice from what each stay received.
        $stayLinks = DB::table('invoice_stay')->whereIn('invoice_id', $ids)->get(['invoice_id', 'stay_id']);
        if ($stayLinks->isNotEmpty()) {
            $billing = app(StayBilling::class);
            $stays = Stay::whereIn('id', $stayLinks->pluck('stay_id')->unique())->with(['allocations.payment', 'invoices'])->get()->keyBy('id');
            foreach ($stayLinks->groupBy('invoice_id') as $invId => $rows) {
                $methods = collect();
                $last = null;
                $paid = 0.0;
                foreach ($rows as $r) {
                    $stay = $stays[$r->stay_id] ?? null;
                    $share = $stay ? ($billing->paidByInvoice($stay)[$invId] ?? 0.0) : 0.0;
                    if ($share <= 0) {
                        continue;
                    }
                    $paid += $share;
                    foreach ($stay->allocations as $x) {
                        $methods->push($x->payment?->methodLabel());
                        $last = max($last, $x->payment?->paid_on?->toDateString());
                    }
                }
                $prev = $out[$invId] ?? ['methods' => [], 'last' => null, 'paid' => 0.0];
                $out[$invId] = [
                    'methods' => collect($prev['methods'])->merge($methods)->filter()->unique()->values()->all(),
                    'last'    => $last && (!$prev['last'] || $last > \Illuminate\Support\Carbon::parse($prev['last'])->toDateString()) ? $last : $prev['last'],
                    'paid'    => round($prev['paid'] + $paid, 2),
                ];
            }
        }

        // Invoices of a lead without a booking: the payments recorded on the lead.
        $leadInvoices = $invoices->filter(fn ($i) => $i->lead_id && !$i->booking_id && !$i->coversStays());
        if ($leadInvoices->isNotEmpty()) {
            $leadPays = BookingPayment::whereIn('lead_id', $leadInvoices->pluck('lead_id')->unique())->get(['lead_id', 'method', 'amount', 'paid_at'])->groupBy('lead_id');
            foreach ($leadInvoices as $i) {
                $p = $leadPays[$i->lead_id] ?? collect();
                $out[$i->id] = ['methods' => $p->map(fn ($x) => $x->methodLabel())->unique()->values()->all(), 'last' => $p->max('paid_at'), 'paid' => round((float) $p->sum('amount'), 2)];
            }
        }

        return $out;
    }

    public function export(Request $request)
    {
        $invoices = $this->filtered($request)->with(['booking', 'lead', 'company', 'creator:id,name'])->withCount('bookings')->orderByDesc('issue_date')->get();
        $payments = $this->paymentsFor($invoices);
        $refs = DB::table('invoice_booking')->join('bookings', 'bookings.id', '=', 'invoice_booking.booking_id')
            ->whereIn('invoice_id', $invoices->pluck('id'))->get(['invoice_id', 'booking_reference'])->groupBy('invoice_id');

        return response()->streamDownload(function () use ($invoices, $payments, $refs) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Invoice', 'Type', 'Normalisée number', 'Normalisée date', 'Invoice date', 'Created', 'Created by', 'Bookings', 'Company / client', 'Payment type', 'Last payment', 'Paid', Setting::vatLabel() . ' rate', Setting::vatLabel(), 'Total', 'Deleted']);
            foreach ($invoices as $i) {
                $p = $payments[$i->id] ?? ['methods' => [], 'last' => null, 'paid' => 0];
                fputcsv($out, [
                    $i->number, Invoice::TYPES[$i->type]['label'] ?? $i->type, $i->normalisee_number, $i->normalisee_date?->format('Y-m-d'),
                    $i->issue_date?->format('Y-m-d'), $i->created_at?->format('Y-m-d H:i'), $i->creator->name ?? '',
                    ($refs[$i->id] ?? collect())->pluck('booking_reference')->join(' ') ?: ($i->type === 'stay' ? ($i->booking_snapshot['room'] ?? '') : ''),
                    ($i->type === 'stay' ? implode(' · ', array_filter([$i->booking_snapshot['name'] ?? null, $i->company->name ?? null])) : null)
                        ?? $i->company->name ?? $i->booking?->company?->name ?? $i->booking?->guest_name ?? $i->lead?->organization ?? $i->lead?->contact_name ?? '',
                    implode(', ', $p['methods']), $p['last'] ? Carbon::parse($p['last'])->format('Y-m-d') : '', $p['paid'], $i->tax_exempt ? 'exempt' : (float) $i->tax_rate, $i->tax, $i->total, $i->deleted_at?->format('Y-m-d H:i'),
                ]);
            }
            fclose($out);
        }, 'invoices-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The "New invoice" form in a daily-sheet guest's panel. */
    public function stayStore(Request $request, Stay $stay, StayBilling $billing)
    {
        $user = $request->user();
        try {
            $data = $request->validate([
                'issue_date'         => 'required|date',
                'room'               => 'nullable|boolean',
                'upto'               => 'nullable|date|before_or_equal:today',
                'charge_ids'         => 'nullable|array|max:500',
                'charge_ids.*'       => 'integer',
                'prices_include_tax' => 'nullable|boolean',
                'exempt_consent'     => 'nullable|boolean',
                'notes'              => 'nullable|string|max:3000',
                'terms'              => 'nullable|string|max:5000',
                'normalisee_number'  => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/\.\s]*$/'],
                'normalisee_date'    => 'nullable|date|before_or_equal:today',
                'email_after'        => 'nullable|boolean',
            ], ['normalisee_number.regex' => 'Use letters, digits, dashes, slashes or dots.']);
            if (!empty($data['normalisee_number'])) {
                abort_unless($user->isSuperAdmin() || $user->hasPermission('invoices', 'normalisee'), 403);
                if (!\App\Models\Sheet\PaymentAllocation::where('stay_id', $stay->id)->exists()) {
                    throw ValidationException::withMessages(['normalisee_number' => 'This stay has no recorded payment yet. Leave the Normalisée number empty and add it from the Invoices list once a payment is recorded.']);
                }
                $data['normalisee_number'] = trim($data['normalisee_number']);
                $this->assertUniqueNormalisee($data['normalisee_number']);
            }
            $invoice = $this->saveNormalisee(fn () => $billing->issue($stay, $data, $user));
        } catch (ValidationException $e) {
            return $this->backToSheet($request, $stay, 'invoice')->withErrors($e->errors(), 'stayInvoice')->withInput()
                ->with('error', collect($e->errors())->flatten()->first());
        }
        $stored = $this->pdf->store($invoice);

        $message = "Invoice {$invoice->number} issued for {$stay->displayName()}." . ($stored ? '' : ' Its PDF copy couldn\'t be saved: ' . $invoice->pdf_error);
        $back = $this->backToSheet($request, $stay, 'invoice')->with($stored ? 'success' : 'error', $message);
        $mailer = app(\App\Services\InvoiceMailer::class);
        if (!empty($data['email_after']) && $user->canRoute('admin.invoices.email-composer') && !$mailer->blocker($invoice)) {
            $back->with('open_invoice_email', $invoice->id);
        }

        return $back;
    }

    /** The page of a collated or guest invoice; other invoices open where they live (booking / lead page). */
    public function show(Invoice $invoice)
    {
        if (!$invoice->coversStays()) {
            return ($url = $invoice->adminUrl()) ? redirect()->to($url) : abort(404);
        }
        // The creator's job title, phone and email are printed under "Prepared by", so they have to be loaded too.
        $invoice->load(['company' => fn ($q) => $q->withTrashed(), 'creator:id,name,job_title,phone,email', 'normaliseeUser:id,name', 'bookings.payments', 'stays.allocations.payment']);

        return view($invoice->type === 'stay' ? 'admin.invoices.stay' : 'admin.invoices.collated', [
            'invoice'  => $invoice,
            'currency' => Setting::get('currency_symbol', '$'),
            'hotel'    => Setting::hotelProfile(),
            'pdf'      => false,
        ]);
    }

    public function pdf(Invoice $invoice)
    {
        abort_unless($invoice->coversStays(), 404);
        if (!$invoice->pdf_public_id && !$invoice->trashed()) {
            $this->pdf->store($invoice);
        }
        $bytes = $this->pdf->fetchStored($invoice);
        if ($bytes === null) {
            try {
                $bytes = $this->pdf->render($invoice);
            } catch (\Throwable $e) {
                report($e);
                return back()->with('error', 'The PDF could not be created: ' . $e->getMessage());
            }
        }

        return response($bytes, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $invoice->pdfFilename() . '"',
            'Cache-Control'       => 'private, no-store',
        ]);
    }

    /** Delete a collated, guest or Normalisée-only invoice. Booking and lead invoices are deleted from their own page. */
    /** Super admin only: correct an invoice's number (App\Support\InvoiceNumbering::rename). */
    public function renumber(Request $request, Invoice $invoice, InvoicePdf $pdf)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_unless($invoice->number, 404); // a Normalisée-only record has no number of ours
        $number = $request->validate(
            ['number' => ['required', 'string', 'max:40', 'regex:~^[A-Za-z0-9][A-Za-z0-9 ._/-]*$~']],
            ['number.regex' => 'A number can use letters, numbers, spaces, dots, dashes and slashes.']
        )['number'];
        $old = $invoice->number;
        if ($number === $old) {
            return back();
        }
        InvoiceNumbering::rename($invoice, $number);

        // the stored PDF copy shows the old number: make it again (a failed upload is rebuilt on the next download)
        if ($invoice->pdf_public_id) {
            Invoice::whereKey($invoice->id)->update(['pdf_public_id' => null]);
            $invoice->pdf_public_id = null;
            $pdf->store($invoice);
        }
        if ($lead = $invoice->lead) {
            $lead->log('proforma', "Invoice {$old} renumbered to {$number}");
        }

        return back()->with('success', "Invoice {$old} is now {$number}.");
    }

    public function destroy(Request $request, Invoice $invoice)
    {
        // From the guest panel the answer goes back to the sheet with the panel open again.
        $stay = $invoice->type === 'stay' && $request->filled('_back') ? $invoice->stays()->first() : null;
        $back = fn () => $stay ? $this->backToSheet($request, $stay, 'invoice') : back();

        $kept = 0.0;   // money that was already there when the invoice was made and stays where it was
        if ($invoice->coversStays()) {
            $where = $invoice->type === 'stay' ? 'the Payments of the guest' : 'Company Statement → Payments';
            $money = fn (float $v) => Setting::get('currency_symbol', '$') . number_format($v, 2);
            if ($request->user()->isSuperAdmin()) {
                // A super admin may delete an invoice: the money on the guests stays as it was. Only money booked against the
                // invoice itself ("Against invoice" on the payment) is its own: remove that first.
                if ($invoice->hasPaymentsAgainstInvoice()) {
                    $list = $invoice->paymentsAgainstInvoice()->map(fn ($p) => "{$p['who']} {$money($p['amount'])} ({$p['on']->format('d/m')})")->implode(', ');

                    return $back()->with('error', "Invoice {$invoice->displayNumber()} has payments recorded against it: {$list}. Delete those payments first ({$where}), then delete the invoice. Other money received from the guests is left as it is.");
                }
                $kept = $invoice->paidSummary()['paid'];
            } elseif ($invoice->hasPayments()) {
                return $back()->with('error', "Invoice {$invoice->displayNumber()} has payments recorded against it. Delete those payments first ({$where}), then delete the invoice.");
            }
            if ($invoice->type === 'collated') {
                $this->collated->delete($invoice);
            } else {
                $invoice->forceFill(['deleted_by' => auth()->id()])->save();
                $invoice->delete();
            }
        } elseif ($invoice->type === 'normalisee') {
            $invoice->forceFill(['deleted_by' => auth()->id()])->save();
            $invoice->delete();
            $invoice->lead?->log('proforma', "Normalisée invoice {$invoice->normalisee_number} deleted");
        } else {
            return back()->with('error', "Invoice {$invoice->number} is deleted from its " . ($invoice->booking_id ? 'booking' : 'lead') . ' page.');
        }

        $freed = match (true) {
            $invoice->type === 'collated' => ' Its stays are unlocked.',
            $invoice->type === 'stay'     => ' What it billed can be invoiced again.',
            (bool) $invoice->booking_id   => ' The booking is unlocked.',
            default                       => ' The lead is unlocked.',
        };

        if ($kept > 0.004) {
            $freed .= ' The ' . Setting::get('currency_symbol', '$') . number_format($kept, 2) . ' already paid on those stays stays on the guests as it was.';
        }

        return $back()->with('success', $invoice->displayNumber() . ' deleted.' . $freed);
    }

    /** Record (or, with "Amend Normalisée numbers", change) the official Normalisée number of an invoice. */
    public function normalisee(Request $request, Invoice $invoice)
    {
        $data = $this->validateNormalisee($request);
        $user = $request->user();
        if (!$invoice->normalisee_number && ($why = $invoice->normaliseeBlocker())) {
            return back()->with('error', $why);
        }
        if ($invoice->normalisee_number && $invoice->normalisee_number !== $data['normalisee_number']
            && !$user->isSuperAdmin() && !$user->hasPermission('invoices', 'normalisee_amend')) {
            return back()->with('error', 'This invoice already has Normalisée number ' . $invoice->normalisee_number . '. Changing it needs "Amend Normalisée numbers".');
        }
        if ($invoice->normalisee_number === $data['normalisee_number'] && $invoice->normalisee_date?->toDateString() === $data['normalisee_date']) {
            return back()->with('success', 'Normalisée number unchanged.');
        }
        $this->assertUniqueNormalisee($data['normalisee_number'], $invoice->id);
        $old = $invoice->normalisee_number;
        $this->saveNormalisee(fn () => $invoice->update([
            'normalisee_number' => $data['normalisee_number'], 'normalisee_date' => $data['normalisee_date'],
            'normalisee_by' => $user->id, 'normalisee_at' => now(),
        ]));
        $invoice->booking?->logToLeads('stay', ($old ? 'Normalisée number changed to ' : 'Normalisée number recorded: ') . $data['normalisee_number'] . ' on ' . $invoice->displayNumber());
        $invoice->lead?->log('proforma', ($old ? 'Normalisée number changed to ' : 'Normalisée number recorded: ') . $data['normalisee_number'] . ' on ' . $invoice->displayNumber());

        return back()->with('success', ($old ? 'Normalisée number changed' : 'Normalisée number recorded') . ': ' . $data['normalisee_number'] . $this->reusedNote($data['normalisee_number'], $invoice->id));
    }

    /**
     * "Send to Normalisée" on a checked-out booking: records the official number. On the booking's own invoice when it
     * has one; otherwise as a Normalisée-only invoice record, which locks the booking like an invoice.
     */
    public function bookingNormalisee(Request $request, Booking $booking)
    {
        $data = $this->validateNormalisee($request, true);

        if ($booking->status !== 'checked_out') {
            return back()->with('error', 'Send to Normalisée once the guest is checked out.');
        }
        if ($why = $booking->exemptionProblem()) {
            return back()->with('error', $why);
        }
        if (!$booking->invoiceModes()[0]) {
            return back()->with('error', $booking->company->name . ' is billed by collated invoice only: add the stay to the queue instead.');
        }
        if ($own = $booking->invoice) {
            return $this->normalisee($request, $own);
        }
        if ($why = $booking->normaliseeBlocker()) {
            return back()->with('error', $why);
        }
        if ($locking = $booking->lockingInvoice()) {
            return back()->with('error', "This stay is billed on collated invoice {$locking->number}: record the Normalisée number on that invoice.");
        }
        $consent = $booking->needsExemptionConsent();
        if ($consent && !$request->boolean('exempt_consent')) {
            throw ValidationException::withMessages(['exempt_consent' => 'Confirm that the payment is made through the company\'s billing, not as a personal payment: the tax exemption only applies then.'])->errorBag('normalisee');
        }
        $this->assertUniqueNormalisee($data['normalisee_number']);

        $draft = Invoice::draftFor($booking);
        $subtotal = (float) $booking->subtotal;
        $discount = (float) $booking->discount_amount;
        $total = round((float) $data['amount'], 2);
        $tax = round(max(0, $total - max(0, $subtotal - $discount)), 2);

        $invoice = $this->saveNormalisee(fn () => DB::transaction(function () use ($booking, $data, $draft, $subtotal, $discount, $total, $tax, $consent) {
            $b = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($b->isInvoiced()) {
                throw ValidationException::withMessages(['normalisee_number' => 'This booking was invoiced in the meantime. Reload the page.']);
            }

            return Invoice::create([
                'type'                => 'normalisee',
                'booking_id'          => $b->id,
                'company_id'          => $b->company_id,
                'issue_date'          => $data['normalisee_date'],
                'normalisee_number'   => $data['normalisee_number'],
                'normalisee_date'     => $data['normalisee_date'],
                'normalisee_by'       => auth()->id(),
                'normalisee_at'       => now(),
                'exempt_consent_by'   => $consent ? auth()->id() : null,
                'exempt_consent_at'   => $consent ? now() : null,
                'items'               => $draft['lines'],
                'subtotal'            => $subtotal,
                'discount'            => $discount,
                'service_charge_rate' => 0,
                'service_charge'      => 0,
                'tax_rate'            => max(0, $subtotal - $discount) > 0 ? round($tax / max(0.01, $subtotal - $discount) * 100, 2) : 0,
                'tax'                 => $tax,
                'tax_label'           => Setting::vatLabel(),
                'total'               => $total,
                'created_by'          => auth()->id(),
                'booking_snapshot'    => $this->bookingSnapshot($b),
            ]);
        }));
        $booking->logToLeads('stay', "Normalisée invoice {$data['normalisee_number']} recorded for " . Setting::get('currency_symbol', '$') . number_format($total, 2));

        return redirect()->to(route('admin.bookings.show', $booking) . '#invoice')
            ->with('success', "Normalisée invoice {$invoice->normalisee_number} recorded. The booking is now locked." . $this->reusedNote($invoice->normalisee_number, $invoice->id));
    }

    /**
     * "Send to Normalisée" on a lead (no booking): records the official number on the lead's invoice when it has one;
     * otherwise as a Normalisée-only invoice record built from the latest proforma, which locks the lead's stage like an
     * invoice. Needs invoices.normalisee (route) and leads.invoice_create.
     */
    public function leadNormalisee(Request $request, Lead $lead)
    {
        $data = $this->validateNormalisee($request, true);
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $user->hasPermission('leads', 'invoice_create'), 403);

        if ($own = $lead->invoices()->first()) {
            return $this->normalisee($request, $own);
        }
        if ($why = $lead->invoiceBlocker() ?? $lead->normaliseeBlocker()) {
            return back()->with('error', $why);
        }
        $consent = $lead->needsExemptionConsent();
        if ($consent && !$request->boolean('exempt_consent')) {
            throw ValidationException::withMessages(['exempt_consent' => 'Confirm that the payment is made through the company\'s billing, not as a personal payment: the tax exemption only applies then.'])->errorBag('normalisee');
        }
        $this->assertUniqueNormalisee($data['normalisee_number']);

        $invoice = $this->saveNormalisee(fn () => DB::transaction(function () use ($lead, $data, $consent) {
            $l = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            if ($why = $l->invoiceBlocker() ?? ($l->invoices()->exists() ? 'This lead was invoiced in the meantime. Reload the page.' : null)) {
                throw ValidationException::withMessages(['normalisee_number' => $why])->errorBag('normalisee');
            }
            $pf = $l->proformas()->reorder()->latest('id')->first();
            $total = round((float) $data['amount'], 2);
            $same = abs($total - (float) $pf->total) < 0.01;      // the same as the proforma: copy it exactly
            $base = max(0, (float) $pf->subtotal - (float) $pf->discount + (float) $pf->service_charge);
            $tax = $same ? (float) $pf->tax : round(max(0, $total - $base), 2);

            return Invoice::create([
                'type'                => 'normalisee',
                'lead_id'             => $l->id,
                'proforma_id'         => $pf->id,
                'issue_date'          => $data['normalisee_date'],
                'normalisee_number'   => $data['normalisee_number'],
                'normalisee_date'     => $data['normalisee_date'],
                'normalisee_by'       => auth()->id(),
                'normalisee_at'       => now(),
                'exempt_consent_by'   => $consent ? auth()->id() : null,
                'exempt_consent_at'   => $consent ? now() : null,
                'items'               => $pf->items,
                'subtotal'            => $pf->subtotal,
                'discount'            => $pf->discount,
                'service_charge_rate' => $pf->service_charge_rate,
                'service_charge'      => $pf->service_charge,
                'tax_rate'            => $same ? ($pf->tax_exempt ? 0 : $pf->tax_rate) : ($base > 0 ? round($tax / $base * 100, 2) : 0),
                'tax'                 => $tax,
                'tax_label'           => $pf->tax_label ?: Setting::vatLabel(),
                'tax_exempt'          => $pf->tax_exempt,
                'total'               => $total,
                'created_by'          => auth()->id(),
                'lead_snapshot'       => $l->invoiceSnapshot($pf),
            ]);
        }));
        $lead->log('proforma', "Normalisée invoice {$data['normalisee_number']} recorded for " . Setting::get('currency_symbol', '$') . number_format((float) $invoice->total, 2));

        return redirect()->to(route('admin.leads.show', $lead) . '#lead-invoice')
            ->with('success', "Normalisée invoice {$invoice->normalisee_number} recorded. The lead's stage is now locked." . $this->reusedNote($invoice->normalisee_number, $invoice->id));
    }

    /** Add a checked-out stay to its company's collation queue. */
    public function queue(Booking $booking)
    {
        if ($booking->status !== 'checked_out') {
            return back()->with('error', 'A stay is queued for collation once the guest is checked out.');
        }
        if (!$booking->company?->collates()) {
            return back()->with('error', 'This booking\'s company is not invoiced by collated invoice.');
        }
        if ($booking->isInvoiced()) {
            return back()->with('error', 'This booking is already invoiced.');
        }
        $booking->update(['collate_queued_at' => now(), 'collate_queued_by' => auth()->id()]);

        return redirect()->to(route('admin.bookings.show', $booking) . '#invoice')->with('success', "Added to {$booking->company->name}'s collation queue.");
    }

    public function unqueue(Booking $booking)
    {
        if ($booking->isInvoiced()) {
            return back()->with('error', 'This booking is already invoiced.');
        }
        $booking->update(['collate_queued_at' => null, 'collate_queued_by' => null]);

        return redirect()->to(route('admin.bookings.show', $booking) . '#invoice')->with('success', 'Removed from the collation queue.');
    }

    /** JSON for the collate dialog: the stays that match, their amounts and the totals. */
    public function collatePreview(Request $request)
    {
        [$company, $from, $to, $mode, $bookingIds, $stayIds, $inHouse] = $this->collateInput($request);
        $gross = $request->boolean('prices_include_tax');
        $p = $this->collated->preview($company, $from, $to, $mode, $bookingIds, $stayIds, $inHouse, $gross);
        $cur = Setting::get('currency_symbol', '$');
        $all = ($mode === 'B' && $bookingIds === null) ? $company->collatableBookings($from, $to, 'A')->whereNull('collate_queued_at')->whereDoesntHave('invoices')->count() : 0;

        $lines = array_map(function ($l) use ($p) {
            $isStay = !empty($l['stay_id']);

            return [
                'key' => $isStay ? 's' . $l['stay_id'] : 'b' . $l['booking_id'], 'kind' => $isStay ? 'stay' : 'booking', 'id' => $isStay ? $l['stay_id'] : $l['booking_id'],
                'ref' => $l['booking_ref'], 'guest' => $l['guest'], 'room' => $isStay ? $l['guest'] : $l['description'],
                'dates' => Carbon::parse($l['check_in'])->format('d M') . ' – ' . Carbon::parse($l['check_out'])->format('d M Y'),
                'nights' => $l['qty_label'] . (!empty($l['extras']) ? ' + extras' : ''), 'total' => $l['money']['total'], 'paid' => $l['paid'],
                'own' => $l['own_invoice'], 'queued' => $l['queued'], 'money' => $l['money'], 'in_house' => !empty($l['in_house']),
                'invoiced' => null, 'billed_before' => $l['billed_before'] ?? null,
                'consent' => $isStay ? false : (bool) $p['bookings']->firstWhere('id', $l['booking_id'])?->needsExemptionConsent(),
                'url' => $isStay ? route('admin.sheet.index', ['date' => $l['check_out'], 'open' => $l['stay_id']]) : route('admin.bookings.show', $l['booking_id']),
            ];
        }, $p['lines']);

        // A list picked on the statement also shows the stays with nothing left to invoice, ticked off and labelled.
        if ($stayIds) {
            $done = \App\Models\Sheet\Stay::where('company_id', $company->id)->whereIn('id', $stayIds)->whereNotIn('id', $p['stays']->pluck('id'))
                ->whereHas('invoices')->with(['room.building', 'charges', 'allocations.payment', 'invoices'])->get();
            foreach ($done as $s) {
                $days = $s->days(today());
                $lines[] = [
                    'key' => 's' . $s->id, 'kind' => 'stay', 'id' => $s->id, 'ref' => 'Room ' . $s->room->number . ' · ' . $s->room->building->tabLabel(), 'guest' => $s->displayName(), 'room' => $s->displayName(),
                    'dates' => $s->arrival_date->format('d M') . ' – ' . $s->countedUntil(today())->format('d M Y'),
                    'nights' => $days . ' ' . \Illuminate\Support\Str::plural('day', $days), 'total' => (float) $s->invoices->sum('pivot.amount'), 'paid' => $s->paidTotal(today()), 'own' => null, 'queued' => false,
                    'money' => ['subtotal' => (float) $s->invoices->sum('pivot.amount'), 'discount' => 0.0, 'service_charge' => 0.0, 'tax' => 0.0, 'total' => (float) $s->invoices->sum('pivot.amount')],
                    'in_house' => $s->status === 'in_house', 'consent' => false, 'billed_before' => null, 'invoiced' => $s->invoices->map->displayNumber()->implode(', '),
                    'url' => route('admin.sheet.index', ['date' => $s->countedUntil(today())->toDateString(), 'open' => $s->id]),
                ];
            }
        }

        return response()->json([
            'company' => ['id' => $company->id, 'name' => $company->name, 'type' => $company->typeLabel(), 'mode' => $company->defaultCollateMode()],
            'period'  => $from->format('M Y') . ($from->isSameMonth($to) ? '' : ' – ' . $to->format('M Y')),
            'lines'   => $lines,
            'totals'   => $p['totals'],
            'tax_rate' => $p['stay_tax_rate'],
            'not_queued' => $all, // stays of the period left out of the queue (mode B)
            'currency' => $cur,
        ]);
    }

    public function collate(Request $request)
    {
        [$company, $from, $to, $mode] = $this->collateInput($request);
        $data = $request->validate([
            'booking_ids'   => 'nullable|array|max:500',
            'booking_ids.*' => 'integer',
            'stay_ids'      => 'nullable|array|max:500',
            'stay_ids.*'    => 'integer',
            'from_statement' => 'nullable|boolean',
            'prices_include_tax' => 'nullable|boolean',
            'issue_date'    => 'required|date',
            'notes'         => 'nullable|string|max:3000',
            'terms'         => 'nullable|string|max:5000',
            'normalisee_number' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/\.\s]*$/'],
            'normalisee_date'   => 'nullable|date|required_with:normalisee_number',
            'email_after'       => 'nullable|boolean',
            'exempt_consent'    => 'nullable|boolean',
        ], ['normalisee_number.regex' => 'Use letters, digits, dashes, slashes or dots.']);
        $bookingIds = array_values(array_unique(array_map('intval', $data['booking_ids'] ?? [])));
        $stayIds = array_values(array_unique(array_map('intval', $data['stay_ids'] ?? [])));
        if (!$bookingIds && !$stayIds) {
            throw ValidationException::withMessages(['booking_ids' => 'Tick at least one stay.']);
        }
        if (!empty($data['normalisee_number'])) {
            abort_unless($request->user()->isSuperAdmin() || $request->user()->hasPermission('invoices', 'normalisee'), 403);
            if (!\App\Models\BookingPayment::whereIn('booking_id', $bookingIds)->exists() && !\App\Models\Sheet\PaymentAllocation::whereIn('stay_id', $stayIds)->exists()) {
                throw ValidationException::withMessages(['normalisee_number' => 'None of the stays has a recorded payment yet. Leave the Normalisée number empty and add it from the Invoices list once a payment is recorded.']);
            }
            $data['normalisee_number'] = trim($data['normalisee_number']);
            $this->assertUniqueNormalisee($data['normalisee_number']);
        }

        $invoice = $this->saveNormalisee(fn () => $this->collated->create($company, $from, $to, $mode, $bookingIds, $data, $stayIds));
        $stored = $this->pdf->store($invoice);

        $count = $invoice->bookings()->count() + $invoice->stays()->count();
        $message = "Collated invoice {$invoice->number} issued for {$company->name} ({$count} stays)." . ($stored ? '' : ' Its PDF copy couldn\'t be saved: ' . $invoice->pdf_error);
        // "Email it after generating" opens the composer (to the company's billing contact); nothing is sent until Send.
        // If the invoice can't be emailed (no company email…), say why now instead of opening a composer that fails.
        $wantsEmail = !empty($data['email_after']) && $request->user()->canRoute('admin.invoices.email-composer');
        $emailBlocker = $wantsEmail ? app(\App\Services\InvoiceMailer::class)->blocker($invoice) : null;
        if ($emailBlocker) {
            $message .= ' It was not opened for emailing: ' . $emailBlocker;
            $wantsEmail = false;
        }
        // Issued from a company statement: go back to it (and open the composer there when asked).
        if (!empty($data['from_statement']) && $request->user()->canRoute('admin.sheet.companies.show')) {
            $back = redirect()->route('admin.sheet.companies.show', $company)->with($stored && !$emailBlocker ? 'success' : 'error', $message);

            return $wantsEmail ? $back->with('open_invoice_email', $invoice->id) : $back;
        }
        if ($wantsEmail) {
            return redirect()->route('admin.invoices.index', ['view' => 'collated'])->with($stored ? 'success' : 'error', $message)->with('open_invoice_email', $invoice->id);
        }

        return redirect()->route('admin.invoices.show', $invoice)->with($stored && !$emailBlocker ? 'success' : 'error', $message);
    }

    /**
     * [company, from (start of month), to (end of month), mode, booking ids, stay ids, in house] from the collate form /
     * preview query. A statement sends `stay_ids` (an exact list, no period); the Invoices menu sends a period and
     * gets the bookings and sheet stays that fall in it (booking ids and stay ids null = "whatever the period gives").
     */
    private function collateInput(Request $request): array
    {
        $listed = $request->has('stay_ids') && !is_array($request->input('stay_ids')) ? preg_split('/[\s,]+/', (string) $request->input('stay_ids'), -1, PREG_SPLIT_NO_EMPTY) : null;
        if ($listed !== null) {
            $request->merge(['stay_ids' => array_slice($listed, 0, 500)]);
        }
        $list = $request->has('stay_ids') && !$request->filled('from');
        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')->where('is_active', true)->whereIn('invoice_type', ['collate', 'collate_individual'])],
            'from'       => $list ? 'nullable|date_format:Y-m' : 'required|date_format:Y-m',
            'to'         => $list ? 'nullable|date_format:Y-m' : 'required|date_format:Y-m',
            'mode'       => 'nullable|in:A,B',
            'inhouse'    => 'nullable|boolean',
        ], ['company_id.exists' => 'Pick an active company that is invoiced by collated invoice.']);
        $company = Company::findOrFail($data['company_id']);
        $mode = $data['mode'] ?? $company->defaultCollateMode();

        if ($list) {
            // The exact list of sheet stays picked on the statement: the period is whatever they cover.
            $stays = \App\Models\Sheet\Stay::where('company_id', $company->id)->whereIn('id', array_map('intval', $request->input('stay_ids')))->get(['arrival_date', 'checked_out_on']);
            $from = ($stays->min('arrival_date') ?? today())->copy()->startOfMonth();
            $to = ($stays->map(fn ($s) => $s->checked_out_on ?? today())->max() ?? today())->copy()->endOfMonth()->startOfDay();

            return [$company, $from, $to, $mode, [], array_values(array_unique(array_map('intval', $request->input('stay_ids')))), true];
        }

        $from = Carbon::createFromFormat('!Y-m', $data['from'])->startOfMonth();
        $to = Carbon::createFromFormat('!Y-m', $data['to'])->endOfMonth()->startOfDay();
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['to' => 'The end month must be after the start month.']);
        }
        if ($from->gt(today()->endOfMonth())) {
            throw ValidationException::withMessages(['from' => 'The period can\'t start in the future.']);
        }

        // A POSTed collate (issuing) carries the ticked stays itself; here the period alone decides.
        return [$company, $from, $to, $mode, null, null, (bool) ($data['inhouse'] ?? false)];
    }

    private function validateNormalisee(Request $request, bool $withAmount = false): array
    {
        $request->merge(['normalisee_number' => trim((string) $request->input('normalisee_number'))]);

        return $request->validateWithBag('normalisee', [
            'normalisee_number' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/\.\s]*$/'],
            'normalisee_date'   => 'required|date|before_or_equal:today',
            ...($withAmount ? ['amount' => 'required|numeric|min:0|max:99999999'] : []),
        ], [
            'normalisee_number.regex' => 'Use letters, digits, dashes, slashes or dots.',
            'normalisee_date.before_or_equal' => 'The Normalisée invoice date can\'t be in the future.',
        ], ['normalisee_number' => 'Normalisée invoice number', 'normalisee_date' => 'Normalisée invoice date', 'amount' => 'amount on the Normalisée invoice']);
    }

    private function assertUniqueNormalisee(string $number, ?int $exceptId = null): void
    {
        $other = Invoice::where('normalisee_number', $number)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->first();
        if ($other) {
            throw ValidationException::withMessages(['normalisee_number' => "Normalisée number {$number} is already on invoice {$other->displayNumber()}."])->errorBag('normalisee');
        }
    }

    /** Run a save that writes a Normalisée number; a race on the unique index becomes a friendly error. */
    private function saveNormalisee(callable $save)
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['normalisee_number' => 'That Normalisée number was just recorded on another invoice.'])->errorBag('normalisee');
        }
    }

    /** " (It was on deleted invoice X.)" when a deleted invoice had the same number. */
    private function reusedNote(string $number, int $exceptId): string
    {
        $deleted = Invoice::onlyTrashed()->where('normalisee_number', $number)->whereKeyNot($exceptId)->first();

        return $deleted ? " Note: it was on deleted invoice {$deleted->displayNumber()}." : '';
    }

    private function bookingSnapshot(Booking $b): array
    {
        return [
            'reference' => $b->booking_reference, 'name' => $b->guest_name, 'email' => $b->guest_email, 'phone' => $b->guest_phone,
            'check_in' => $b->check_in->toDateString(), 'check_out' => $b->check_out->toDateString(), 'nights' => $b->nights,
            'adults' => $b->adults, 'children' => $b->children, 'payment_status' => $b->payment_status,
            'payment_method' => $b->payment_method, 'booking_total' => $b->total_amount, 'company' => $b->company?->name,
        ];
    }
}
