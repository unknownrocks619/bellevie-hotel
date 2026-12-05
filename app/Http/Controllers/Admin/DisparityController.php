<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookingAlert;
use App\Models\Invoice;
use App\Models\InvoiceDisparity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super admin: what to do about an invoice that differs from its proforma. */
class DisparityController extends Controller
{
    /** Accept the difference, with the reason. */
    public function resolve(Request $request, InvoiceDisparity $disparity)
    {
        $data = $request->validate(['note' => 'required|string|max:2000']);
        if ($disparity->status !== 'open') {
            return back()->with('error', 'This difference was already handled.');
        }
        $this->close($disparity, 'resolved', $data['note']);
        $disparity->lead?->log('system', "Invoice difference accepted ({$disparity->invoice_numbers}): {$data['note']}");

        return back()->with('success', 'Marked as resolved.');
    }

    /** Reject: the invoice is deleted, which unlocks the booking so it can be issued again. */
    public function reject(Request $request, InvoiceDisparity $disparity)
    {
        $data = $request->validate(['note' => 'required|string|max:2000']);
        if ($disparity->status !== 'open') {
            return back()->with('error', 'This difference was already handled.');
        }

        DB::transaction(function () use ($disparity, $data) {
            $this->close($disparity, 'rejected', $data['note']);
            foreach (Invoice::whereIn('id', $disparity->invoice_ids)->get() as $invoice) {
                $invoice->forceFill(['deleted_by' => auth()->id()])->save();
                $invoice->delete();
                $invoice->booking?->logToLeads('stay', "Invoice {$invoice->number} rejected: {$data['note']}");
                // The super admin did this themselves: nothing left for them to review.
                BookingAlert::unreviewed()->where('booking_id', $invoice->booking_id)->where('event', 'invoice_deleted')
                    ->update(['reviewed_at' => now(), 'reviewed_by' => auth()->id()]);
            }
        });

        return back()->with('success', "Invoice {$disparity->invoice_numbers} rejected. The booking can be changed and invoiced again.");
    }

    private function close(InvoiceDisparity $disparity, string $status, string $note): void
    {
        $disparity->update(['status' => $status, 'note' => $note, 'handled_by' => auth()->id(), 'handled_at' => now()]);
    }
}
