<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceEmail;
use App\Models\MailAccount;
use App\Services\InvoiceMailer;
use App\Support\Contact;
use Illuminate\Http\Request;

/** Emailing a booking invoice (to the guest) or a collated invoice (to the company) as a PDF: composer, live preview, send, and the copy as sent. */
class InvoiceEmailController extends Controller
{
    public function __construct(private InvoiceMailer $mailer) {}

    /** The composer modal (fetched by the page, like the booking email composer). */
    public function composer(Request $request, Invoice $invoice)
    {
        $blocker = $this->mailer->blocker($invoice);
        abort_if($blocker, 422, $blocker);
        $user = $request->user();
        $invoice->loadMissing('booking');
        $r = $this->mailer->recipient($invoice);

        return view('admin.invoices._email-composer', [
            'invoice'      => $invoice,
            'kind'         => $this->mailer->kind($invoice),
            'recipient'    => $r,
            'toVisible'    => Contact::visible() || !$this->mailer->hasAddress($invoice),   // nobody on file: anyone may type one
            'noAddress'    => !$this->mailer->hasAddress($invoice),
            'defaults'     => $this->mailer->defaults($invoice, $user),
            'filename'     => $this->mailer->filename($invoice),
            'printUrl'     => $invoice->adminUrl(),
            'mailAccounts' => MailAccount::choicesFor($user),
            'mailAccount'  => MailAccount::resolveFor($user),
        ]);
    }

    /** Rendered HTML for the preview pane (nothing is sent or saved). */
    public function preview(Request $request, Invoice $invoice)
    {
        abort_if($this->mailer->blocker($invoice), 422);
        $data = $request->validate(['subject' => 'nullable|string|max:255', 'body' => 'nullable|string|max:20000', 'mail_account_id' => 'nullable|integer']);
        $account = MailAccount::resolveFor($request->user(), $data['mail_account_id'] ?? null);

        return response($this->mailer->render($invoice, $data['subject'] ?: '(no subject)', $data['body'] ?? '', $request->user(), $account));
    }

    public function send(Request $request, Invoice $invoice)
    {
        if ($blocker = $this->mailer->blocker($invoice)) {
            return $this->answer($request, 'error', $blocker);
        }
        // Without "See emails & phone numbers" the address is never shown or chosen: it goes to the one on file.
        $stored = $this->mailer->recipient($invoice)['email'];
        $noAddress = !$this->mailer->hasAddress($invoice);
        if (!Contact::visible() && !$noAddress) {
            $request->merge(['to' => $stored]);
        }
        $data = $request->validate([
            'to'              => 'required|email|max:255',
            'subject'         => 'required|string|max:255',
            'body'            => 'required|string|max:20000',
            'mail_account_id' => 'nullable|integer',
            'save_address'    => 'nullable|boolean',
            'cc'              => ['nullable', 'string', 'max:500', function ($attr, $value, $fail) {
                foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $addr) {
                    if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) { $fail("\"{$addr}\" is not a valid email address."); }
                }
            }],
        ]);
        $account = MailAccount::resolveFor($request->user(), $data['mail_account_id'] ?? null);

        try {
            $this->mailer->send($invoice, $request->user(), $account, $data['to'], $data['subject'], $data['body'], $request->has('cc') ? (string) ($data['cc'] ?? '') : null);
        } catch (\Throwable $e) {
            report($e);
            return $this->answer($request, 'error', 'The email could not be sent: ' . $e->getMessage());
        }

        // No address was on file: the one typed here can be kept on the company for next time.
        $kept = '';
        if ($noAddress && !empty($data['save_address']) && $invoice->coversStays() && $invoice->company_id && ($co = Company::find($invoice->company_id)) && !$co->email) {
            $co->update(['email' => $data['to']]);
            $kept = " It is now saved as {$co->name}'s email address.";
        }

        return $this->answer($request, 'success', "Invoice {$invoice->number} emailed to " . Contact::email($data['to']) . '.' . $kept);
    }

    /** The dialog may be open over the guest panel on the Daily Sheet, which posts it without leaving the page and wants JSON back. */
    private function answer(Request $request, string $key, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => $key === 'success', 'message' => $message], $key === 'success' ? 200 : 422);
        }

        return back()->with($key, $message);
    }

    /** The email exactly as it was sent (shown in an iframe). */
    public function show(Invoice $invoice, InvoiceEmail $email)
    {
        abort_unless($email->invoice_id === $invoice->id, 404);

        return response($email->html)->header('Content-Security-Policy', "default-src 'none'; img-src data: https: http:; style-src 'unsafe-inline'");
    }
}
