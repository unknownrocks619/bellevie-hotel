<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadItem;
use App\Models\Proforma;
use App\Models\Setting;
use App\Models\Sheet\Payment as SheetPayment;
use App\Models\Sheet\Stay;
use App\Models\User;

/**
 * The customer's client lifecycle (11 steps) as far as the system records it today, for the strip at the top of a company's
 * Overview. Steps 5 to 7 (contract proposal, progress and signature) arrive with contracts; the others are read from what exists:
 * leads, proformas, logged emails and calls, stays, lead quotes, invoices and payments. A step shows only to staff who may open
 * that part of the system.
 *
 * state: done (happened), now (happening: orders this month, money owed), warn (needs attention), todo (nothing yet).
 */
class CompanyLifecycle
{
    /**
     * @param array $insights CompanyController::insights() of the company
     * @return array<int, array{title: string, tone: string, steps: array<int, array{n: int, title: string, sub: string, state: string, tab: string, type: ?string}>}>
     */
    public function groups(Company $company, User $user, array $insights): array
    {
        $cur = Setting::get('currency_symbol', '$');
        $plural = fn (int $n, string $one, ?string $many = null) => $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));

        $lead = [];
        if ($user->canRoute('admin.leads.index')) {
            $leads = Lead::visibleTo($user)->where('company_id', $company->id);
            $ids = (clone $leads)->pluck('id');
            $count = $ids->count();
            $first = $count ? (clone $leads)->min('created_at') : null;
            $proformas = $count ? Proforma::whereIn('lead_id', $ids)->count() : 0;
            $emails = $count ? LeadActivity::whereIn('lead_id', $ids)->where('type', 'email')->count() : 0;
            $calls = $count ? LeadActivity::whereIn('lead_id', $ids)->where('type', 'call')->count() : 0;
            $quoted = $count ? LeadItem::whereIn('lead_id', $ids)->whereIn('category', ['hall', 'food', 'service'])->distinct()->count('lead_id') : 0;

            $lead = [
                $this->step(1, 'Initial contact', $count ? $plural($count, 'lead') . ' · since ' . \Illuminate\Support\Carbon::parse($first)->format('M Y') : 'No lead yet', $count ? 'done' : 'todo', 'leads', null),
                $this->step(2, 'Proposal sent', $proformas ? $plural($proformas, 'proforma') : 'None yet', $proformas ? 'done' : 'todo', 'timeline', 'proforma'),
                $this->step(3, 'Follow-up email', $emails ? $plural($emails, 'email') . ' logged' : 'None logged', $emails ? 'done' : 'todo', 'timeline', 'contact'),
                $this->step(4, 'Follow-up call', $calls ? $plural($calls, 'call') . ' logged' : 'None logged', $calls ? 'done' : 'todo', 'timeline', 'contact'),
            ];
            $ancillary = $this->step(9, 'Ancillary', $quoted ? $plural($quoted, 'lead') . ' with hall, food or services' : 'None quoted', $quoted ? 'done' : 'todo', 'leads', null);
        }

        $account = [];
        $canStays = $user->canRoute('admin.bookings.index') || $user->canRoute('admin.sheet.index');
        if ($canStays) {
            $month = $insights['stays_month']; // website bookings and daily-sheet stays together
            $year = $insights['stays_year'];
            $ever = Booking::where('company_id', $company->id)->exists() || Stay::where('company_id', $company->id)->exists();
            $account[] = $this->step(8, 'Orders', $ever ? "{$month} this month · {$year} this year" : 'No stay yet', $month ? 'now' : ($ever ? 'done' : 'todo'), 'timeline', 'stay');
        }
        if (isset($ancillary)) {
            $account[] = $ancillary;
        }
        if ($user->canRoute('admin.invoices.index')) {
            $invoices = Invoice::where(fn ($q) => $q->where('company_id', $company->id)
                ->orWhereIn('lead_id', Lead::where('company_id', $company->id)->select('id'))
                ->orWhereIn('booking_id', Booking::where('company_id', $company->id)->select('id')))->count();
            $overdue = ($insights['status']['state'] ?? null) === 'overdue';
            $account[] = $this->step(10, 'Invoices', $overdue ? 'Collated invoice overdue' : ($invoices ? $plural($invoices, 'invoice') . ' issued' : 'None yet'),
                $overdue ? 'warn' : ($invoices ? 'done' : 'todo'), 'timeline', 'invoice');
        }
        if ($user->canRoute('admin.transactions.index')) {
            $payments = BookingPayment::where(fn ($q) => $q->whereIn('booking_id', Booking::where('company_id', $company->id)->select('id'))
                    ->orWhereIn('lead_id', Lead::where('company_id', $company->id)->select('id')))->count()
                + SheetPayment::where('company_id', $company->id)->count();
            $owed = (float) $insights['balance'];
            $account[] = $this->step(11, 'Payments', $owed > 0.009 ? 'Balance due ' . $cur . ' ' . number_format($owed, 2) : ($payments ? 'Settled' : 'None yet'),
                $owed > 0.009 ? 'now' : ($payments ? 'done' : 'todo'), 'timeline', 'payment');
        }

        return array_values(array_filter([
            $lead ? ['title' => 'On the lead · winning the account', 'tone' => 'lead', 'steps' => $lead] : null,
            $account ? ['title' => 'On the company · running the account', 'tone' => 'account', 'steps' => $account] : null,
        ]));
    }

    private function step(int $n, string $title, string $sub, string $state, string $tab, ?string $type): array
    {
        return compact('n', 'title', 'sub', 'state', 'tab', 'type');
    }
}
