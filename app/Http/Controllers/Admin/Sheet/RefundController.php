<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\BookingPayment;
use App\Models\Sheet\Stay;
use App\Services\HistoryRecorder;
use App\Services\PaymentProofs;
use App\Services\Sheet\Refunds;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Refunding a guest on the Daily Sheet: money paid back, from the Refund dialogue that the REFUND payment status opens. Needs the opt-in
 * "Refund payments" extra. Pick the payments to take it from and the amount can't be more than what is left on them; pick none and any
 * amount can be typed. A reason is required, a proof (photo or PDF) is optional. See App\Services\Sheet\Refunds for how it is stored.
 */
class RefundController extends Controller
{
    use ReturnsToSheet;

    public function __construct(private PaymentProofs $proofs, private Refunds $refunds) {}

    /** What the dialogue shows for a guest: the payments money can still be paid back from. */
    public function config(Stay $stay)
    {
        $stay->loadMissing('room');

        return response()->json($this->refunds->config($stay) + ['currency' => \App\Models\Setting::get('currency_symbol', '$')]);
    }

    public function store(Request $request, Stay $stay)
    {
        $stay->loadMissing('room');
        $rows = $this->refunds->refundable($stay)->keyBy('id');

        // The method's own fields are the ones Record payment asks for (cash: a receipt / voucher number; cheque: number, bank, who it was issued to, date).
        // The proof stays optional here whatever the person's "Require proof of payment" tick says: the refund asks for it only if it is there.
        $method = (string) $request->input('method');
        $v = Validator::make($request->all(), array_merge([
            'payments'    => ['nullable', 'array'],
            'payments.*'  => ['integer'],
            'amount'      => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'method'      => ['required', Rule::in(array_keys(BookingPayment::METHODS))],
            'refunded_on' => ['required', 'date', 'before_or_equal:today'],
            'reason'      => ['required', 'string', 'min:3', 'max:500'],
            'received_by' => ['required', 'string', 'min:2', 'max:120'],
            'signature'   => ['nullable', 'string', 'max:450000', fn ($a, $val, $fail) => Refunds::validSignature($val) ?: $fail('The signature could not be read. Clear it and have it signed again.')],
            'proof'       => ['nullable', 'file', 'mimes:' . BookingPayment::PROOF_MIMES, 'max:' . BookingPayment::PROOF_MAX_KB],
        ], BookingPayment::rules($method, false)), [
            'received_by.required'         => 'Say who received the money.',
            'received_by.min'              => 'Say who received the money.',
            'signature.max'                => 'The signature is too big. Clear it and have it signed again.',
            'details.*.in'                 => 'Pick one of the banks set up in Settings → Payments.',
            'amount.required'              => 'Type how much is paid back.',
            'amount.min'                   => 'The refund must be more than zero.',
            'reason.required'              => 'Say why the money is paid back.',
            'reason.min'                   => 'Say why the money is paid back.',
            'refunded_on.before_or_equal'  => 'The refund date can\'t be in the future.',
            'proof.mimes'                  => 'The proof must be a photo (JPG, PNG, WebP, HEIC) or a PDF.',
            'proof.max'                    => 'The proof can be up to ' . (BookingPayment::PROOF_MAX_KB / 1024) . ' MB.',
        ], ['refunded_on' => 'refund date', 'reason' => 'reason', 'proof' => 'proof', 'received_by' => 'received by'] + Refunds::attributeNames($method));

        $chosen = collect($request->input('payments', []))->map(fn ($id) => (int) $id)->unique()->values();
        $amount = round((float) $request->input('amount'), 2);
        $v->after(function ($v) use ($chosen, $rows, $amount, $request) {
            $cur = \App\Models\Setting::get('currency_symbol', '$');
            // A handover of money needs a trace of who took it: the signature drawn on the screen, or the signed paper receipt as the proof.
            if (!$request->filled('signature') && !$request->hasFile('proof') && !$v->errors()->has('signature') && !$v->errors()->has('proof')) {
                $v->errors()->add('signature', 'Have the guest sign on the screen, or attach the signed receipt as the proof.');
            }
            if ($chosen->contains(fn ($id) => !$rows->has($id))) {
                $v->errors()->add('payments', 'One of those payments is not on this guest.');

                return;
            }
            if ($chosen->isNotEmpty() && !$v->errors()->has('amount')) {
                $cap = round((float) $chosen->sum(fn ($id) => $rows[$id]['left']), 2);
                if ($cap <= 0.004) {
                    $v->errors()->add('payments', 'Everything on the chosen payments has already been refunded.');
                } elseif ($amount - $cap > 0.009) {
                    $v->errors()->add('amount', "That is more than the chosen payments can give back ({$cur}" . number_format($cap, 2) . ').');
                }
            }
        });
        if ($v->fails()) {
            return $this->backToSheet($request, $stay, 'payment')->withErrors($v, 'refund')->withInput();
        }

        // The proof goes up first, so a refund never exists without a proof that was sent with it.
        $stored = [];
        if ($request->hasFile('proof')) {
            try {
                $stored = $this->proofs->store($request->file('proof'));
            } catch (\Throwable $e) {
                report($e);

                return $this->backToSheet($request, $stay, 'payment')->withErrors(['proof' => 'The proof couldn\'t be uploaded (' . $e->getMessage() . '). Try again.'], 'refund')->withInput();
            }
        }

        try {
            $this->refunds->record($stay, $amount, $chosen->all(), $method, (string) $request->input('refunded_on'), trim((string) $request->input('reason')), $stored, $request->user()->id, Refunds::paymentFields($method, (array) $request->input('details', [])), [
                'by' => trim((string) $request->input('received_by')), 'signature' => $request->filled('signature') ? (string) $request->input('signature') : null,
            ]);
        } catch (\Throwable $e) {
            $stored && $this->proofs->forget($stored);
            throw $e;
        }

        $history = app(HistoryRecorder::class);
        $history->describeAs('Refunded ' . Refunds::money($amount) . ' by ' . mb_strtolower(BookingPayment::METHODS[$method]['label']) . ', received by ' . trim((string) $request->input('received_by')) . ' (' . trim((string) $request->input('reason')) . ') (' . $stay->displayName() . ', room ' . ($stay->room->number ?? '?') . ')');
        $history->subjectAs($stay);

        return $this->backToSheet($request, $stay, 'payment')->with('success', 'Refund of ' . Refunds::money($amount) . ' recorded for ' . $stay->guest_name . '.');
    }
}
