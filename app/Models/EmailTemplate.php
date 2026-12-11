<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected $fillable = ['key', 'name', 'subject', 'body'];

    /**
     * Shortcodes available for use in a template's subject/body, and a
     * human-readable description shown to admins in the editor.
     */
    public static array $shortcodes = [
        'booking_reference' => 'Booking reference number',
        'first_name'        => "Guest's first name",
        'last_name'         => "Guest's last name",
        'booking_date'      => 'Booking (check-in) date',
        'total_guest'       => 'Total number of guests',
        'room_name'         => 'Room name',
        'user'              => 'Currently logged in admin user\'s full name',
        'check_out_date'    => 'Check-out date',
        'review_link'       => 'Link to the "rate your stay" page (plain URL)',
        'review_button'     => 'A gold "Rate your stay" button linking to the review page',
        'review_qr'         => 'A QR code the guest can scan to open the review page',
        // Lead emails (templates whose key starts with "lead_")
        'contact_name'      => 'Lead: contact person\'s full name',
        'organization'      => 'Lead: company / organization',
        'lead_reference'    => 'Lead: enquiry reference (e.g. LD-2026-0001)',
        'stay_dates'        => 'Lead: stay or event dates',
        'hotel_name'        => 'Hotel name',
        // Proforma / invoice emails (templates "Lead: Send proforma" / "Lead: Send invoice")
        'document_number'   => 'Proforma / invoice: its number (e.g. PF-2026-0001)',
        'document_total'    => 'Proforma / invoice: total with currency',
        'valid_until'       => 'Proforma: date the quotation stops being valid',
        'balance_due'       => 'Invoice: what is still to pay after payments received',
        'company_name'      => 'Collated invoice: the company\'s name',
        'invoice_period'    => 'Collated invoice: the period it covers (e.g. Nov 2026)',
        // Document emails (templates whose key starts with "document_")
        'signer_name'       => 'Document: signer\'s name',
        'signer_company'    => 'Document: signer\'s company',
        'document_title'    => 'Document: title',
        'sign_link'         => 'Document: link to the signing page (plain URL)',
        'sign_button'       => 'Document: a gold "Review and sign" button linking to the signing page',
        'sign_code'         => 'Document: the 6-digit code (only in the code email; staff never see it)',
        'link_expiry_date'  => 'Document: date the signing link stops working',
    ];

    /** Templates offered when emailing a lead. */
    public function scopeForLeads($q)
    {
        return $q->where('key', 'like', 'lead\_%')->orderBy('name');
    }

    /** Shortcode values for a lead. */
    public static function dataForLead(Lead $lead, ?User $user = null, ?array $doc = null): array
    {
        $first = trim(strtok((string) $lead->contact_name, ' ') ?: '');
        $a = $lead->check_in ?? $lead->conference_start_date;
        $b = $lead->check_in ? $lead->check_out : null;
        $dates = $a ? ($b ? $a->format('d M') . ' – ' . $b->format('d M Y') : $a->format('d M Y')) : 'your dates';

        return [
            'first_name'     => $first ?: $lead->contact_name,
            'last_name'      => trim(substr((string) $lead->contact_name, strlen($first))),
            'contact_name'   => $lead->contact_name,
            'organization'   => $lead->organization,
            'lead_reference' => $lead->reference,
            'stay_dates'     => $dates,
            'booking_date'   => $a?->format('F d, Y'),
            'check_out_date' => $b?->format('F d, Y'),
            'total_guest'    => ($lead->adults + $lead->children) ?: $lead->conference_pax,
            'hotel_name'     => Setting::get('hotel_name', 'Bellevie Hotel'),
            'user'           => ($user ?? auth()->user())->name ?? 'Bellevie Hotel Team',
        ] + self::documentData($lead, $doc);
    }

    /** Proforma / invoice shortcodes ($doc comes from LeadMailer::attachableDocs; blank when nothing is attached). */
    public static function documentData(Lead $lead, ?array $doc): array
    {
        $cur = Setting::get('currency_symbol', '$');
        $model = $doc['model'] ?? null;
        $blank = ['document_number' => '', 'document_total' => '', 'valid_until' => '', 'balance_due' => ''];
        if (!$model) {
            return $blank;
        }

        return [
            'document_number' => $doc['number'],
            'document_total'  => $cur . ' ' . number_format((float) $model->total, 2),
            'valid_until'     => $doc['kind'] === 'proforma' ? ($model->valid_until?->format('d F Y') ?? '') : '',
            'balance_due'     => $doc['kind'] === 'invoice' ? $cur . ' ' . number_format(max(0, round((float) $model->total - $lead->amountPaid(), 2)), 2) : '',
        ];
    }

    /** Shortcodes that become HTML (button / image) when the email is sent, so they stay as-is in the editable text. */
    public const SEND_TIME_SHORTCODES = ['review_button', 'review_qr', 'sign_button', 'sign_code', 'sign_link'];

    /** Templates offered when sending a document. */
    public function scopeForDocuments($q)
    {
        return $q->where('key', 'like', 'document\_%')->orderBy('name');
    }

    /**
     * Shortcode values for a document email. [sign_link] / [sign_button] / [sign_code] are left for send time
     * (DocumentMailer), since the link and code only exist then.
     */
    public static function dataForDocument(Document $doc, ?User $user = null, ?\Carbon\CarbonInterface $expires = null): array
    {
        return [
            'signer_name'      => $doc->signer_name ?: 'Sir / Madam',
            'signer_company'   => $doc->signer_company,
            'document_title'   => $doc->title,
            'link_expiry_date' => ($expires ?? now()->addDays(Document::linkDays()))->format('d F Y'),
            'hotel_name'       => Setting::get('hotel_name', 'Bellevie Hotel'),
            'user'             => ($user ?? auth()->user())->name ?? 'Bellevie Hotel Team',
        ];
    }

    /**
     * Build the shortcode replacement values for a given booking.
     */
    public static function dataForBooking(Booking $booking, ?\App\Models\BookingPerson $person = null): array
    {
        return [
            'booking_reference' => $booking->booking_reference,
            'first_name'        => $person ? $person->first_name : $booking->guest_first_name,
            'last_name'         => $person ? $person->last_name : $booking->guest_last_name,
            'booking_date'      => optional($booking->check_in)->format('F d, Y'),
            'total_guest'       => $booking->adults + $booking->children,
            'room_name'         => $booking->stayLines()->pluck('room')->unique()->join(', '),
            'user'              => auth()->user()->name ?? 'Bellevie Hotel Team',
            'check_out_date'    => optional($booking->check_out)->format('F d, Y'),
            'review_link'       => $booking->reviewUrl('link'),
            'hotel_name'        => Setting::get('hotel_name', 'Bellevie Hotel'),
        ];
    }

    /**
     * Replace all [shortcode] occurrences in the given text with their values.
     */
    public static function replaceShortcodes(string $text, array $data): string
    {
        $search = [];
        $replace = [];
        foreach ($data as $key => $value) {
            $search[] = "[{$key}]";
            $replace[] = (string) $value;
        }
        return str_replace($search, $replace, $text);
    }

    /**
     * Render this template's subject/body against a booking, returning
     * ['subject' => ..., 'body' => ...] with shortcodes replaced.
     */
    public function renderForBooking(Booking $booking, ?\App\Models\BookingPerson $person = null): array
    {
        $data = self::dataForBooking($booking, $person);

        return [
            'subject' => self::replaceShortcodes($this->subject, $data),
            'body'    => self::replaceShortcodes($this->body, $data),
        ];
    }
}
