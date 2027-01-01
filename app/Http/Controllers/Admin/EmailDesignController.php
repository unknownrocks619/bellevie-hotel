<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\BookingConfirmationMail;
use App\Mail\BookingEnquiryMail;
use App\Mail\EngineeringReportMail;
use App\Mail\LeadAlertMail;
use App\Models\Booking;
use App\Models\Document;
use App\Models\EmailTemplate;
use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\Image;
use App\Models\Lead;
use App\Models\Room;
use App\Models\Sheet\Room as SheetRoom;
use App\Models\Setting;
use App\Services\Documents\DocumentMailer;
use App\Services\ImageService;
use App\Support\MailBrand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * System → Email Design: the logo and footer line used by every email, and a live preview of each
 * email the app sends, rendered with sample data (no real guest or lead details).
 * Permission module "email_design" (view / edit).
 */
class EmailDesignController extends Controller
{
    /** key => [label, who receives it, icon] */
    public const DESIGNS = [
        'confirmation'    => ['Booking confirmation', 'Guest · sent from a booking', 'bi-envelope-check'],
        'thank_you'       => ['Thank you & review', 'Guest · after check-out', 'bi-envelope-heart'],
        'no_show'         => ['No-show apology', 'Guest · marked as a no-show', 'bi-envelope-exclamation'],
        'lead_reply'      => ['Reply to an enquiry', 'Client · sent from a lead', 'bi-reply'],
        'lead_alert'      => ['Lead alert', 'Staff · new, confirmed, lost, daily reminder', 'bi-bell'],
        'booking_enquiry' => ['Website booking enquiry', 'Staff · a guest booked on the website', 'bi-globe'],
        'engineering_report' => ['Problem reported', 'Staff · a new report for Engineering', 'bi-tools'],
        'doc_sign_link'   => ['Document signing link', 'Signer · sent from a document', 'bi-pen'],
        'doc_sign_code'   => ['Document signing code', 'Signer · sent with the signing link', 'bi-key'],
        'doc_attachment'  => ['Document by email (PDF)', 'Signer · print, sign and return', 'bi-paperclip'],
        'doc_signed'      => ['Signed document copy', 'Signer · after signing online', 'bi-patch-check'],
    ];

    public function __construct(private ImageService $images) {}

    public function index()
    {
        $logoUrl = Setting::get('email_logo_url');

        return view('admin.email-design.index', [
            'designs'   => self::DESIGNS,
            'brand'     => MailBrand::data(),
            'emailLogo' => $logoUrl ? (Image::where('url', $logoUrl)->first() ?? $logoUrl) : null,
            'ownLogo'   => (bool) $logoUrl,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'email_logo_image_id' => 'nullable|exists:images,id',
            'remove_email_logo'   => 'nullable|boolean',
            'email_footer_note'   => 'nullable|string|max:200',
        ], [], ['email_logo_image_id' => 'logo', 'email_footer_note' => 'footer line']);

        if ($request->boolean('remove_email_logo')) {
            Setting::set('email_logo_url', '');
        } elseif (!empty($data['email_logo_image_id']) && ($img = $this->images->find((int) $data['email_logo_image_id']))) {
            Setting::set('email_logo_url', $img->url);
        }
        Setting::set('email_footer_note', trim((string) ($data['email_footer_note'] ?? '')));
        Cache::flush();

        return redirect()->route('admin.email-design.index')->with('success', 'Email design saved. Every email now uses it.');
    }

    /** One email rendered with sample data, for the preview frames. */
    public function preview(string $design)
    {
        abort_unless(isset(self::DESIGNS[$design]), 404);

        $html = match ($design) {
            'confirmation', 'thank_you', 'no_show' => $this->bookingEmail($design),
            'lead_reply'                => $this->leadReply(),
            'lead_alert'                => (new LeadAlertMail(
                'New enquiry LD-2026-0087 — Ramesh Shrestha',
                'New Enquiry Received',
                'A new enquiry has been recorded. Please make first contact as soon as possible.',
                collect([$this->sampleLead()]),
            ))->render(),
            'booking_enquiry'           => (new BookingEnquiryMail($this->sampleBooking(), route('admin.email-design.index')))->render(),
            'engineering_report'        => $this->engineeringEmail(),
            'doc_sign_link', 'doc_sign_code', 'doc_attachment', 'doc_signed' => $this->documentEmail(substr($design, 4)),
        };

        return response($html)->header('Content-Security-Policy', "default-src 'none'; img-src data: https: http:; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com");
    }

    private function bookingEmail(string $kind): string
    {
        $booking = $this->sampleBooking();
        $key = ['thank_you' => 'booking_complete', 'no_show' => 'booking_no_show'][$kind] ?? 'booking_confirmation';
        $tpl = EmailTemplate::where('key', $key)->first();
        $data = EmailTemplate::dataForBooking($booking);
        $subject = $tpl ? EmailTemplate::replaceShortcodes($tpl->subject, $data) : 'Preview';
        $body = $tpl ? EmailTemplate::replaceShortcodes($tpl->body, $data)
            : "Dear Anita,\n\nThank you for choosing us." . ($kind === 'thank_you' ? "\n\n[review_button]\n\n[review_qr]" : '');

        $heading = ['thank_you' => 'Thank You for Staying With Us', 'no_show' => 'Sorry We Missed You'][$kind] ?? 'Booking Confirmed';
        return (new BookingConfirmationMail($booking, $subject, $body, $heading, null, $kind))->render();
    }

    /** A document email with a sample, unsaved document. The sample code is only ever shown here. */
    private function documentEmail(string $kind): string
    {
        $kind = $kind === 'signed' ? 'signed_copy' : $kind;
        $doc = new Document([
            'title' => 'Sample hall hire agreement', 'category' => 'Event agreement',
            'signer_name' => 'Ramesh Shrestha', 'signer_company' => 'Himal Trading Pvt. Ltd.', 'signer_title' => 'Director',
            'signer_email' => 'ramesh@example.com',
        ]);
        $mailer = app(DocumentMailer::class);
        $d = $mailer->draft($doc, $kind, auth()->user(), now()->addDays(Document::linkDays()));

        return $mailer->render($doc, $kind, $d['subject'], $d['body'], route('admin.email-design.index') . '#sample-link', '123456');
    }

    private function leadReply(): string
    {
        $user = auth()->user();
        $b = MailBrand::data();

        return view('emails.lead-reply', [
            'subject'   => 'Re: Retreat for 40 staff in February',
            'hotelName' => $b['name'],
            'reference' => 'LD-2026-0087',
            'bodyText'  => "Dear Mr. Shrestha,\n\nThank you for considering {$b['name']} for your company's annual planning retreat. I am delighted to confirm that we can host your group of 40 guests from 18 to 20 February.\n\nI have held 20 rooms and the Grand Hall for you until 10 January, and will send our detailed proposal shortly.\n\nIf you would like to visit the venue or adjust any part of the programme, I would be happy to arrange it.\n\nKind regards,\n" . $user->name,
            'signature' => [
                'name'    => $user->name,
                'title'   => $user->job_title ?? 'Sales & Events',
                'phone'   => $user->phone ?: $b['phone'],
                'email'   => $b['email'] ?: config('mail.from.address'),
                'website' => $b['website'],
            ],
            'quote'     => [
                'who'  => 'Ramesh Shrestha',
                'date' => now()->subDays(2)->format('d M Y, g:i A'),
                'text' => 'Hello, we are planning a 2-day retreat for about 40 staff in February and need rooms, a hall for presentations and meals. Could you send us a quote?',
            ],
        ])->render();
    }

    /** An unsaved booking with sample guest details. */
    private function sampleBooking(): Booking
    {
        $in = now()->addDays(10)->startOfDay();
        $nightly = 9500;
        $tax = round($nightly * 2 * ((float) Setting::get('tax_rate', 13)) / 100, 2);

        $booking = (new Booking)->forceFill([
            'booking_reference' => 'BLV-2026-0142',
            'guest_first_name'  => 'Anita',
            'guest_last_name'   => 'Sharma',
            'guest_email'       => 'anita@example.com',
            'guest_phone'       => '+977 98XXXXXXXX',
            'check_in'          => $in->toDateString(),
            'check_out'         => $in->copy()->addDays(2)->toDateString(),
            'nights'            => 2,
            'adults'            => 2,
            'children'          => 0,
            'price_per_night'   => $nightly,
            'subtotal'          => $nightly * 2,
            'tax_amount'        => $tax,
            'discount_amount'   => 0,
            'total_amount'      => $nightly * 2 + $tax,
            'status'            => 'confirmed',
            'payment_status'    => 'pending',
            'special_requests'  => 'Late arrival around 9 PM, a quiet room if possible.',
            'review_token'      => 'sample-preview', // never saved: reviewUrl() needs a token
        ]);
        $booking->setRelation('room', (new Room)->forceFill(['name' => Room::where('is_active', true)->value('name') ?? 'Deluxe King']));

        return $booking;
    }

    /** An unsaved problem report with sample details. */
    private function engineeringEmail(): string
    {
        $job = (new Job)->forceFill([
            'kind' => 'problem', 'fault' => 'Not cooling', 'details' => 'It blows warm air and drips onto the floor.',
            'noticed_by' => 'guest', 'reported_at' => now(), 'blocked_room' => true,
        ]);
        $job->setRelation('room', (new SheetRoom)->forceFill(['number' => '204']));
        $job->setRelation('asset', (new Asset)->forceFill(['type' => 'Air conditioner', 'make' => 'Frostline', 'model' => 'S12']));
        $job->setRelation('reporter', auth()->user());

        return (new EngineeringReportMail($job, 2))->render();
    }

    /** An unsaved lead with sample client details. */
    private function sampleLead(): Lead
    {
        $lead = (new Lead)->forceFill([
            'id'                => 0,
            'reference'         => 'LD-2026-0087',
            'contact_name'      => 'Ramesh Shrestha',
            'position'          => 'HR Manager',
            'organization'      => 'Sample Company Pvt. Ltd.',
            'email'             => 'ramesh@example.com',
            'phone'             => '+977 98XXXXXXXX',
            'enquiry_type'      => 'rooms_conference',
            'status'            => 'new',
            'check_in'          => now()->addMonths(2)->startOfDay()->toDateString(),
            'check_out'         => now()->addMonths(2)->addDays(2)->startOfDay()->toDateString(),
            'needs_conference'  => true,
            'conference_pax'    => 40,
            'conference_days'   => 2,
            'estimated_value'   => 1284500,
        ]);
        $lead->setRelation('assignee', null);

        return $lead;
    }
}
