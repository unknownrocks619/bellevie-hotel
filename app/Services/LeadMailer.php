<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadEmail;
use App\Models\MailAccount;
use App\Models\Proforma;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Renders and sends emails to leads from the lead page. */
class LeadMailer
{
    /** Accounts a user may send from: any active account for a super admin, otherwise their own (or the default). */
    public function accountsFor(User $user): Collection
    {
        return MailAccount::choicesFor($user);
    }

    public function resolveAccount(User $user, ?int $requestedId): ?MailAccount
    {
        return MailAccount::resolveFor($user, $requestedId);
    }

    /** "Re: Feedback" when replying to a website message that had a subject. */
    public function suggestedSubject(Lead $lead, ?LeadActivity $replyTo = null): string
    {
        if ($replyTo && ($s = $this->subjectOf($replyTo))) {
            return Str::startsWith(Str::lower($s), 're:') ? $s : 'Re: ' . $s;
        }
        if ($replyTo && $replyTo->type === 'email' && !empty($replyTo->meta['subject'])) {
            $s = $replyTo->meta['subject'];
            return Str::startsWith(Str::lower($s), 're:') ? $s : 'Re: ' . $s;
        }
        return 'Your enquiry at ' . Setting::get('hotel_name', 'Bellevie Hotel') . ' — ' . $lead->reference;
    }

    /** Messages that can be replied to: website notes and earlier emails. */
    public function replyable(LeadActivity $a): bool
    {
        return in_array($a->type, ['note', 'email'], true) && trim((string) $a->body) !== '';
    }

    /**
     * Proformas and the lead's invoice that can travel with an email as a PDF, keyed "proforma:12" / "invoice:7".
     * Each: kind, model, number, label, filename, template (email template key), print (page that shows it).
     * A user only gets what they may open / print; a Normalisée-only record has no printable invoice.
     */
    public function attachableDocs(Lead $lead, User $user): array
    {
        $docs = [];
        if ($user->canRoute('admin.leads.proformas.show')) {
            foreach ($lead->proformas()->get() as $pf) {
                $docs["proforma:{$pf->id}"] = [
                    'kind' => 'proforma', 'model' => $pf, 'number' => $pf->number, 'label' => "Proforma {$pf->number}",
                    'filename' => "Proforma-{$pf->number}.pdf", 'template' => 'lead_proforma',
                    'print' => route('admin.leads.proformas.show', [$lead, $pf]),
                ];
            }
        }
        if ($user->canRoute('admin.leads.invoices.show')) {
            $inv = $lead->invoices()->first();
            if ($inv && $inv->number && $inv->type !== 'normalisee') {
                $docs["invoice:{$inv->id}"] = [
                    'kind' => 'invoice', 'model' => $inv, 'number' => $inv->number, 'label' => "Invoice {$inv->number}",
                    'filename' => "Invoice-{$inv->fileStem()}.pdf", 'template' => 'lead_invoice',
                    'print' => route('admin.leads.invoices.show', [$lead, $inv]),
                ];
            }
        }

        return $docs;
    }

    /** The document an email asks to attach, or null when none was asked for. Anything not allowed is a validation error. */
    public function resolveAttachment(Lead $lead, User $user, ?string $ref): ?array
    {
        if (!filled($ref)) {
            return null;
        }
        $doc = $this->attachableDocs($lead, $user)[$ref] ?? null;
        if (!$doc) {
            throw \Illuminate\Validation\ValidationException::withMessages(['attach' => 'That document can\'t be attached: it no longer exists, or you may not open it.']);
        }

        return $doc;
    }

    /** The PDF bytes of an attachable document. */
    public function attachmentBytes(array $doc): string
    {
        $pdf = app(InvoicePdf::class);

        return $doc['kind'] === 'proforma' ? $pdf->renderProforma($doc['model']) : $pdf->render($doc['model']);
    }

    /** Subject, body and suggested attachment of each lead_* email template, with shortcodes filled in for this lead. */
    public function templateOptions(Lead $lead, User $user): \Illuminate\Support\Collection
    {
        $docs = collect($this->attachableDocs($lead, $user));

        return \App\Models\EmailTemplate::forLeads()->get()->map(function ($t) use ($lead, $user, $docs) {
            // Proforma template → latest proforma; invoice template → the invoice.
            $ref = $docs->filter(fn ($d) => $d['template'] === $t->key)->keys()->first();
            $data = \App\Models\EmailTemplate::dataForLead($lead, $user, $ref ? $docs[$ref] : null);

            return [
                'id'      => $t->id,
                'key'     => $t->key,
                'name'    => $t->name,
                'subject' => \App\Models\EmailTemplate::replaceShortcodes($t->subject, $data),
                'body'    => \App\Models\EmailTemplate::replaceShortcodes($t->body, $data),
                'attach'  => $ref,
            ];
        });
    }

    /** Name / title / phone / email block under the message (shared by every letter-style email sent by staff). */
    public function signatureFor(User $sender, ?MailAccount $account): array
    {
        return [
            'name'    => $sender->name,
            'title'   => $sender->job_title,
            'phone'   => $sender->phone ?: Setting::get('hotel_phone'),
            'email'   => $account?->reply_to ?: $account?->from_address ?: config('mail.from.address'),
            'website' => config('app.url'),
            'address' => trim(implode(', ', array_filter([Setting::get('hotel_address'), Setting::get('hotel_city')])), ', '),
        ];
    }

    /** The standard text for each attachable document (its template with that document's numbers filled in). */
    public function documentMessages(Lead $lead, User $user, array $docs): array
    {
        $templates = \App\Models\EmailTemplate::forLeads()->get()->keyBy('key');
        $out = [];
        foreach ($docs as $ref => $doc) {
            $t = $templates[$doc['template']] ?? null;
            $data = \App\Models\EmailTemplate::dataForLead($lead, $user, $doc);
            $out[$ref] = [
                'label'   => $doc['label'],
                'print'   => $doc['print'],
                'subject' => $t ? \App\Models\EmailTemplate::replaceShortcodes($t->subject, $data) : $doc['label'] . ' — ' . Setting::get('hotel_name', 'Bellevie Hotel'),
                'body'    => $t ? \App\Models\EmailTemplate::replaceShortcodes($t->body, $data) : '',
            ];
        }

        return $out;
    }

    public function render(Lead $lead, string $subject, string $body, User $sender, ?MailAccount $account, ?LeadActivity $quote = null, ?array $attachment = null): string
    {
        $hotel = Setting::get('hotel_name', 'Bellevie Hotel');

        return view('emails.lead-reply', [
            'subject'   => $subject,
            'bodyText'  => $body,
            'hotelName' => $hotel,
            'reference' => $lead->reference,
            'attachment' => $attachment ? ['name' => $attachment['filename'], 'label' => $attachment['label']] : null,
            'signature' => $this->signatureFor($sender, $account),
            'quote'     => $quote ? [
                'who'  => $quote->type === 'email' ? ($quote->user->name ?? $hotel) : $lead->contact_name,
                'date' => $quote->created_at->format('d M Y, g:i A'),
                'text' => $this->messageOf($quote),
            ] : null,
        ])->render();
    }

    /**
     * Send the email and record it (LeadEmail + an "email" activity on the timeline).
     * Throws on SMTP failure — nothing is recorded then.
     */
    public function send(Lead $lead, User $sender, ?MailAccount $account, array $data, ?LeadActivity $quote = null, ?array $attachment = null): LeadEmail
    {
        $html = $this->render($lead, $data['subject'], $data['body'], $sender, $account, $quote, $attachment);
        $pdf = $attachment ? $this->attachmentBytes($attachment) : null;
        $fromAddress = $account?->from_address ?: config('mail.from.address');
        $fromName = $account?->from_name ?: config('mail.from.name');
        // Cc is the system-wide "CC every outgoing email" setting (Settings → Email / SMTP); only a super admin may change it here.
        $cc = \App\Support\MailCc::forSender($sender, array_key_exists('cc', $data) ? (string) ($data['cc'] ?? '') : null, $data['to']);

        $mailer = $account ? $account->mailer() : Mail::mailer();
        \App\Support\MailCc::sendingOwn(fn () => $mailer->html($html, function ($m) use ($data, $fromAddress, $fromName, $cc, $account, $pdf, $attachment) {
            $m->to($data['to'])->from($fromAddress, $fromName)->subject($data['subject']);
            if ($pdf !== null) {
                $m->attachData($pdf, $attachment['filename'], ['mime' => 'application/pdf']);
            }
            if ($cc) {
                $m->cc($cc);
            }
            if ($account?->reply_to) {
                $m->replyTo($account->reply_to, $fromName);
            }
        }));

        $email = LeadEmail::create([
            'lead_id'              => $lead->id,
            'user_id'              => $sender->id,
            'mail_account_id'      => $account?->id,
            'reply_to_activity_id' => $quote?->id,
            'from_address'         => $fromAddress,
            'from_name'            => $fromName,
            'to_address'           => $data['to'],
            'cc'                   => $cc ? implode(', ', $cc) : null,
            'subject'              => $data['subject'],
            'body'                 => $data['body'],
            'html'                 => $html,
            'attachment_ref'       => $attachment ? $attachment['kind'] . ':' . $attachment['model']->id : null,
            'attachment_name'      => $attachment['filename'] ?? null,
        ]);

        $activity = $lead->log('email', $data['body'], [
            'email_id' => $email->id,
            'subject'  => $data['subject'],
            'to'       => $data['to'],
            'cc'       => $email->cc,
            'from'     => $email->from_label,
            'sent'     => true,
            'attachment' => $attachment['filename'] ?? null,
        ]);
        $email->update(['lead_activity_id' => $activity->id]);

        return $email;
    }

    /** Website enquiries are stored as "Subject: …\n\nmessage". */
    public function subjectOf(LeadActivity $a): ?string
    {
        return preg_match('/^\s*Subject:\s*(.+)$/mi', (string) $a->body, $m) ? trim($m[1]) : null;
    }

    public function messageOf(LeadActivity $a): string
    {
        return trim(preg_replace('/^\s*Subject:\s*.+\R*/i', '', (string) $a->body, 1));
    }
}
