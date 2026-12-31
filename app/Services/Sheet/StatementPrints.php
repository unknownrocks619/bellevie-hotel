<?php

namespace App\Services\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\StatementPrint;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Company statement → Print: turns the rows the page shows into a saved print (cs_statement_prints) and describes the filters in words.
 *
 * The rows and totals come from CompanyStatementController::statement() / shownTotals(), the same code the page uses, so a print can never show
 * other figures than the page did when it was pressed. What is saved is plain data (no models), so the page opened later is what was on paper.
 */
class StatementPrints
{
    /** The filters in words, for the History list and the line under the title: "Status Unpaid · Building All · As of 19/12/2026". */
    public function label(array $f, ?Carbon $picked, array $statuses, array $periods, ?Building $building): string
    {
        $parts = ['Status ' . ($statuses[$f['status']] ?? $f['status'])];
        $parts[] = 'Building ' . ($building?->name ?? 'All');
        if (($f['period'] ?? '') !== '') {
            $choice = $periods[$f['period']] ?? $f['period'];
            $days = (string) ($f['days'] ?? '');
            if ($days !== '') {
                $parts[] = 'Stayed ' . lcfirst($choice) . ' ' . $days . ($days === '1' ? ' day' : ' days');
            } elseif (in_array($f['period'], ['this_month', 'last_month'], true)) {   // a length with no number filtered nothing
                $parts[] = 'Stays in ' . $choice;
            }
        }
        if (($f['from'] ?? '') !== '' || ($f['to'] ?? '') !== '') {
            $fmt = fn (string $d) => Carbon::parse($d)->format('d/m/Y');
            $parts[] = 'Arrived ' . ($f['from'] !== '' ? 'from ' . $fmt($f['from']) : '') . ($f['from'] !== '' && $f['to'] !== '' ? ' ' : '') . ($f['to'] !== '' ? 'to ' . $fmt($f['to']) : '');
        }
        if (($f['q'] ?? '') !== '') {
            $parts[] = 'Search “' . $f['q'] . '”';
        }
        if ($picked) {
            $parts[] = 'As of ' . $picked->format('d/m/Y');
        }

        return implode(' · ', $parts);
    }

    /** One plain line per stay shown, in the order the page shows them. Every figure is the page's own ('p' = what the period counts, 'fig' = the real balance). */
    public function lines(Collection $rows): array
    {
        return $rows->map(function (array $r) {
            $s = $r['stay'];
            $g = $r['fig'];
            $p = $r['p'];

            return [
                'stay_id'  => $s->id,
                'guest'    => $s->guest_name,
                'room'     => $s->room->number,
                'building' => $s->room->building->tabLabel(),
                'from'     => $p['from']->toDateString(),
                'to'       => $p['to']->toDateString(),
                'planned'  => (bool) $r['end'],
                'days'     => $p['days'],
                'rate'     => round((float) $s->rate, 2),
                'room_amt' => round($p['room'], 2),
                'resto'    => round($p['resto'], 2),
                'laundry'  => round($p['laundry'], 2),
                'other'    => round($p['other'], 2),
                'extras'   => round($p['charges'], 2),
                'billed'   => round($p['total'], 2),
                'paid'     => round($g['paid'], 2),
                'due'      => round($g['due'], 2),
                'in_house' => $s->status === 'in_house',
                'state'    => $r['state'],
                'age'      => $r['age'],
                'factures' => $s->factures->pluck('number')->implode(' '),
                'invoices' => $r['invoices']->pluck('number')->values()->all(),
            ];
        })->all();
    }

    /**
     * Save a print of the rows as the page shows them.
     *
     * @param array $shown the page's footer figures (CompanyStatementController::shownTotals)
     */
    public function record(User $user, Company $company, array $f, Carbon $asOf, ?Carbon $picked, ?array $win, Collection $rows, array $shown, array $statuses, array $periods): StatementPrint
    {
        $building = $f['building'] !== '' ? Building::find((int) $f['building']) : null;
        $due = round($shown['outstanding'] - $shown['credit'], 2);   // what the page's footer says: owed less credit
        $win = $win ? ['from' => ($win['from'] ?? null)?->toDateString(), 'to' => ($win['to'] ?? null)?->toDateString()] : null;

        return StatementPrint::create([
            'company_id'    => $company->id,
            'company_name'  => $company->name,
            'user_id'       => $user->id,
            'user_name'     => $user->name,
            'filters'       => $f + ['building_name' => $building?->name],
            'filters_label' => $this->label($f, $picked, $statuses, $periods, $building),
            'as_of'         => $asOf->toDateString(),
            'as_of_picked'  => $picked !== null,
            'stays'         => $rows->count(),
            'billed'        => $shown['billed'],
            'paid'          => $shown['paid'],
            'due'           => $due,
            'snapshot'      => [
                'company'  => $company->snapshot(),
                'currency' => Setting::get('currency_symbol', '$'),
                'by'       => ['name' => $user->name, 'job_title' => $user->job_title, 'role' => $user->role_label],
                'window'   => $win,
                'planned'  => $rows->contains(fn ($r) => $r['end']),
                'lines'    => $this->lines($rows),
                'totals'   => [
                    'stays'   => $rows->count(),
                    'billed'  => $shown['billed'],
                    'room'    => $shown['room'],
                    'extras'  => $shown['extras'],
                    'paid'    => $shown['paid'],
                    'owed'    => $shown['outstanding'],
                    'credit'  => $shown['credit'],
                    'due'     => $due,
                    'overdue' => $shown['overdue'],
                ],
            ],
        ]);
    }

    /** Somebody printed a saved page again: a row of its own, with the same company, filters and totals, pointing at the print that holds the page. */
    public function reprint(User $user, StatementPrint $print): StatementPrint
    {
        $first = $print->source();

        return StatementPrint::create([
            'reprint_of' => $first->id,
            'user_id'    => $user->id,
            'user_name'  => $user->name,
        ] + $first->only(['company_id', 'company_name', 'filters', 'filters_label', 'as_of', 'as_of_picked', 'stays', 'billed', 'paid', 'due']));
    }
}
