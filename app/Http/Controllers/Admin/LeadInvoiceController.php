<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Setting;
use App\Services\InvoicePdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invoices issued straight from a confirmed lead that has no booking (conference, food, services…),
 * built from the lead's latest proforma. Permissions: leads.invoice_create / invoice_print / invoice_delete
 * (super admins always). Each invoice is also stored as a private PDF in Cloudinary (InvoicePdf).
 */
class LeadInvoiceController extends Controller
{
    public function __construct(private InvoicePdf $pdf) {}

    public function store(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'issue_date'  => 'required|date',
            'proforma_id' => 'nullable|integer',
            'notes'      => 'nullable|string|max:3000',
            'terms'      => 'nullable|string|max:5000',
            'normalisee_number' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/\.\s]*$/'],
            'normalisee_date'   => 'nullable|date|before_or_equal:today|required_with:normalisee_number',
            'exempt_consent'    => 'nullable|boolean',
        ], ['normalisee_number.regex' => 'Use letters, digits, dashes, slashes or dots.'], [
            'normalisee_number' => 'Normalisée invoice number', 'normalisee_date' => 'Normalisée invoice date',
        ]);

        // An optional official number goes with the invoice (needs "Normalisée numbers"). A lead that already has a
        // Normalisée-only record keeps that number: the record becomes our invoice.
        $consent = $lead->needsExemptionConsent();
        if ($consent && empty($data['exempt_consent']) && !$lead->invoiceBlocker()) {   // a blocker (e.g. the certificate is missing) is reported first
            throw ValidationException::withMessages(['exempt_consent' => 'Confirm that the payment is made through the company\'s billing, not as a personal payment: the tax exemption only applies then.']);
        }
        $normalisee = trim((string) ($data['normalisee_number'] ?? ''));
        if ($normalisee !== '') {
            abort_unless($request->user()->isSuperAdmin() || $request->user()->hasPermission('invoices', 'normalisee'), 403);
            if ($why = $lead->normaliseeBlocker()) {
                throw ValidationException::withMessages(['normalisee_number' => $why]);
            }
            if ($other = Invoice::where('normalisee_number', $normalisee)->where('lead_id', '!=', $lead->id)->first()) {
                throw ValidationException::withMessages(['normalisee_number' => "Normalisée number {$normalisee} is already on invoice {$other->displayNumber()}."]);
            }
        }

        try {
            $invoice = DB::transaction(function () use ($lead, $data, $normalisee, $consent) {
                // Lock the lead row so two clicks can't issue two invoices.
                $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
                if ($why = $lead->invoiceBlocker()) {
                    return $why;
                }
                // The invoice is always built from the latest proforma; an older one is refused.
                $proforma = $lead->proformas()->reorder()->latest('id')->first();
                if (!empty($data['proforma_id']) && (int) $data['proforma_id'] !== $proforma->id) {
                    return "Only the latest proforma ({$proforma->number}) can be invoiced.";
                }

                $attrs = [
                    'lead_id'             => $lead->id,
                    'proforma_id'         => $proforma->id,
                    'issue_date'          => $data['issue_date'],
                    'items'               => $proforma->items,
                    'subtotal'            => $proforma->subtotal,
                    'discount'            => $proforma->discount,
                    'service_charge_rate' => $proforma->service_charge_rate,
                    'service_charge'      => $proforma->service_charge,
                    'tax_rate'            => $proforma->tax_exempt ? 0 : $proforma->tax_rate,
                    'tax'                 => $proforma->tax,
                    'tax_label'           => $proforma->tax_label ?: Setting::vatLabel(),
                    'tax_exempt'          => $proforma->tax_exempt,
                    'exempt_consent_by'   => $consent ? auth()->id() : null,
                    'exempt_consent_at'   => $consent ? now() : null,
                    'total'               => $proforma->total,
                    'notes'               => $data['notes'] ?? null,
                    'terms'               => $data['terms'] ?? null,
                    'created_by'          => auth()->id(),
                    'lead_snapshot'       => $lead->invoiceSnapshot($proforma),
                ];

                if ($record = $lead->normaliseeRecord()) {
                    $record->forceFill($attrs + ['type' => 'internal', 'number' => Invoice::nextNumber()])->save();

                    return $record;
                }
                if ($normalisee !== '') {
                    $attrs += ['normalisee_number' => $normalisee, 'normalisee_date' => $data['normalisee_date'], 'normalisee_by' => auth()->id(), 'normalisee_at' => now()];
                }

                return Invoice::create($attrs);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['normalisee_number' => 'That Normalisée number was just recorded on another invoice.']);
        }

        if (is_string($invoice)) {
            return back()->with('error', $invoice);
        }

        $currency = Setting::get('currency_symbol', '$');
        $lead->log('proforma', "Invoice {$invoice->number} issued from proforma {$invoice->lead_snapshot['proforma']} for {$currency}" . number_format((float) $invoice->total, 2));

        $stored = $this->pdf->store($invoice);

        $back = redirect()->to(route('admin.leads.show', $lead) . '#quote')->with(
            $stored ? 'success' : 'error',
            $stored ? "Invoice {$invoice->number} generated and saved as a PDF."
                    : "Invoice {$invoice->number} generated, but its PDF copy couldn't be saved: {$invoice->pdf_error}"
        );
        // "Email it after generating": the lead page opens the email window with this invoice attached (the PDF is rendered on send).
        if ($request->boolean('email_after') && $lead->email && $request->user()->canRoute('admin.leads.emails.store')) {
            $back->with('open_email', "invoice:{$invoice->id}");
        }

        return $back;
    }

    /** The invoice page (print / Download PDF). */
    public function show(Lead $lead, Invoice $invoice)
    {
        $this->belongs($lead, $invoice);
        if (!$invoice->number) {
            return $this->normaliseeOnly($lead);
        }

        return view('admin.leads.invoice', [
            'invoice'  => $invoice->load(['creator', 'proforma']),
            'lead'     => $lead,
            'currency' => Setting::get('currency_symbol', '$'),
            'hotel'    => Setting::hotelProfile(),
            'pdf'      => false,
        ]);
    }

    /**
     * Download the PDF as INV-YYYY-0001.pdf: the stored Cloudinary copy (fetched server side through a signed
     * link), else rendered now (and stored again).
     */
    public function pdf(Lead $lead, Invoice $invoice)
    {
        $this->belongs($lead, $invoice);
        if (!$invoice->number) {
            return $this->normaliseeOnly($lead);
        }

        if (!$invoice->pdf_public_id && !$invoice->trashed()) {
            $this->pdf->store($invoice);
        }
        $bytes = $this->pdf->fetchStored($invoice);

        if ($bytes === null) {
            try {
                $bytes = $this->pdf->render($invoice);
            } catch (\Throwable $e) {
                report($e);
                return back()->with('error', 'The PDF could not be created: ' . $e->getMessage());
            }
        }

        return response($bytes, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $invoice->pdfFilename() . '"',
            'Cache-Control'       => 'private, no-store',
        ]);
    }

    /** Soft delete (the number is never reused; the PDF stays in Cloudinary as the record of what was issued). */
    public function destroy(Lead $lead, Invoice $invoice)
    {
        $this->belongs($lead, $invoice);
        $invoice->forceFill(['deleted_by' => auth()->id()])->save();
        $invoice->delete();
        $lead->log('proforma', "Invoice {$invoice->displayNumber()} deleted");

        return redirect()->to(route('admin.leads.show', $lead) . '#quote')->with('success', "Invoice {$invoice->displayNumber()} deleted.");
    }

    /** A Normalisée-only record has no invoice of ours to print yet. */
    private function normaliseeOnly(Lead $lead)
    {
        return redirect()->to(route('admin.leads.show', $lead) . '#lead-invoice')
            ->with('error', 'Only the Normalisée number is recorded. Generate our invoice to print it.');
    }

    private function belongs(Lead $lead, Invoice $invoice): void
    {
        abort_unless($invoice->lead_id === $lead->id && !$invoice->booking_id, 404);
    }
}
