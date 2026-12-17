<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\BookingPayment;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The part of recording a payment that is the same on a booking and on a lead: validate the method's fields (errors in the
 * "payment" bag, which reopens the dialog), refuse more than the balance, build the `details` / reference / bank / holder
 * columns and upload the proof first. Needs `$this->proofs` (App\Services\PaymentProofs).
 */
trait RecordsPayments
{
    /**
     * `$module` is the permission module the payment is recorded under ('bookings', 'leads' or 'sheet'): the proof is required when
     * that person has its "Require proof of payment" extra ticked (User::mustAttachProof), and optional otherwise, for every method.
     *
     * @return array{0: array, 1: array} [attributes for BookingPayment::create (without the owner key), the stored proof columns
     *                                    to forget again if saving fails]
     */
    protected function paymentInput(Request $request, float $balance, string $module): array
    {
        $method = (string) $request->input('method');
        $request->validateWithBag('payment', [
            'method'  => ['required', Rule::in(array_keys(BookingPayment::METHODS))],
            'amount'  => 'required|numeric|min:0.01|max:99999999',
            'paid_at' => 'required|date|before_or_equal:today',
            ...BookingPayment::rules($method, (bool) $request->user()?->mustAttachProof($module)),
        ], [
            'paid_at.before_or_equal' => 'The payment date can\'t be in the future.',
            'details.*.in'            => 'Pick one of the banks set up in Settings → Payments.',
            'proof.required'          => 'Attach the proof of payment (a photo or PDF of the receipt, cheque or transfer slip). It is required for you.',
            'proof.mimes'             => 'The proof must be a photo (JPG, PNG, WebP, HEIC) or a PDF.',
            'proof.max'               => 'The proof can be up to ' . (BookingPayment::PROOF_MAX_KB / 1024) . ' MB.',
        ], BookingPayment::attributeNames($method) + ['paid_at' => 'payment date']);

        $amount = round((float) $request->input('amount'), 2);
        if ($amount - $balance > 0.009) {
            $cur = Setting::get('currency_symbol', '$');
            throw ValidationException::withMessages(['amount' => "That is more than the balance due ({$cur} " . number_format($balance, 2) . ').'])->errorBag('payment');
        }

        $def = BookingPayment::METHODS[$method];
        $details = [];
        $columns = ['reference' => null, 'bank_name' => null, 'account_holder' => null];
        foreach ($def['fields'] as $key => $f) {
            $v = trim((string) $request->input("details.$key", ''));
            $details[$key] = $v === '' ? null : $v;
            if (!empty($f['column']) && $v !== '') {
                $columns[$f['column']] = mb_substr($v, 0, $f['column'] === 'reference' ? 120 : 160);
            }
        }

        // The proof goes up first: when it is required, a payment never exists without it.
        $stored = [];
        if ($request->hasFile('proof')) {
            try {
                $stored = $this->proofs->store($request->file('proof'));
            } catch (\Throwable $e) {
                report($e);
                throw ValidationException::withMessages(['proof' => 'The proof couldn\'t be uploaded (' . $e->getMessage() . '). Try again.'])->errorBag('payment');
            }
        }

        return [$columns + $stored + [
            'method'     => $method,
            'amount'     => $amount,
            'paid_at'    => $request->input('paid_at'),
            'details'    => $details,
            'created_by' => auth()->id(),
        ], $stored];
    }
}
