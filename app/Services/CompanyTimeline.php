<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Proforma;
use App\Models\Setting;
use App\Models\Sheet\Payment as SheetPayment;
use App\Models\Sheet\Stay;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Everything the system knows about one company, newest first: its leads and what was said to them, proformas, stays (website
 * bookings and daily-sheet stays), invoices, payments and documents. This is the Timeline tab of the company's account page.
 *
 * Each kind is shown only to staff who may open that part of the system, and leads only as far as Lead::visibleTo allows.
 * A row is ['type', 'at' (Carbon), 'title', 'detail', 'amount' (?float), 'pill' (?[label, fg, bg]), 'url' (?string)].
 */
class CompanyTimeline
{
    /** type => [label, icon, tint, strong]. */
    public const TYPES = [
        'lead'     => ['Leads',          'bi-funnel',             '#EFF4FF', '#2563EB'],
        'proforma' => ['Proformas',      'bi-receipt',            '#FBF6E6', '#8A6D12'],
        'contact'  => ['Calls & emails', 'bi-telephone',          '#F3F4F6', '#4B5563'],
        'stay'     => ['Stays',          'bi-calendar-check',     '#ECF4F6', '#0E7490'],
        'invoice'  => ['Invoices',       'bi-receipt-cutoff',     '#FEF5E7', '#B45309'],
        'payment'  => ['Payments',       'bi-cash-coin',          '#ECFDF3', '#15803D'],
        'document' => ['Documents',      'bi-file-earmark-text',  '#F4EFFE', '#7C3AED'],
    ];

    /** Newest rows read from each kind, and rows shown in all. */
    public const PER_KIND = 60;
    public const SHOWN = 120;

    /** What staff must be allowed to open for a kind to appear (any one of the routes). */
    private const NEEDS = [
        'lead'     => ['admin.leads.index'],
        'proforma' => ['admin.leads.index'],
        'contact'  => ['admin.leads.index'],
        'stay'     => ['admin.bookings.index', 'admin.sheet.index'],
        'invoice'  => ['admin.invoices.index'],
        'payment'  => ['admin.transactions.index'],
        'document' => ['admin.documents.index'],
    ];

    private ?Collection $leadIds = null;
    private ?Collection $bookingIds = null;
    private string $cur;

    public function __construct(private Company $company, private User $user)
    {
        $this->cur = Setting::get('currency_symbol', '$');
    }

    /** The kinds this user may see, in display order. */
    public function allowedTypes(): array
    {
        return array_values(array_filter(array_keys(self::TYPES), function (string $t) {
            foreach (self::NEEDS[$t] as $route) {
                if ($this->user->canRoute($route)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** Rows of one kind, or of every allowed kind, newest first (at most SHOWN). */
    public function rows(?string $only = null): Collection
    {
        $types = $this->allowedTypes();
        if ($only !== null) {
            $types = in_array($only, $types, true) ? [$only] : [];
        }

        $rows = collect();
        foreach ($types as $t) {
            $rows = $rows->merge($this->{'read' . ucfirst($t)}());
        }

        // Newest first; the original order breaks ties so a day's rows keep a stable order.
        return $rows->values()->map(fn ($r, $i) => $r + ['_i' => $i])
            ->sortBy([['at', 'desc'], ['_i', 'asc']])->take(self::SHOWN)->values();
    }

    /** type => number of rows (read, so capped at PER_KIND per source). */
    public function counts(): array
    {
        $out = [];
        foreach ($this->allowedTypes() as $t) {
            $out[$t] = $this->{'read' . ucfirst($t)}()->count();
        }

        return $out;
    }

    // ---- ids ---------------------------------------------------------------------------------------------------------

    private function leadIds(): Collection
    {
        return $this->leadIds ??= Lead::visibleTo($this->user)->where('company_id', $this->company->id)->pluck('id');
    }

    private function bookingIds(): Collection
    {
        return $this->bookingIds ??= Booking::where('company_id', $this->company->id)->pluck('id');
    }

    private function row(string $type, Carbon $at, string $title, string $detail, ?float $amount = null, ?array $pill = null, ?string $url = null): array
    {
        return compact('type', 'at', 'title', 'detail', 'amount', 'pill', 'url');
    }

    private function link(string $route, array $params): ?string
    {
        return $this->user->canRoute($route) ? route($route, $params) : null;
    }

    private function money(float $v): string
    {
        return $this->cur . ' ' . number_format($v, 2);
    }

    // ---- one reader per kind -----------------------------------------------------------------------------------------

    private function readLead(): Collection
    {
        return Lead::visibleTo($this->user)->where('company_id', $this->company->id)->latest()->limit(self::PER_KIND)->get()->map(function (Lead $l) {
            $style = Lead::stageStyle($l->status);

            return $this->row('lead', $l->created_at, "Lead {$l->reference}",
                collect([Lead::SOURCES[$l->source] ?? $l->source, $l->enquiryKeys() ? $l->enquiryLabel() : null, $l->contact_name])->filter()->join(' · '),
                (float) $l->estimated_value > 0 ? (float) $l->estimated_value : null,
                [$l->status_label, $style['fg'], $style['bg']],
                $this->link('admin.leads.show', ['lead' => $l]));
        });
    }

    private function readProforma(): Collection
    {
        if ($this->leadIds()->isEmpty()) {
            return collect();
        }

        return Proforma::whereIn('lead_id', $this->leadIds())->with('lead:id,reference')->latest('issue_date')->latest('id')->limit(self::PER_KIND)->get()->map(
            fn (Proforma $p) => $this->row('proforma', $p->issue_date->copy()->setTime(12, 0), "Proforma {$p->number}",
                'Lead ' . ($p->lead?->reference ?? '') . ($p->valid_until ? ' · valid until ' . $p->valid_until->format('d M Y') : ''),
                (float) $p->total, null,
                $p->lead ? $this->link('admin.leads.proformas.show', ['lead' => $p->lead, 'proforma' => $p]) : null));
    }

    private function readContact(): Collection
    {
        if ($this->leadIds()->isEmpty()) {
            return collect();
        }

        return LeadActivity::whereIn('lead_id', $this->leadIds())->whereIn('type', ['call', 'email', 'meeting', 'whatsapp'])
            ->with('lead:id,reference')->latest()->limit(self::PER_KIND)->get()->map(function (LeadActivity $a) {
                $first = trim((string) strtok((string) $a->body, "\n"));

                return $this->row('contact', $a->created_at, LeadActivity::TYPES[$a->type]['label'] ?? ucfirst($a->type),
                    collect([$a->lead?->reference, $first !== '' ? \Illuminate\Support\Str::limit($first, 110) : null])->filter()->join(' · '),
                    null, null, $a->lead ? $this->link('admin.leads.show', ['lead' => $a->lead]) : null);
            });
    }

    private function readStay(): Collection
    {
        $rows = collect();

        if ($this->user->canRoute('admin.bookings.index')) {
            $rows = $rows->merge(Booking::query()->withMoney()->where('company_id', $this->company->id)->latest('check_in')->limit(self::PER_KIND)->get()->map(function (Booking $b) {
                $due = max(0, (float) $b->due_amount - (float) $b->paid_amount);
                $st = Booking::STATUS_STYLES[$b->status] ?? ['fg' => '#4B5563', 'bg' => '#F3F4F6'];
                $pill = $b->status === 'checked_out' && $due > 0.009 ? [$this->money($due) . ' due', '#B45309', '#FEF5E7']
                    : ($b->status === 'checked_out' ? ['Paid', '#15803D', '#ECFDF3'] : [Booking::STATUSES[$b->status] ?? $b->status, $st['fg'], $st['bg']]);

                return $this->row('stay', $b->check_in->copy()->setTime(12, 0), "Stay {$b->booking_reference}",
                    "{$b->guest_name} · {$b->check_in->format('d M')}–{$b->check_out->format('d M Y')}",
                    (float) $b->due_amount > 0 ? (float) $b->due_amount : null, $pill, $this->link('admin.bookings.show', ['booking' => $b]));
            }));
        }

        if ($this->user->canRoute('admin.sheet.index')) {
            $rows = $rows->merge(Stay::query()->where('company_id', $this->company->id)->with('room:id,number')->latest('arrival_date')->limit(self::PER_KIND)->get()->map(function (Stay $s) {
                $end = $s->checked_out_on ?? $s->planned_departure;
                $pill = match ($s->status) {
                    'in_house'    => ['In house', '#15803D', '#ECFDF3'],
                    'reserved'    => ['Reserved', '#2563EB', '#EFF4FF'],
                    'cancelled'   => ['Cancelled', '#B91C1C', '#FEF2F2'],
                    default       => [Stay::STATUS_LABELS[$s->status] ?? ucfirst((string) $s->status), '#4B5563', '#F3F4F6'],
                };

                return $this->row('stay', $s->arrival_date->copy()->setTime(12, 0), 'Daily sheet stay · ' . ($s->guest_name ?: 'Guest'),
                    collect([$s->room ? 'Room ' . $s->room->number : null, $s->arrival_date->format('d M') . ($end ? '–' . $end->format('d M Y') : '')])->filter()->join(' · '),
                    null, $pill, $this->link('admin.sheet.stays.show', ['stay' => $s]));
            }));
        }

        return $rows;
    }

    private function readInvoice(): Collection
    {
        return Invoice::query()
            ->where(fn ($q) => $q->where('company_id', $this->company->id)
                ->when($this->leadIds()->isNotEmpty(), fn ($w) => $w->orWhereIn('lead_id', $this->leadIds()))
                ->when($this->bookingIds()->isNotEmpty(), fn ($w) => $w->orWhereIn('booking_id', $this->bookingIds())))
            ->with('lead:id,reference')->latest('issue_date')->latest('id')->limit(self::PER_KIND)->get()->map(function (Invoice $i) {
                $ts = $i->typeStyle();

                return $this->row('invoice', ($i->issue_date ?? $i->created_at)->copy()->setTime(12, 0), 'Invoice ' . $i->displayNumber(),
                    collect([$i->lead?->reference ? 'Lead ' . $i->lead->reference : null, $i->normalisee_number && $i->number ? 'Normalisée ' . $i->normalisee_number : null])->filter()->join(' · '),
                    (float) $i->total, [$ts['label'], $ts['fg'], $ts['bg']],
                    $i->lead ? $this->link('admin.leads.invoices.show', ['lead' => $i->lead, 'invoice' => $i]) : null);
            });
    }

    private function readPayment(): Collection
    {
        $rows = collect();

        if ($this->bookingIds()->isNotEmpty() || $this->leadIds()->isNotEmpty()) {
            $rows = $rows->merge(BookingPayment::query()
                ->where(fn ($q) => $q->whereIn('booking_id', $this->bookingIds())->orWhereIn('lead_id', $this->leadIds()))
                ->with(['booking:id,booking_reference', 'lead:id,reference'])->latest('paid_at')->limit(self::PER_KIND)->get()->map(
                    fn (BookingPayment $p) => $this->row('payment', Carbon::parse($p->paid_at)->setTime(12, 0), 'Payment received',
                        collect([$p->methodLabel(), $p->reference, $p->booking ? $p->booking->booking_reference : ($p->lead ? 'Lead ' . $p->lead->reference : null)])->filter()->join(' · '),
                        (float) $p->amount)));
        }

        $rows = $rows->merge(SheetPayment::query()->where('company_id', $this->company->id)->latest('paid_on')->limit(self::PER_KIND)->get()->map(
            fn (SheetPayment $p) => $this->row('payment', Carbon::parse($p->paid_on)->setTime(12, 0), 'Company payment (daily sheet)',
                collect([$p->methodLabel(), $p->reference])->filter()->join(' · '), (float) $p->amount,
                null, $this->user->canRoute('admin.sheet.companies.show') ? route('admin.sheet.companies.show', $this->company) : null)));

        return $rows;
    }

    private function readDocument(): Collection
    {
        return Document::query()
            ->where(fn ($q) => $q->where('company_id', $this->company->id)->when($this->leadIds()->isNotEmpty(), fn ($w) => $w->orWhereIn('lead_id', $this->leadIds())))
            ->latest('id')->limit(self::PER_KIND)->get()->map(function (Document $d) {
                [$label, $fg, $bg] = $d->statusStyle();

                return $this->row('document', $d->created_at, $d->title, collect([$d->category])->filter()->join(' · '), null,
                    [$d->current_version_id ? $label : 'No PDF yet', $fg, $bg],
                    $this->link('admin.documents.show', ['document' => $d]));
            });
    }
}
