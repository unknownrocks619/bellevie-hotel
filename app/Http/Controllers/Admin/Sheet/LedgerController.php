<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Admin\Concerns\RecordsPayments;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Facture;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Services\HistoryRecorder;
use App\Services\PaymentProofs;
use App\Services\Sheet\PaymentCorrection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Entries on a stay: extra charges, payments and facture numbers. */
class LedgerController extends Controller
{
    use RecordsPayments, ReturnsToSheet;

    public function __construct(private PaymentProofs $proofs) {}

    /** What went into this stay's History entry: the words, and the stay it belongs to (so it shows in that guest's history). */
    private function note(Stay $stay, string $text): void
    {
        $history = app(HistoryRecorder::class);
        $history->describeAs($text . ' (' . $stay->displayName() . ', room ' . ($stay->room->number ?? '?') . ')');
        $history->subjectAs($stay);
    }

    private function money($amount): string
    {
        return number_format((float) $amount, 2);
    }

    public function storeCharge(Request $request, Stay $stay)
    {
        $data = $request->validate([
            'kind'        => ['required', Rule::in(array_keys(Stay::KINDS))],
            'amount'      => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'charged_on'  => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:200'],
        ]);
        $stay->charges()->create($data + ['created_by' => $request->user()->id]);
        $this->note($stay, 'Added a ' . Str::lower(Stay::KINDS[$data['kind']]['label']) . ' charge of ' . $this->money($data['amount']) . ' dated ' . Carbon::parse($data['charged_on'])->format('d/m') . (filled($data['description'] ?? null) ? ': ' . $data['description'] : ''));

        return $this->backToSheet($request, $stay, 'charge')->with('success', Stay::KINDS[$data['kind']]['label'] . ' charge added.');
    }

    public function destroyCharge(Request $request, Charge $charge)
    {
        $stay = $charge->stay;
        $charge->delete();
        $this->note($stay, 'Removed the ' . Str::lower(Stay::KINDS[$charge->kind]['label'] ?? $charge->kind) . ' charge of ' . $this->money($charge->amount) . ' dated ' . $charge->charged_on->format('d/m'));

        return $this->backToSheet($request, $stay)->with('success', 'Charge removed.');
    }

    public function storePayment(Request $request, Stay $stay)
    {
        // A guest may pay ahead (a deposit), so there is no cap at what is due now; the trait is given a ceiling that never bites.
        // Recorded against an invoice, it can't be more than that invoice still asks of this stay.
        $against = null;
        if ($request->filled('invoice_id')) {
            $against = app(\App\Services\StayBilling::class)->openInvoices($stay)->firstWhere('id', (int) $request->input('invoice_id'));
            if (!$against) {
                return $this->backToSheet($request, $stay, 'payment')->withErrors(['invoice_id' => 'That invoice asks nothing more of this guest.'], 'payment')->withInput();
            }
        }
        try {
            $share = $this->shareInput($request, $stay, $against);   // "Share with other rooms": stay id => amount (needs the split extra)
            [$attrs, $stored] = $this->paymentInput($request, $against['remaining'] ?? 99999999, 'sheet');
        } catch (ValidationException $e) {
            return $this->backToSheet($request, $stay, 'payment')->withErrors($e->errors(), 'payment')->withInput();
        }
        $attrs['paid_on'] = $attrs['paid_at'];
        unset($attrs['paid_at']);
        if ($share && array_sum($share) - (float) $attrs['amount'] > 0.009) {
            $stored && $this->proofs->forget($stored);

            return $this->backToSheet($request, $stay, 'payment')->withErrors(['share' => 'The shares add up to more than the payment (' . $this->money($attrs['amount']) . ').'], 'payment')->withInput();
        }

        try {
            DB::transaction(function () use ($attrs, $stay, $against, $share) {
                $payment = Payment::create($attrs + ['invoice_id' => $against['id'] ?? null]);
                // What the other rooms take comes off this room's share; this room keeps the rest (nothing is created when it keeps none).
                $keeps = round((float) $attrs['amount'] - array_sum($share), 2);
                if ($keeps > 0.004 || !$share) {
                    $payment->allocations()->create(['stay_id' => $stay->id, 'amount' => $keeps]);
                }
                foreach ($share as $otherId => $amount) {
                    $payment->allocations()->create(['stay_id' => $otherId, 'amount' => $amount]);
                }
            });
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored);
            }
            throw $e;
        }

        // A payment takes the REFUND label (or any hand-picked one) off the row, unless it was recorded under a custom status with the "record payment" trigger.
        $under = \App\Models\Sheet\Status::byId((int) $request->input('pay_status'));
        $under = $under && $under->kind === 'payment' && $under->is_active && $under->trigger_key === 'record_payment' && !$under->isSystem() ? $under : null;
        \App\Services\Sheet\Refunds::afterPayment($stay, $under);

        $sharedWith = '';
        if ($share) {
            $others = Stay::with('room')->whereIn('id', array_keys($share))->get()->keyBy('id');
            $sharedWith = ', shared with ' . collect($share)->map(fn ($amt, $id) => 'room ' . ($others[$id]->room->number ?? '?') . ' (' . $this->money($amt) . ')')->implode(', ');
            foreach ($others as $other) {
                \App\Services\Sheet\Refunds::afterPayment($other);   // money has come to that room as well
                app(HistoryRecorder::class)->log('sheet', 'create', 'store', 'Received ' . $this->money($share[$other->id]) . ' of a ' . $this->money($attrs['amount']) . ' payment recorded on room ' . ($stay->room->number ?? '?')
                    . ($attrs['method'] ?? null ? ' (' . $attrs['method'] . ')' : '') . ($attrs['reference'] ? ' ' . $attrs['reference'] : '') . ' (' . $other->displayName() . ', room ' . ($other->room->number ?? '?') . ')', $request, $other);
            }
        }
        $this->note($stay, 'Recorded a payment of ' . $this->money($attrs['amount']) . ($attrs['method'] ?? null ? ' (' . $attrs['method'] . ')' : '') . ($against ? ' against invoice ' . $against['number'] : '') . $sharedWith);

        return $this->backToSheet($request, $stay, 'payment')->with('success', 'Payment recorded' . ($against ? ' against invoice ' . $against['number'] : '') . '.');
    }

    /**
     * "Share with other rooms" of the Record payment dialogue: stay id => amount of the payment that belongs to another room. Empty when
     * nothing is shared. Needs the opt-in "Split payments between rooms" extra; never on a payment against an invoice (it settles that invoice
     * for this guest).
     *
     * @throws ValidationException (error bag "payment", key "share")
     */
    private function shareInput(Request $request, Stay $stay, ?array $against): array
    {
        $out = [];
        foreach ((array) $request->input('share', []) as $id => $v) {
            $v = round((float) $v, 2);
            if ($v > 0.004) {
                $out[(int) $id] = $v;
            }
        }
        if (!$out) {
            return [];
        }
        $fail = fn (string $m) => ValidationException::withMessages(['share' => $m])->errorBag('payment');
        if (!$request->user()->canRoute('admin.sheet.payments.split')) {
            throw $fail('You are not allowed to split a payment between rooms.');
        }
        if ($against) {
            throw $fail('A payment recorded against an invoice cannot be shared with other rooms.');
        }
        if (isset($out[$stay->id])) {
            throw $fail('This room is the one paying: what it keeps is what is left after the other rooms.');
        }
        if (Stay::whereIn('id', array_keys($out))->count() !== count($out)) {
            throw $fail('One of those rooms is no longer on the sheet.');
        }
        $amount = round((float) $request->input('amount'), 2);
        if ($amount > 0 && array_sum($out) - $amount > 0.009) {
            throw $fail('The shares add up to more than the payment (' . $this->money($amount) . ').');
        }

        return $out;
    }

    public function editPayment(Request $request, Payment $payment, PaymentCorrection $correction)
    {
        abort_if($payment->isRefund() || $payment->company_id, 404);
        $lines = $correction->lines($payment);
        $stay = $this->editedFrom($request, $lines);

        return view('admin.payments.edit', [
            'payment'  => $payment,
            'paidOn'   => $payment->paid_on,
            'who'      => $stay ? $stay->displayName() . ', room ' . ($stay->room->number ?? '?') : 'Daily Sheet',
            'action'   => route('admin.sheet.payments.update', $payment),
            'back'     => $request->query('_back') && str_starts_with((string) $request->query('_back'), '/admin/sheet') ? $request->query('_back') : route('admin.sheet.index', $stay ? ['open' => $stay->id] : []),
            'proofUrl' => $payment->hasProof() && $request->user()->canRoute('admin.sheet.payments.proof') ? route('admin.sheet.payments.proof', $payment) : null,
            'module'   => 'sheet',
            'historyRecord' => $stay ?: false,   // edits are filed under the guest, so that is the History tab
            'lines'    => $correction->spreads($payment, $lines) ? $lines : null,
            'hidden'   => ['_back' => $request->query('_back'), '_stay' => $stay?->id],
        ]);
    }

    /** Correct a recorded guest payment ("Edit payments"): the old proof file is never deleted, History keeps the old values. */
    public function updatePayment(Request $request, Payment $payment, PaymentCorrection $correction)
    {
        abort_if($payment->isRefund() || $payment->company_id, 404);
        $stay = $this->editedFrom($request, $correction->lines($payment));
        $was = (float) $payment->amount;
        // no ceiling: a guest may pay ahead (the rooms' own limits, against an invoice, are checked when saving)
        [$attrs, $stored] = $this->paymentInput($request, 99999999, 'sheet', $payment);
        try {
            $changes = $correction->save($payment, $attrs, $request->input('apply'));
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored);
            }
            throw $e;
        }

        $symbol = Setting::get('currency_symbol', '$');
        $share = fn (array $change) => $symbol . $this->money($change['from']) . ' → ' . $symbol . $this->money($change['to']);
        $what = 'Edited a payment: ' . $this->correctedAmount($was, (float) $attrs['amount']) . ' (' . mb_strtolower($payment->fresh()->methodLabel()) . '), paid on ' . \Illuminate\Support\Carbon::parse($attrs['paid_at'])->format('d/m');
        foreach ($changes as $id => $change) {
            if ($stay && $id === $stay->id) {
                abs($change['to'] - (float) $attrs['amount']) > 0.004 && $what .= ', this room ' . $share($change);
                continue;
            }
            // every other room whose share moved says so in its own History
            app(HistoryRecorder::class)->log('sheet', 'edit', 'update', 'Share of an edited payment: ' . $share($change) . ' (' . $change['stay']->displayName() . ', room ' . ($change['stay']->room->number ?? '?') . ')', $request, $change['stay']);
        }
        $stay && $this->note($stay, $what);

        return $this->backToSheet($request, $stay, 'payment')->with('success', 'Payment updated.');
    }

    /** The guest the Edit button was pressed on (the first room of the payment when that is not given). */
    private function editedFrom(Request $request, \Illuminate\Support\Collection $lines): ?Stay
    {
        return ($lines->get((int) $request->input('_stay')) ?? $lines->first())['stay'] ?? null;
    }

    /** Open a payment's proof through a short-lived signed link (never a public URL). */
    public function proof(Payment $payment)
    {
        abort_unless($payment->hasProof(), 404);

        return redirect()->away($this->proofs->signedLink($payment->proof_public_id, (string) $payment->proof_format, $payment->proof_resource_type ?: 'image'));
    }

    public function destroyPayment(Request $request, Payment $payment)
    {
        // A payment that money was paid back from keeps its refunds: remove those first, so the figures never count the same money twice.
        if (\App\Models\Sheet\RefundSource::where('payment_id', $payment->id)->exists()) {
            return $this->backToSheet($request, $payment->allocations()->first()?->stay)->with('error', 'Part of this payment was refunded. Remove the refund first.');
        }
        $stay = $payment->allocations()->orderBy('id')->first()?->stay;
        $sharedRooms = $payment->company_id || $payment->isRefund() ? collect() : $payment->allocations()->with('stay.room')->get()->pluck('stay')->filter()->unique('id')->reject(fn ($s) => $stay && $s->id === $stay->id);
        $payment->delete(); // its allocations go with it
        foreach ($sharedRooms as $other) {   // a payment shared between rooms goes from every room: each of them says so in its History
            app(HistoryRecorder::class)->log('sheet', 'delete', 'destroy', 'Removed a payment of ' . $this->money($payment->amount) . ($payment->method ? ' (' . $payment->method . ')' : '') . ' that was shared with this room (' . $other->displayName() . ', room ' . ($other->room->number ?? '?') . ')', $request, $other);
        }
        // Removing a refund takes the REFUND label off the row again (the money is counted as paid once more).
        if ($stay && $payment->isRefund() && $stay->payment_status_id && \App\Models\Sheet\Status::byId((int) $stay->payment_status_id)?->trigger_key === 'refund') {
            $stay->update(['payment_status_id' => null]);
        }
        $stay && $this->note($stay, 'Removed a payment of ' . $this->money($payment->amount) . ($payment->method ? ' (' . $payment->method . ')' : '') . ' paid on ' . $payment->paid_on?->format('d/m'));

        return $this->backToSheet($request, $payment->company_id ? null : $stay)->with('success', 'Payment removed.');
    }

    public function storeFacture(Request $request, Stay $stay)
    {
        $data = $request->validate([
            'number'    => ['required', 'string', 'max:60'],
            'amount'    => ['nullable', 'numeric', 'min:0'],
            'issued_on' => ['nullable', 'date'],
            'note'      => ['nullable', 'string', 'max:255'],
        ]);
        $stay->factures()->create($data + ['created_by' => $request->user()->id]);
        $this->note($stay, "Added facture {$data['number']}");

        return $this->backToSheet($request, $stay, 'facture')->with('success', "Facture {$data['number']} added.");
    }

    public function destroyFacture(Request $request, Facture $facture)
    {
        $stay = $facture->stay;
        $facture->delete();
        $this->note($stay, "Removed facture {$facture->number}");

        return $this->backToSheet($request, $stay)->with('success', 'Facture removed.');
    }
}
