<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\BookingPayment;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The part of recording a payment that is the same on a booking and on a lead: validate the method's fields (errors in the
 * "payment" bag, which reopens the dialog), refuse more than the balance, build the `details` / reference / bank / holder
 * columns and upload the proof first. Needs `$this->proofs` (App\Services\PaymentProofs). Correcting a recorded payment
 * (`$editing`) goes through the same rules.
 */
trait RecordsPayments
{
    /** A corrected payment's money for History: "$400.00 → $500.00", or just "$400.00" when it did not change. */
    protected function correctedAmount(float $was, float $now): string
    {
        $money = fn (float $v) => Setting::get('currency_symbol', '$') . number_format($v, 2);

        return abs($was - $now) < 0.005 ? $money($now) : $money($was) . ' → ' . $money($now);
    }

    /**
     * `$module` is the permission module the payment is recorded under ('bookings', 'leads' or 'sheet'): the proof is required when
     * that person has its "Require proof of payment" extra ticked (User::mustAttachProof), and optional otherwise, for every method.
     *
     * @return array{0: array, 1: array} [attributes for BookingPayment::create (without the owner key), the stored proof columns
     *                                    to forget again if saving fails]
     */
    protected function paymentInput(Request $request, float $balance, string $module, ?Model $editing = null): array
    {
        $method = (string) $request->input('method');
        $request->validateWithBag('payment', [
            'method'  => ['required', Rule::in(array_keys(BookingPayment::METHODS))],
            'amount'  => 'required|numeric|min:0.01|max:99999999',
            'paid_at' => 'required|date|before_or_equal:today',
            // a proof already on the payment counts: it is asked for again only when there is none
            ...BookingPayment::rules($method, $request->user()?->mustAttachProof($module) && !$editing?->proof_public_id, $editing),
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
            $why = $editing
                ? "This payment can be at most {$cur} " . number_format($balance, 2) . ': what is still due plus what it already covers.'
                : "That is more than the balance due ({$cur} " . number_format($balance, 2) . ').';
            throw ValidationException::withMessages(['amount' => $why])->errorBag('payment');
        }

        $def = BookingPayment::METHODS[$method];
        $details = [];
        // Without details of its own (imported), what a corrected payment shows in the lists is kept.
        $bare = $editing && $editing->method === $method && !array_filter((array) $editing->details);
        $columns = [];
        foreach (['reference', 'bank_name', 'account_holder'] as $column) {
            $columns[$column] = $bare ? $editing->$column : null;
        }
        foreach ($def['fields'] as $key => $f) {
            $v = trim((string) $request->input("details.$key", ''));
            $details[$key] = $v === '' ? null : $v;
            if (!empty($f['column']) && $v !== '') {
                $columns[$f['column']] = mb_substr($v, 0, $f['column'] === 'reference' ? 120 : 160);
            }
        }
        if ($bare && !array_filter($details)) {
            $details = $editing->details;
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
            'method'  => $method,
            'amount'  => $amount,
            'paid_at' => $request->input('paid_at'),
            'details' => $details,
        ] + ($editing ? [] : ['created_by' => auth()->id()]), $stored];   // who recorded it never changes
    }
}
