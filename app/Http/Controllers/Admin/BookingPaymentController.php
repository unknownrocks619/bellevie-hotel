<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Setting;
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
    public function __construct(private PaymentProofs $proofs) {}

    public function store(Request $request, Booking $booking)
    {
        $method = (string) $request->input('method');
        $request->validateWithBag('payment', [
            'method'  => ['required', Rule::in(array_keys(BookingPayment::METHODS))],
            'amount'  => 'required|numeric|min:0.01|max:99999999',
            'paid_at' => 'required|date|before_or_equal:today',
            ...BookingPayment::rules($method),
        ], [
            'paid_at.before_or_equal' => 'The payment date can\'t be in the future.',
            'details.*.in'            => 'Pick one of the banks set up in Settings → Payments.',
            'proof.mimes'             => 'The proof must be a photo (JPG, PNG, WebP, HEIC) or a PDF.',
            'proof.max'               => 'The proof can be up to ' . (BookingPayment::PROOF_MAX_KB / 1024) . ' MB.',
        ], BookingPayment::attributeNames($method) + ['paid_at' => 'payment date']);

        if ($booking->payment_status === 'refunded') {
            throw ValidationException::withMessages(['amount' => 'This booking is marked refunded. Clear "Refunded" first to record a payment.'])->errorBag('payment');
        }
        $amount = round((float) $request->input('amount'), 2);
        $balance = $booking->balance();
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

        try {
            $payment = DB::transaction(function () use ($booking, $method, $amount, $request, $details, $columns, $stored) {
                $p = $booking->payments()->create($columns + $stored + [
                    'method'     => $method,
                    'amount'     => $amount,
                    'paid_at'    => $request->input('paid_at'),
                    'details'    => $details,
                    'created_by' => auth()->id(),
                ]);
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

        $id = $data['company_id'] ?? null;
        if ((int) $booking->company_id === (int) $id) {
            return back()->with('success', 'Company unchanged.');
        }
        $booking->update(['company_id' => $id, 'collate_queued_at' => null, 'collate_queued_by' => null]);
        $name = $id ? Company::find($id)->name : null;

        return back()->with('success', $name ? "Booking billed to {$name}." : 'Company removed from this booking.');
    }
}
