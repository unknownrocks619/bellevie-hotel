<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RecordsPayments;
use App\Http\Controllers\Controller;
use App\Models\BookingPayment;
use App\Models\Lead;
use App\Models\Setting;
use App\Services\PaymentProofs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payments recorded on a lead that has no booking (conference, food, services…), against its latest proforma and then its
 * invoice. Same methods, details and proofs as booking payments (BookingPayment). Permissions: leads.payment_record /
 * payment_proof / payment_delete; deleting a payment once the lead is invoiced is for super admins only.
 */
class LeadPaymentController extends Controller
{
    use RecordsPayments;

    public function __construct(private PaymentProofs $proofs) {}

    public function store(Request $request, Lead $lead)
    {
        if ($why = $lead->paymentBlocker()) {
            throw ValidationException::withMessages(['amount' => $why])->errorBag('payment');
        }
        [$attrs, $stored] = $this->paymentInput($request, $lead->balance(), 'leads');

        try {
            $payment = DB::transaction(function () use ($lead, $attrs) {
                // Lock the lead so two payments can't both fit in the same balance.
                $l = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
                if ($attrs['amount'] - $l->balance() > 0.009) {
                    throw ValidationException::withMessages(['amount' => 'The balance changed: reload the page.'])->errorBag('payment');
                }

                return $l->payments()->create($attrs);
            });
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored);
            }
            throw $e;
        }

        $cur = Setting::get('currency_symbol', '$');
        $lead->log('payment', "{$payment->methodLabel()} payment of {$cur}" . number_format((float) $payment->amount, 2) . ' recorded' . ($payment->reference ? " ({$payment->reference})" : ''));
        $lead->refresh();
        $msg = "{$payment->methodLabel()} payment of {$cur} " . number_format((float) $payment->amount, 2) . ' recorded.';
        $msg .= $lead->balance() > 0 ? " Balance due: {$cur} " . number_format($lead->balance(), 2) . '.' : ' Fully paid.';

        return redirect()->to(route('admin.leads.show', $lead) . '#lead-payments')->with('success', $msg);
    }

    public function edit(Lead $lead, BookingPayment $payment)
    {
        if ($refused = $this->refuseEdit($lead, $payment)) {
            return $refused;
        }

        return view('admin.payments.edit', [
            'payment'  => $payment,
            'paidOn'   => $payment->paid_at,
            'who'      => 'Lead ' . $lead->reference . ' · ' . ($lead->organization ?: $lead->contact_name),
            'action'   => route('admin.leads.payments.update', [$lead, $payment]),
            'back'     => route('admin.leads.show', $lead) . '#lead-payments',
            'proofUrl' => $payment->proof_public_id && auth()->user()->canRoute('admin.leads.payments.proof') ? route('admin.leads.payments.proof', [$lead, $payment]) : null,
            'module'   => 'leads',
        ]);
    }

    /** Correct a recorded payment ("Edit payments"). The old proof file is never deleted. */
    public function update(Request $request, Lead $lead, BookingPayment $payment)
    {
        if ($refused = $this->refuseEdit($lead, $payment)) {
            return $refused;
        }
        $was = (float) $payment->amount;
        [$attrs, $stored] = $this->paymentInput($request, $lead->balance() + $was, 'leads', $payment);

        try {
            DB::transaction(function () use ($lead, $payment, $attrs) {
                // Lock the lead so another payment can't take the same balance meanwhile.
                $l = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
                if ($attrs['amount'] - ($l->balance() + (float) $payment->fresh()->amount) > 0.009) {
                    throw ValidationException::withMessages(['amount' => 'The balance changed: reload the page.'])->errorBag('payment');
                }
                $payment->update($attrs);
            });
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored);
            }
            throw $e;
        }

        $lead->log('payment', "{$payment->methodLabel()} payment edited: " . $this->correctedAmount($was, (float) $payment->amount));

        return redirect()->to(route('admin.leads.show', $lead) . '#lead-payments')->with('success', 'Payment updated.');
    }

    private function refuseEdit(Lead $lead, BookingPayment $payment)
    {
        abort_unless($payment->lead_id === $lead->id, 404);
        if ($lead->isInvoiced() && !auth()->user()->isSuperAdmin()) {
            return redirect()->to(route('admin.leads.show', $lead) . '#lead-payments')->with('error', 'This lead is invoiced: only a super admin can edit one of its payments.');
        }

        return null;
    }

    /** Open the proof through a short-lived signed link (never a public URL). */
    public function proof(Lead $lead, BookingPayment $payment)
    {
        abort_unless($payment->lead_id === $lead->id && $payment->proof_public_id, 404);

        return redirect()->away($this->proofs->signedUrl($payment));
    }

    /** Remove a payment recorded by mistake (soft delete: it stays in History with its proof). */
    public function destroy(Lead $lead, BookingPayment $payment)
    {
        abort_unless($payment->lead_id === $lead->id, 404);
        if ($lead->isInvoiced() && !auth()->user()->isSuperAdmin()) {
            return back()->with('error', 'This lead is invoiced: only a super admin can remove one of its payments.');
        }
        $payment->forceFill(['deleted_by' => auth()->id()])->save();
        $payment->delete();
        $cur = Setting::get('currency_symbol', '$');
        $lead->log('payment', "{$payment->methodLabel()} payment of {$cur}" . number_format((float) $payment->amount, 2) . ' removed');

        return redirect()->to(route('admin.leads.show', $lead) . '#lead-payments')->with('success', 'Payment removed.');
    }
}
