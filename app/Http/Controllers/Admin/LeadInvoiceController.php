<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Setting;
use App\Services\InvoicePdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Invoices issued straight from a won lead that has no booking (conference, food, services…),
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
        ]);

        $invoice = DB::transaction(function () use ($lead, $data) {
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

            return Invoice::create([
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
                'total'               => $proforma->total,
                'notes'               => $data['notes'] ?? null,
                'terms'               => $data['terms'] ?? null,
                'created_by'          => auth()->id(),
                'lead_snapshot'       => [
                    'reference'    => $lead->reference,
                    'organization' => $lead->organization,
                    'contact_name' => $lead->contact_name,
                    'position'     => $lead->position,
                    'address'      => $lead->address,
                    'email'        => $lead->email,
                    'phone'        => $lead->phone,
                    'tax_exempt_document' => $lead->tax_exempt_document,
                    'proforma'     => $proforma->number,
                ],
            ]);
        });

        if (is_string($invoice)) {
            return back()->with('error', $invoice);
        }

        $currency = Setting::get('currency_symbol', '$');
        $lead->log('proforma', "Invoice {$invoice->number} issued from proforma {$invoice->lead_snapshot['proforma']} for {$currency}" . number_format((float) $invoice->total, 2));

        $stored = $this->pdf->store($invoice);

        return redirect()->to(route('admin.leads.show', $lead) . '#quote')->with(
            $stored ? 'success' : 'error',
            $stored ? "Invoice {$invoice->number} generated and saved as a PDF."
                    : "Invoice {$invoice->number} generated, but its PDF copy couldn't be saved: {$invoice->pdf_error}"
        );
    }

    /** The invoice page (print / Download PDF). */
    public function show(Lead $lead, Invoice $invoice)
    {
        $this->belongs($lead, $invoice);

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
        $lead->log('proforma', "Invoice {$invoice->number} deleted");

        return redirect()->to(route('admin.leads.show', $lead) . '#quote')->with('success', "Invoice {$invoice->number} deleted.");
    }

    private function belongs(Lead $lead, Invoice $invoice): void
    {
        abort_unless($invoice->lead_id === $lead->id && !$invoice->booking_id, 404);
    }
}
