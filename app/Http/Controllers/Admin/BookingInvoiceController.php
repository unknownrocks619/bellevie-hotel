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
            'normalisee_number'   => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/\.\s]*$/'],
            'normalisee_date'     => 'nullable|date|before_or_equal:today|required_with:normalisee_number',
            'email_after'         => 'nullable|boolean',
            'exempt_consent'      => 'nullable|boolean',
        ], ['normalisee_number.regex' => 'Use letters, digits, dashes, slashes or dots.'], [
            'items.*.category'    => 'item type',
            'items.*.description' => 'item description',
            'items.*.quantity'    => 'item quantity',
            'items.*.duration'    => 'item duration',
            'items.*.unit_price'  => 'item rate',
        ]);
        $extras = array_map(Invoice::extraLine(...), array_values($data['items'] ?? []));
        $normalisee = trim((string) ($data['normalisee_number'] ?? ''));
        if ($normalisee !== '') {
            abort_unless($request->user()->isSuperAdmin() || $request->user()->hasPermission('invoices', 'normalisee'), 403);
            if ($why = $booking->normaliseeBlocker()) {
                throw ValidationException::withMessages(['normalisee_number' => $why]);
            }
            if ($other = Invoice::where('normalisee_number', $normalisee)->where('booking_id', '!=', $booking->id)->first()) {
                throw ValidationException::withMessages(['normalisee_number' => "Normalisée number {$normalisee} is already on invoice {$other->displayNumber()}."]);
            }
        }

        $invoice = DB::transaction(function () use ($booking, $data, $extras, $normalisee) {
            // Lock the booking row so two clicks can't issue two invoices.
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->status !== 'checked_out') {
                return 'An invoice can be generated once the guest is checked out.';
            }
            if (!$booking->invoiceModes()[0]) {
                return $booking->company->name . ' is billed by collated invoice only: add the stay to the queue instead.';
            }
            // A Normalisée-only record of this booking becomes our own invoice (same row, its number kept).
            $upgrade = $booking->invoice?->type === 'normalisee' ? $booking->invoice : null;
            if ($booking->isInvoiced() && !($upgrade && $booking->lockingInvoice()?->is($upgrade))) {
                return 'This booking already has an invoice.';
            }

            if ($why = $booking->exemptionProblem()) {
                return $why;
            }
            if ($booking->needsExemptionConsent() && empty($data['exempt_consent'])) {
                throw ValidationException::withMessages(['exempt_consent' => 'Confirm that the payment is made through the company\'s billing: the tax exemption only applies then.']);
            }
            $draft = Invoice::draftFor($booking);
            $exempt = (bool) $draft['tax_exempt'];
            $lines = [...$draft['lines'], ...$extras];
            if ((float) ($data['discount'] ?? 0) > round(array_sum(array_column($lines, 'amount')), 2)) {
                throw ValidationException::withMessages(['discount' => 'The discount is more than the invoice lines add up to.']);
            }
            // An exempt stay is invoiced without tax (a room price that includes VAT has it taken out); otherwise the typed rate.
            $taxRate = $exempt ? 0.0 : (float) ($data['tax_rate'] ?? 0);
            $totals = Proforma::calculate(
                $lines,
                (float) ($data['discount'] ?? 0),
                (float) ($data['service_charge_rate'] ?? 0),
                $taxRate,
                $exempt,
                // With VAT set to 0 an inclusive room price must stay as it is, not have VAT taken out (unless exempt).
                $exempt ? (float) Setting::get('tax_rate', 10) : $taxRate,
            );
            $items = $totals['items'];
            unset($totals['items']);

            $attrs = $totals + [
                'booking_id'          => $booking->id,
                'issue_date'          => $data['issue_date'],
                'items'               => $items,
                'service_charge_rate' => $data['service_charge_rate'] ?? 0,
                'tax_rate'            => $taxRate,
                'tax_exempt'          => $exempt,
                'exempt_consent_by'   => $booking->needsExemptionConsent() ? auth()->id() : null,
                'exempt_consent_at'   => $booking->needsExemptionConsent() ? now() : null,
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
                    // Everyone on the booking: the invoice is one for the booking, in the primary contact's name (or the company's).
                    'people'    => $booking->people->map(fn ($p) => [
                        'name' => $p->full_name, 'primary' => (bool) $p->is_primary, 'room' => $p->room->name ?? 'Room',
                        'check_in' => $p->check_in->toDateString(), 'check_out' => $p->check_out->toDateString(), 'nights' => (int) $p->nights,
                    ])->all(),
                    'adults'    => $booking->adults,
                    'children'  => $booking->children,
                    'payment_status' => $booking->payment_status,
                    'payment_method' => $booking->payment_method,
                    'booking_total'  => $booking->total_amount,
                    'company'        => $booking->company?->name,
                    'company_legal'  => $booking->company?->legal_name,
                    'company_tax_number' => $booking->company?->tax_number,
                    'tax_exempt'     => $exempt,
                ],
            ];
            if ($normalisee !== '' && !$upgrade) { // a Normalisée record keeps its number (changing it is "Amend")
                $attrs += ['normalisee_number' => $normalisee, 'normalisee_date' => $data['normalisee_date'], 'normalisee_by' => auth()->id(), 'normalisee_at' => now()];
            }

            if ($upgrade) {
                $upgrade->forceFill($attrs + ['type' => 'internal', 'number' => Invoice::nextNumber(), 'company_id' => $booking->company_id])->save();
                $upgrade->bookings()->updateExistingPivot($booking->id, ['amount' => $upgrade->total]);
                $upgrade->afterIssued();

                return $upgrade;
            }

            return Invoice::create($attrs + ['company_id' => $booking->company_id]);
        });

        if (is_string($invoice)) {
            return back()->with('error', $invoice);
        }
        $booking->logToLeads('stay', "Invoice {$invoice->number} issued for " . Setting::get('currency_symbol', '$') . number_format((float) $invoice->total, 2));

        $redirect = redirect()->route('admin.bookings.show', $booking)
            ->with('success', "Invoice {$invoice->number} generated. The booking is now locked.");
        // "Email it after generating": the booking page opens the composer with the PDF; nothing is sent until the user presses Send.
        if (!empty($data['email_after']) && $request->user()->canRoute('admin.invoices.email-composer') && $booking->guest_email) {
            $redirect->with('open_invoice_email', $invoice->id);
        }

        return $redirect;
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
        $booking->logToLeads('stay', 'Invoice ' . $invoice->displayNumber() . ' deleted');

        return back()->with('success', 'Invoice ' . $invoice->displayNumber() . ' deleted.' . ($booking->isInvoiced() ? '' : ' The booking can be changed again.'));
    }
}
