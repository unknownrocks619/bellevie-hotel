<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use App\Services\Transactions;
use Illuminate\Http\Request;

/** Transactions menu: every payment recorded in the system, with filters, sorting and totals. Read-only. */
class TransactionController extends Controller
{
    public function __construct(private Transactions $tx) {}

    public function index(Request $request)
    {
        $f = $this->tx->filters($request);
        $rows = $this->tx->sorted($this->tx->filtered($f), $f)->paginate(Transactions::PER_PAGE)->withQueryString();

        return view('admin.transactions.index', [
            'f'        => $f,
            'rows'     => $rows,
            'summary'  => $this->tx->summary($f),
            'applied'  => $this->tx->appliedTo($rows->items()),
            'currency' => Setting::get('currency_symbol', '$'),
            'companies' => Company::withTrashed()->whereIn('id', $this->tx->base()->whereNotNull('t.company_id')->distinct()->pluck('t.company_id'))->orderBy('name')->get(['id', 'name']),
            'users'    => User::whereIn('id', $this->tx->base()->whereNotNull('t.created_by')->distinct()->pluck('t.created_by'))->orderBy('name')->get(['id', 'name']),
            'methods'  => collect(BookingPayment::METHODS)->map(fn ($m) => $m['label']),
            'periods'  => Transactions::PERIODS,
            'filtered' => collect($f)->except(['sort', 'dir'])->filter(fn ($v) => $v !== '')->isNotEmpty(),
        ]);
    }

    /** The filtered, sorted list as a spreadsheet (no paging). */
    public function csv(Request $request)
    {
        $f = $this->tx->filters($request);
        $q = $this->tx->sorted($this->tx->filtered($f), $f);
        $name = 'transactions-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($q) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Source', 'Record', 'Party', 'Company', 'Method', 'Reference', 'Bank', 'Account holder', 'Invoice', 'Amount', 'Proof', 'Recorded by', 'Recorded at', 'Imported from Google Sheet']);
            foreach ($q->cursor() as $r) {
                fputcsv($out, [substr((string) $r->paid_on, 0, 10), Transactions::sourceLabel($r->kind), $r->party_ref, $r->party, $r->company_name, Transactions::methodLabel($r->method), $r->reference, $r->bank_name, $r->account_holder,
                    $r->invoice_number, number_format((float) $r->amount, 2, '.', ''), $r->has_proof ? 'yes' : 'no', $r->by_name, $r->created_at, $r->from_sheet ? 'yes' : '']);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
