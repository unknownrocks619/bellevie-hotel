<?php
namespace App\Mail;

use App\Models\Booking;
use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public string $emailSubject,
        public string $emailBody,
        public string $heading = 'Booking Confirmed',
        public ?\App\Models\MailAccount $account = null, // the account it goes out through (From / Reply-To)
        public string $kind = 'confirmation',               // confirmation | thank_you (emails/booking-confirmation.blade.php)
        public ?\App\Models\BookingPerson $recipient = null, // another person on the booking (greeted by name); null = the primary contact
    ) {}

    public function envelope(): Envelope
    {
        if ($this->account) {
            return new Envelope(
                from: new Address($this->account->from_address, $this->account->from_name ?: Setting::get('hotel_name', 'Bellevie Hotel')),
                replyTo: $this->account->reply_to ? [new Address($this->account->reply_to, $this->account->from_name ?: null)] : [],
                subject: $this->emailSubject,
            );
        }

        // Send from the booking enquiry inbox, falling back to the general
        // hotel email, so guest replies land where staff actually check.
        $fromAddress = Setting::get('booking_enquiry_email') ?: Setting::get('hotel_email');
        $fromName    = Setting::get('mail_from_name') ?: Setting::get('hotel_name', 'Bellevie Hotel');

        return new Envelope(
            from: $fromAddress ? new Address($fromAddress, $fromName) : null,
            subject: $this->emailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.booking-confirmation',
            with: [
                'bodyText' => $this->emailBody,
                'booking'  => $this->booking,
                'heading'  => $this->heading,
                'kind'     => $this->kind,
                'recipient' => $this->recipient,
            ],
        );
    }
}
