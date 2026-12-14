<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Admin\Concerns\RecordsPayments;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Services\PaymentProofs;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Month-end settlement: what each company owes across all its guests, and one payment spread over many stays. */
class CompanyStatementController extends Controller
{
    use RecordsPayments;

    public function __construct(private PaymentProofs $proofs) {}

    private function stays(?Company $company = null)
    {
        return Stay::with(['room.building', 'company', 'charges', 'allocations.payment', 'factures'])
            ->where('status', '!=', 'cancelled')->where('status', '!=', 'reserved')
            ->when($company, fn ($q) => $q->where('company_id', $company->id), fn ($q) => $q->whereNotNull('company_id'));
    }

    public function index(Request $request)
    {
        $today = today();
        $rows = $this->stays()->get()->groupBy('company_id')->map(function ($stays) use ($today) {
            $figs = $stays->map(fn (Stay $s) => $s->figures($today));
            $lastPaid = $stays->flatMap->allocations->map->payment->filter()->max('paid_on');

            return [
                'company'     => $stays->first()->company,
                'open'        => $stays->where('status', 'in_house')->count(),
                'stays'       => $stays->count(),
                'billed'      => round($figs->sum('total'), 2),
                'paid'        => round($figs->sum('paid'), 2),
                'outstanding' => round($figs->sum(fn ($f) => max(0, $f['due'])), 2),
                'oldest'      => $stays->filter(fn ($s) => $s->figures($today)['due'] > 0.004)->min('arrival_date'),
                'last_paid'   => $lastPaid,
            ];
        })->filter(fn ($r) => $r['company'])->sortByDesc('outstanding')->values();

        if ($request->query('balance')) {
            $rows = $rows->filter(fn ($r) => $r['outstanding'] > 0.004)->values();
        }

        return view('admin.sheet.companies', [
            'rows'     => $rows,
            'currency' => Setting::get('currency_symbol', '$'),
            'totals'   => ['billed' => $rows->sum('billed'), 'paid' => $rows->sum('paid'), 'outstanding' => $rows->sum('outstanding')],
        ]);
    }

    public function show(Request $request, Company $company)
    {
        $asOf = $request->query('date') ? Carbon::parse($request->query('date'))->startOfDay() : today();
        $all = $request->boolean('all');
        $stays = $this->stays($company)->whereDate('arrival_date', '<=', $asOf)->orderBy('arrival_date')->get()
            ->map(fn (Stay $s) => ['stay' => $s, 'fig' => $s->figures($asOf)])
            ->filter(fn ($r) => $all || abs($r['fig']['due']) > 0.004 || $r['stay']->status === 'in_house')
            ->values();

        $payments = Payment::where('company_id', $company->id)->with('allocations.stay')->orderByDesc('paid_on')->orderByDesc('id')->limit(15)->get();

        return view('admin.sheet.company', [
            'company'  => $company,
            'asOf'     => $asOf,
            'all'      => $all,
            'rows'     => $stays,
            'payments' => $payments,
            'methods'  => Payment::methods(),
            'currency' => Setting::get('currency_symbol', '$'),
        ]);
    }

    /** One payment from the company, spread over its stays. The spread must add up to the amount received. */
    public function storePayment(Request $request, Company $company)
    {
        $today = today();
        $owing = $this->stays($company)->get()->mapWithKeys(fn (Stay $s) => [$s->id => max(0, $s->figures($today)['due'])]);
        [$attrs, $stored] = $this->paymentInput($request, round($owing->sum(), 2)); // errors go to the "payment" bag and reopen the dialog

        try {
            $request->validateWithBag('payment', ['apply' => ['required', 'array'], 'apply.*' => ['nullable', 'numeric', 'min:0']]);
            $apply = collect($request->input('apply'))->map(fn ($v) => round((float) $v, 2))->filter(fn ($v) => $v > 0);
            $stays = $this->stays($company)->whereIn('id', $apply->keys())->get()->keyBy('id');
            if ($apply->keys()->diff($stays->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['apply' => 'One of the stays does not belong to this company.'])->errorBag('payment');
            }
            if (abs($apply->sum() - $attrs['amount']) > 0.009) {
                throw ValidationException::withMessages(['apply' => 'The amounts applied to the stays (' . number_format($apply->sum(), 2) . ') must add up to the amount received (' . number_format($attrs['amount'], 2) . ').'])->errorBag('payment');
            }
            foreach ($apply as $id => $amount) {
                if ($amount > $owing[$id] + 0.009) {
                    throw ValidationException::withMessages(['apply' => "{$stays[$id]->guest_name} only owes " . number_format($owing[$id], 2) . '.'])->errorBag('payment');
                }
            }
            $attrs['paid_on'] = $attrs['paid_at'];
            unset($attrs['paid_at']);

            DB::transaction(function () use ($attrs, $company, $apply) {
                $payment = Payment::create($attrs + ['company_id' => $company->id]);
                foreach ($apply as $id => $amount) {
                    $payment->allocations()->create(['stay_id' => $id, 'amount' => $amount]);
                }
            });
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored); // the file went up first; the payment didn't happen
            }
            throw $e;
        }

        return redirect()->route('admin.sheet.companies.show', $company)->with('success', 'Payment of ' . Setting::get('currency_symbol', '$') . number_format($attrs['amount'], 2) . ' recorded across ' . $apply->count() . ' ' . ($apply->count() === 1 ? 'stay' : 'stays') . '.');
    }
}
