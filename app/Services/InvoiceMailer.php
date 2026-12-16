<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingEmail;
use App\Models\Company;
use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\InvoiceEmail;
use App\Models\MailAccount;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Emails a booking invoice (to the guest) or a collated invoice (to the company) with its PDF attached.
 * Lead invoices go through the lead page (LeadMailer). Every send is kept as an InvoiceEmail (exact HTML),
 * and a booking invoice is also listed in the booking's "Emails sent" card.
 */
class InvoiceMailer
{
    public const BOOKING = 'booking';
    public const COLLATED = 'collated';
    public const STAY = 'stay';

    public function __construct(private LeadMailer $letters, private InvoicePdf $pdf) {}

    /** booking | collated | stay (a daily-sheet guest's invoice), or null for invoices that can't be emailed from here (lead invoices, Normalisée-only records). */
    public function kind(Invoice $invoice): ?string
    {
        if ($invoice->trashed() || !$invoice->number || $invoice->type === 'normalisee') {
            return null;
        }

        return match (true) {
            $invoice->type === 'collated'                          => self::COLLATED,
            $invoice->type === 'stay'                              => self::STAY,
            $invoice->type === 'internal' && $invoice->booking_id  => self::BOOKING,
            default                                                => null,
        };
    }

    /** Where it goes: the guest of the booking or of the stay, or the company's billing contact. */
    public function recipient(Invoice $invoice): array
    {
        if ($this->kind($invoice) === self::STAY && !$invoice->company_id) {
            $snap = $invoice->booking_snapshot ?? [];
            $name = $snap['name'] ?? 'Guest';

            // The address on the stay today, so one added after invoicing is used.
            return ['email' => $invoice->stays()->first()?->guest_email ?: ($snap['email'] ?? null), 'name' => $name, 'label' => $name];
        }
        if (in_array($this->kind($invoice), [self::COLLATED, self::STAY], true)) {
            $c = $invoice->company ?? Company::withTrashed()->find($invoice->company_id);
            $snap = $invoice->company_snapshot ?? [];

            return ['email' => $c?->email ?: ($snap['email'] ?? null), 'name' => $c?->contact_name ?: ($snap['contact_name'] ?? null) ?: ($c?->name ?? 'Sir / Madam'), 'label' => $c?->name ?? ($snap['name'] ?? 'the company')];
        }
        $b = $invoice->booking;
        $snap = $invoice->booking_snapshot ?? [];

        return ['email' => $b?->guest_email ?: ($snap['email'] ?? null), 'name' => $b?->guest_name ?: ($snap['name'] ?? 'Guest'), 'label' => $b?->guest_name ?: ($snap['name'] ?? 'the guest')];
    }

    /** Is there a usable address on file? When not, the composer lets the sender type one. */
    public function hasAddress(Invoice $invoice): bool
    {
        return (bool) filter_var($this->recipient($invoice)['email'], FILTER_VALIDATE_EMAIL);
    }

    /** Why this invoice can't be emailed right now, or null. A missing address is not a blocker: it can be typed in the composer. */
    public function blocker(Invoice $invoice): ?string
    {
        if (!$this->kind($invoice)) {
            return $invoice->lead_id ? 'Lead invoices are emailed from the lead page.' : 'Only an issued booking invoice or collated invoice can be emailed.';
        }
        if (!InvoicePdf::available()) {
            return 'PDF support is not installed on the server.';
        }

        return null;
    }

    public function filename(Invoice $invoice): string
    {
        return 'Invoice-' . $invoice->fileStem() . '.pdf';
    }

    /** Shortcode values of the standard text. */
    public function data(Invoice $invoice, ?User $user = null): array
    {
        $cur = Setting::get('currency_symbol', '$');
        $user = $user ?? auth()->user();
        $r = $this->recipient($invoice);

        if ($this->kind($invoice) === self::STAY) {
            $paid = $invoice->paidSummary()['paid'];
            $snap = $invoice->booking_snapshot ?? [];
            [$from, $to] = [$invoice->period_from, $invoice->period_to];

            return [
                'first_name' => $r['name'], 'contact_name' => $r['name'], 'guest_name' => $snap['name'] ?? $r['name'],
                'company_name' => $invoice->company_id ? $r['label'] : '', 'organization' => $invoice->company_id ? $r['label'] : '',
                'invoice_period' => !$from ? '' : (!$to || $from->isSameDay($to) ? $from->format('d M Y') : $from->format('d M') . ' – ' . $to->format('d M Y')),
                'hotel_name' => Setting::get('hotel_name', 'Bellevie Hotel'), 'user' => $user->name ?? 'Bellevie Hotel Team',
                'document_number' => $invoice->number, 'document_total' => $cur . ' ' . number_format((float) $invoice->total, 2),
                'balance_due' => $cur . ' ' . number_format(max(0, round((float) $invoice->total - $paid, 2)), 2),
            ];
        }

        if ($this->kind($invoice) === self::COLLATED) {
            $paid = $invoice->paidSummary()['paid'];
            $first = trim(strtok((string) $r['name'], ' ') ?: '');
            $co = $invoice->company_snapshot ?? [];

            return [
                'first_name' => $first ?: $r['name'], 'contact_name' => $r['name'], 'company_name' => $r['label'], 'organization' => $r['label'],
                'invoice_period' => $invoice->period_from?->format('M Y') . ($invoice->period_from && $invoice->period_to && !$invoice->period_from->isSameMonth($invoice->period_to) ? ' – ' . $invoice->period_to->format('M Y') : ''),
                'hotel_name' => Setting::get('hotel_name', 'Bellevie Hotel'), 'user' => $user->name ?? 'Bellevie Hotel Team',
                'document_number' => $invoice->number, 'document_total' => $cur . ' ' . number_format((float) $invoice->total, 2),
                'balance_due' => $cur . ' ' . number_format(max(0, round((float) $invoice->total - $paid, 2)), 2),
            ];
        }

        $booking = $invoice->booking->loadMissing('room', 'payments');
        $paid = round((float) $booking->payments->sum('amount'), 2);

        return EmailTemplate::dataForBooking($booking) + [
            'document_number' => $invoice->number, 'document_total' => $cur . ' ' . number_format((float) $invoice->total, 2),
            'balance_due' => $cur . ' ' . number_format(max(0, round((float) $invoice->total - $paid, 2)), 2),
        ];
    }

    /** Standard subject and text for this invoice, from its email template. */
    public function defaults(Invoice $invoice, ?User $user = null): array
    {
        $key = match ($this->kind($invoice)) {
            self::COLLATED => 'invoice_collated',
            self::STAY     => 'invoice_stay',
            default        => 'invoice_booking',
        };
        $t = EmailTemplate::where('key', $key)->first();
        $data = $this->data($invoice, $user);

        return [
            'subject' => $t ? EmailTemplate::replaceShortcodes($t->subject, $data) : 'Invoice ' . $invoice->number . ' — ' . Setting::get('hotel_name', 'Bellevie Hotel'),
            'body'    => $t ? EmailTemplate::replaceShortcodes($t->body, $data) : "Please find attached invoice {$invoice->number}.",
        ];
    }

    public function render(Invoice $invoice, string $subject, string $body, User $sender, ?MailAccount $account): string
    {
        $hotel = Setting::get('hotel_name', 'Bellevie Hotel');

        return view('emails.lead-reply', [
            'subject' => $subject, 'bodyText' => $body, 'hotelName' => $hotel,
            'referenceLabel' => 'INVOICE', 'reference' => $invoice->number,
            'attachment' => ['name' => $this->filename($invoice), 'label' => 'Invoice ' . $invoice->number],
            'signature' => $this->letters->signatureFor($sender, $account),
            'quote' => null,
        ])->render();
    }

    /** Send it (To / Cc / From as the lead emails) and record it. Throws when the mail can't be sent: nothing is recorded then. */
    public function send(Invoice $invoice, User $sender, ?MailAccount $account, string $to, string $subject, string $body, ?string $postedCc = null): InvoiceEmail
    {
        $html = $this->render($invoice, $subject, $body, $sender, $account);
        $bytes = $this->pdf->render($invoice);
        $fromAddress = $account?->from_address ?: config('mail.from.address');
        $fromName = $account?->from_name ?: config('mail.from.name');
        $cc = \App\Support\MailCc::forSender($sender, $postedCc, $to);   // a super admin may have changed it in the composer
        $name = $this->filename($invoice);

        \App\Support\MailCc::sendingOwn(fn () => ($account ? $account->mailer() : Mail::mailer())->html($html, function ($m) use ($to, $fromAddress, $fromName, $subject, $cc, $account, $bytes, $name) {
            $m->to($to)->from($fromAddress, $fromName)->subject($subject)->attachData($bytes, $name, ['mime' => 'application/pdf']);
            if ($cc) {
                $m->cc($cc);
            }
            if ($account?->reply_to) {
                $m->replyTo($account->reply_to, $fromName);
            }
        }));

        $email = InvoiceEmail::create([
            'invoice_id' => $invoice->id, 'user_id' => $sender->id, 'mail_account_id' => $account?->id,
            'from_address' => $fromAddress, 'from_name' => $fromName, 'to_address' => $to, 'cc' => $cc ? implode(', ', $cc) : null,
            'subject' => $subject, 'body' => $body, 'html' => $html, 'attachment_name' => $name,
        ]);

        // A booking invoice also shows in the booking's "Emails sent" card.
        if ($this->kind($invoice) === self::BOOKING && $invoice->booking) {
            $invoice->booking->emails()->create([
                'user_id' => $sender->id, 'kind' => 'invoice', 'from_address' => $fromAddress, 'to_address' => $to,
                'cc' => $email->cc, 'subject' => $subject, 'body' => $body, 'html' => $html,
            ]);
            $invoice->booking->logToLeads('email', "Invoice {$invoice->number} emailed to {$to} ({$invoice->booking->booking_reference})");
        }

        return $email;
    }
}
