<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\RecordsPayments;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Setting;
use App\Services\HistoryRecorder;
use App\Services\PaymentProofs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Payments recorded on a booking (several per booking), with each method's details and the proof, and the
 * booking's company. Permissions: bookings.payment_record / payment_proof / payment_delete, bookings.edit (company).
 */
class BookingPaymentController extends Controller
{
    use RecordsPayments;

    public function __construct(private PaymentProofs $proofs) {}

    public function store(Request $request, Booking $booking)
    {
        if ($booking->payment_status === 'refunded') {
            throw ValidationException::withMessages(['amount' => 'This booking is marked refunded. Clear "Refunded" first to record a payment.'])->errorBag('payment');
        }
        if ($why = $booking->exemptionProblem()) {
            throw ValidationException::withMessages(['amount' => $why])->errorBag('payment');
        }
        [$attrs, $stored] = $this->paymentInput($request, $booking->balance(), 'bookings');
        $amount = $attrs['amount'];

        try {
            $payment = DB::transaction(function () use ($booking, $attrs) {
                $p = $booking->payments()->create($attrs);
                $booking->refreshPaymentStatus();

                return $p;
            });
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored);
            }
            throw $e;
        }

        $cur = Setting::get('currency_symbol', '$');
        $booking->refresh();
        $msg = "{$payment->methodLabel()} payment of {$cur} " . number_format($amount, 2) . ' recorded.';
        $msg .= $booking->balance() > 0 ? " Balance due: {$cur} " . number_format($booking->balance(), 2) . '.' : ' Fully paid.';

        return redirect()->to(route('admin.bookings.show', $booking) . '#payments')->with('success', $msg);
    }

    public function edit(Booking $booking, BookingPayment $payment)
    {
        if ($refused = $this->refuseEdit($booking, $payment)) {
            return $refused;
        }

        return view('admin.payments.edit', [
            'payment'  => $payment,
            'paidOn'   => $payment->paid_at,
            'who'      => 'Booking ' . $booking->booking_reference . ' · ' . trim($booking->guest_first_name . ' ' . $booking->guest_last_name),
            'action'   => route('admin.bookings.payments.update', [$booking, $payment]),
            'back'     => route('admin.bookings.show', $booking) . '#payments',
            'proofUrl' => $payment->proof_public_id && auth()->user()->canRoute('admin.bookings.payments.proof') ? route('admin.bookings.payments.proof', [$booking, $payment]) : null,
            'module'   => 'bookings',
        ]);
    }

    /** Correct a recorded payment ("Edit payments"). The old proof file is never deleted; History keeps the old values. */
    public function update(Request $request, Booking $booking, BookingPayment $payment)
    {
        if ($refused = $this->refuseEdit($booking, $payment)) {
            return $refused;
        }
        $was = (float) $payment->amount;
        [$attrs, $stored] = $this->paymentInput($request, $booking->balance() + $was, 'bookings', $payment);

        try {
            DB::transaction(function () use ($booking, $payment, $attrs) {
                $payment->update($attrs);
                $booking->refreshPaymentStatus();
            });
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored);
            }
            throw $e;
        }

        $history = app(HistoryRecorder::class);
        $history->describeAs("Edited a {$payment->methodLabel()} payment on booking {$booking->booking_reference}: " . $this->correctedAmount($was, (float) $payment->amount));
        $history->subjectAs($booking);

        return redirect()->to(route('admin.bookings.show', $booking) . '#payments')->with('success', 'Payment updated.');
    }

    private function refuseEdit(Booking $booking, BookingPayment $payment)
    {
        abort_unless($payment->booking_id === $booking->id, 404);
        if ($booking->isInvoiced() && !auth()->user()->isSuperAdmin()) {
            return redirect()->to(route('admin.bookings.show', $booking) . '#payments')->with('error', 'This booking is invoiced: only a super admin can edit one of its payments.');
        }

        return null;
    }

    /** Open the proof through a short-lived signed link (never a public URL). */
    public function proof(Booking $booking, BookingPayment $payment)
    {
        abort_unless($payment->booking_id === $booking->id && $payment->proof_public_id, 404);

        return redirect()->away($this->proofs->signedUrl($payment));
    }

    /** Remove a payment recorded by mistake (soft delete: it stays in History with its proof). */
    public function destroy(Booking $booking, BookingPayment $payment)
    {
        abort_unless($payment->booking_id === $booking->id, 404);
        if ($booking->isInvoiced() && !auth()->user()->isSuperAdmin()) {
            return back()->with('error', 'This booking is invoiced: only a super admin can remove one of its payments.');
        }
        DB::transaction(function () use ($booking, $payment) {
            $payment->forceFill(['deleted_by' => auth()->id()])->save();
            $payment->delete();
            $booking->refreshPaymentStatus();
        });

        return redirect()->to(route('admin.bookings.show', $booking) . '#payments')->with('success', 'Payment removed.');
    }

    /** Link the booking to a company (or none). Changing it takes the stay out of the collation queue. */
    public function company(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')->where('is_active', true)],
        ], ['company_id.exists' => 'Pick an active company.']);
        $booking->assertNotInvoiced();
        if ($booking->tax_exempt && (int) $booking->company_id !== (int) ($data['company_id'] ?? 0)) {
            return back()->with('error', 'This stay is tax exempt through its company. Turn the exemption off before changing the company.');
        }

        $id = $data['company_id'] ?? null;
        if ((int) $booking->company_id === (int) $id) {
            return back()->with('success', 'Company unchanged.');
        }
        $booking->update(['company_id' => $id, 'collate_queued_at' => null, 'collate_queued_by' => null]);
        $name = $id ? Company::find($id)->name : null;

        return back()->with('success', $name ? "Booking billed to {$name}." : 'Company removed from this booking.');
    }
}
