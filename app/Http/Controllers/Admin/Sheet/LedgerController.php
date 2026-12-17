<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Admin\Concerns\RecordsPayments;
use App\Http\Controllers\Controller;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Facture;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Services\HistoryRecorder;
use App\Services\PaymentProofs;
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
            [$attrs, $stored] = $this->paymentInput($request, $against['remaining'] ?? 99999999, 'sheet');
        } catch (ValidationException $e) {
            return $this->backToSheet($request, $stay, 'payment')->withErrors($e->errors(), 'payment')->withInput();
        }
        $attrs['paid_on'] = $attrs['paid_at'];
        unset($attrs['paid_at']);

        try {
            DB::transaction(function () use ($attrs, $stay, $against) {
                $payment = Payment::create($attrs + ['invoice_id' => $against['id'] ?? null]);
                $payment->allocations()->create(['stay_id' => $stay->id, 'amount' => $attrs['amount']]);
            });
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored);
            }
            throw $e;
        }

        $this->note($stay, 'Recorded a payment of ' . $this->money($attrs['amount']) . ($attrs['method'] ?? null ? ' (' . $attrs['method'] . ')' : '') . ($against ? ' against invoice ' . $against['number'] : ''));

        return $this->backToSheet($request, $stay, 'payment')->with('success', 'Payment recorded' . ($against ? ' against invoice ' . $against['number'] : '') . '.');
    }

    /** Open a payment's proof through a short-lived signed link (never a public URL). */
    public function proof(Payment $payment)
    {
        abort_unless($payment->hasProof(), 404);

        return redirect()->away($this->proofs->signedLink($payment->proof_public_id, (string) $payment->proof_format, $payment->proof_resource_type ?: 'image'));
    }

    public function destroyPayment(Request $request, Payment $payment)
    {
        $stay = $payment->allocations()->first()?->stay;
        $payment->delete(); // its allocations go with it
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
