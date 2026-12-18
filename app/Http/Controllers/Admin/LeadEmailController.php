<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadEmail;
use App\Services\LeadMailer;
use Illuminate\Http\Request;

/** Emailing a lead from the lead page: preview, send, and view what was sent. */
class LeadEmailController extends Controller
{
    public function __construct(private LeadMailer $mailer) {}

    public function store(Request $request, Lead $lead)
    {
        [$data, $quote] = $this->validated($request, $lead);
        $user = $request->user();
        $account = $this->mailer->resolveAccount($user, $request->integer('mail_account_id') ?: null);
        $attachment = $this->mailer->resolveAttachment($lead, $user, $data['attach'] ?? null);

        try {
            $email = $this->mailer->send($lead, $user, $account, $data, $quote, $attachment);
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->with('email_error', 'The email could not be sent: ' . $e->getMessage());
        }

        $updates = ['last_contacted_at' => now()];
        if (!empty($data['next_follow_up_at'])) {
            $updates['next_follow_up_at'] = $data['next_follow_up_at'];
            $updates['reminder_sent_at'] = null;
        }
        $lead->update($updates);
        \App\Services\LeadProgress::fire($lead, 'contact_made'); // New → Contacted unless Settings → Statuses says otherwise
        // A proforma sent from here is a proposal by email: it records itself on the lead's Proposal tab (stage 2 of the lifecycle).
        $proposal = null;
        if (($attachment['kind'] ?? null) === 'proforma' && $attachment['model'] instanceof \App\Models\Proforma) {
            $proposal = \App\Services\LeadProposals::recordEmail($lead, $email, $attachment['model'], $user);
        }
        // Sent from the Proposal tab: come back to it, with the new record in view.
        if (($data['back'] ?? null) === 'proposal') {
            return redirect()->to(route('admin.leads.show', $lead) . '#proposal' . ($proposal ? '-' . $proposal->id : ''))
                ->with('success', "Email sent to {$email->to_address}" . ($proposal ? ' and recorded as a proposal.' : '.'));
        }

        return redirect()->to(route('admin.leads.show', $lead) . '#activity-' . $email->lead_activity_id)
            ->with('success', "Email sent to {$email->to_address}.");
    }

    /** Rendered HTML for the preview pane (nothing is sent or saved). */
    public function preview(Request $request, Lead $lead)
    {
        [$data, $quote] = $this->validated($request, $lead, preview: true);
        $user = $request->user();
        $account = $this->mailer->resolveAccount($user, $request->integer('mail_account_id') ?: null);

        $attachment = $this->mailer->resolveAttachment($lead, $user, $data['attach'] ?? null);

        return response($this->mailer->render($lead, $data['subject'] ?: '(no subject)', $data['body'] ?? '', $user, $account, $quote, $attachment));
    }

    /** The email exactly as it was sent (shown in an iframe on the lead page and linked from History). */
    public function show(Lead $lead, LeadEmail $email)
    {
        abort_unless($email->lead_id === $lead->id, 404);

        return response($email->html)->header('Content-Security-Policy', "script-src 'none'");
    }

    /** @return array{0: array, 1: ?LeadActivity} */
    private function validated(Request $request, Lead $lead, bool $preview = false): array
    {
        // Staff who can't see contact details never see or choose the address: it always goes to the lead.
        if (!\App\Support\Contact::visible()) {
            $request->merge(['to' => $lead->email]);
        }
        $data = $request->validate([
            'to'                   => $preview ? 'nullable|email' : 'required|email|max:255',
            'cc'                   => ['nullable', 'string', 'max:500', function ($attr, $value, $fail) {
                foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $addr) {
                    if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                        $fail("\"{$addr}\" is not a valid email address.");
                    }
                }
            }],
            'subject'              => $preview ? 'nullable|string|max:255' : 'required|string|max:255',
            'body'                 => $preview ? 'nullable|string|max:20000' : 'required|string|max:20000',
            'mail_account_id'      => 'nullable|integer',
            'reply_to_activity_id' => 'nullable|integer',
            'attach'               => ['nullable', 'string', 'regex:/^(proforma|invoice):\d+$/'],   // the PDF that travels with the email
            'quote'                => 'nullable|boolean',
            'next_follow_up_at'    => 'nullable|date',
            'back'                 => 'nullable|in:proposal',   // where to land after sending: the Proposal tab
        ]);

        $quote = null;
        if (!empty($data['reply_to_activity_id']) && $request->boolean('quote')) {
            $quote = LeadActivity::where('lead_id', $lead->id)->find($data['reply_to_activity_id']);
        }

        return [$data, $quote];
    }
}
