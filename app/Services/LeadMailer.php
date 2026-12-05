<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadEmail;
use App\Models\MailAccount;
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
        if ($user->isSuperAdmin()) {
            return MailAccount::active()->orderByDesc('is_default')->orderBy('name')->get();
        }
        return collect([MailAccount::forUser($user)])->filter()->values();
    }

    public function resolveAccount(User $user, ?int $requestedId): ?MailAccount
    {
        $allowed = $this->accountsFor($user);
        if ($requestedId && ($picked = $allowed->firstWhere('id', $requestedId))) {
            return $picked;
        }
        return MailAccount::forUser($user) ?? $allowed->first();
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

    public function render(Lead $lead, string $subject, string $body, User $sender, ?MailAccount $account, ?LeadActivity $quote = null): string
    {
        $hotel = Setting::get('hotel_name', 'Bellevie Hotel');

        return view('emails.lead-reply', [
            'subject'   => $subject,
            'bodyText'  => $body,
            'hotelName' => $hotel,
            'signature' => [
                'name'    => $sender->name,
                'title'   => $sender->job_title,
                'phone'   => $sender->phone ?: Setting::get('hotel_phone'),
                'email'   => $account?->reply_to ?: $account?->from_address ?: config('mail.from.address'),
                'website' => config('app.url'),
                'address' => trim(implode(', ', array_filter([Setting::get('hotel_address'), Setting::get('hotel_city')])), ', '),
            ],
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
    public function send(Lead $lead, User $sender, ?MailAccount $account, array $data, ?LeadActivity $quote = null): LeadEmail
    {
        $html = $this->render($lead, $data['subject'], $data['body'], $sender, $account, $quote);
        $fromAddress = $account?->from_address ?: config('mail.from.address');
        $fromName = $account?->from_name ?: config('mail.from.name');
        // Cc is not editable: it is the system-wide "CC every outgoing email" setting (Settings → Email / SMTP).
        $cc = \App\Support\MailCc::current($data['to']);

        $mailer = $account ? $account->mailer() : Mail::mailer();
        $mailer->html($html, function ($m) use ($data, $fromAddress, $fromName, $cc, $account) {
            $m->to($data['to'])->from($fromAddress, $fromName)->subject($data['subject']);
            if ($cc) {
                $m->cc($cc);
            }
            if ($account?->reply_to) {
                $m->replyTo($account->reply_to, $fromName);
            }
        });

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
        ]);

        $activity = $lead->log('email', $data['body'], [
            'email_id' => $email->id,
            'subject'  => $data['subject'],
            'to'       => $data['to'],
            'cc'       => $email->cc,
            'from'     => $email->from_label,
            'sent'     => true,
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
