<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\LeadItem;
use App\Models\Proforma;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingInvoiceController extends Controller
{
    public function store(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'issue_date'          => 'required|date',
            'discount'            => 'nullable|numeric|min:0',
            'service_charge_rate' => 'nullable|numeric|min:0|max:100',
            'tax_rate'            => 'nullable|numeric|min:0|max:100',
            'notes'               => 'nullable|string|max:3000',
            'terms'               => 'nullable|string|max:5000',
            'items'               => 'nullable|array|max:50',
            'items.*.category'    => ['required', Rule::in(array_keys(LeadItem::CATEGORIES))],
            'items.*.description' => 'required|string|max:255',
            'items.*.quantity'    => 'required|numeric|min:0.01|max:100000',
            'items.*.duration'    => 'required|numeric|min:0.01|max:1000',
            'items.*.unit_price'  => 'required|numeric|min:0|max:99999999',
        ], [], [
            'items.*.category'    => 'item type',
            'items.*.description' => 'item description',
            'items.*.quantity'    => 'item quantity',
            'items.*.duration'    => 'item duration',
            'items.*.unit_price'  => 'item rate',
        ]);
        $extras = array_map(Invoice::extraLine(...), array_values($data['items'] ?? []));

        $invoice = DB::transaction(function () use ($booking, $data, $extras) {
            // Lock the booking row so two clicks can't issue two invoices.
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->status !== 'checked_out') {
                return 'An invoice can be generated once the guest is checked out.';
            }
            if ($booking->isInvoiced()) {
                return 'This booking already has an invoice.';
            }

            $draft = Invoice::draftFor($booking);
            $lines = [$draft['line'], ...$extras];
            if ((float) ($data['discount'] ?? 0) > round(array_sum(array_column($lines, 'amount')), 2)) {
                throw ValidationException::withMessages(['discount' => 'The discount is more than the invoice lines add up to.']);
            }
            $taxRate = (float) ($data['tax_rate'] ?? 0);
            $totals = Proforma::calculate(
                $lines,
                (float) ($data['discount'] ?? 0),
                (float) ($data['service_charge_rate'] ?? 0),
                $taxRate,
                false,
                // With VAT set to 0 an inclusive room price must stay as it is, not have VAT taken out.
                $taxRate,
            );
            $items = $totals['items'];
            unset($totals['items']);

            return Invoice::create($totals + [
                'booking_id'          => $booking->id,
                'issue_date'          => $data['issue_date'],
                'items'               => $items,
                'service_charge_rate' => $data['service_charge_rate'] ?? 0,
                'tax_rate'            => $taxRate,
                'tax_label'           => Setting::vatLabel(),
                'notes'               => $data['notes'] ?? null,
                'terms'               => $data['terms'] ?? null,
                'created_by'          => auth()->id(),
                'booking_snapshot'    => [
                    'reference' => $booking->booking_reference,
                    'name'      => $booking->guest_name,
                    'email'     => $booking->guest_email,
                    'phone'     => $booking->guest_phone,
                    'check_in'  => $booking->check_in->toDateString(),
                    'check_out' => $booking->check_out->toDateString(),
                    'nights'    => $booking->nights,
                    'adults'    => $booking->adults,
                    'children'  => $booking->children,
                    'payment_status' => $booking->payment_status,
                    'payment_method' => $booking->payment_method,
                    'booking_total'  => $booking->total_amount,
                ],
            ]);
        });

        if (is_string($invoice)) {
            return back()->with('error', $invoice);
        }
        $booking->logToLeads('stay', "Invoice {$invoice->number} issued for " . Setting::get('currency_symbol', '$') . number_format((float) $invoice->total, 2));

        return redirect()->route('admin.bookings.show', $booking)
            ->with('success', "Invoice {$invoice->number} generated. The booking is now locked.");
    }

    public function show(Booking $booking)
    {
        $invoice = $booking->invoice()->with('creator')->firstOrFail();

        return view('admin.bookings.invoice', [
            'booking'  => $booking,
            'invoice'  => $invoice,
            'currency' => Setting::get('currency_symbol', '$'),
            'hotel'    => Setting::hotelProfile(),
        ]);
    }

    public function destroy(Booking $booking)
    {
        $invoice = $booking->invoice()->firstOrFail();
        $invoice->forceFill(['deleted_by' => auth()->id()])->save();
        $invoice->delete();
        $booking->logToLeads('stay', "Invoice {$invoice->number} deleted");

        return back()->with('success', "Invoice {$invoice->number} deleted. The booking can be changed again.");
    }
}
