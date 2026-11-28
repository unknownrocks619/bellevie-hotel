<?php
namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Rules\Recaptcha;
use App\Services\LeadCapture;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function index()
    {
        $settings = [
            'hotel_address' => Setting::get('hotel_address'),
            'hotel_phone'   => Setting::get('hotel_phone'),
            'hotel_email'   => Setting::get('hotel_email'),
            'hotel_name'    => Setting::get('hotel_name', 'Bellevie Hotel'),
        ];

        // Load builder sections for the contact page (saved via Admin → Contact Page Builder)
        $raw      = Setting::get('contact_builder_data', '');
        $sections = $raw ? (json_decode($raw, true) ?? []) : [];

        return view('frontend.contact', compact('settings', 'sections'));
    }

    public function send(Request $request, LeadCapture $capture)
    {
        $request->validate([
            'name'    => 'required|string',
            'email'   => 'required|email',
            'phone'   => 'required|string',
            'subject' => 'required|string',
            'message' => 'required|string|min:10',
            'g-recaptcha-response' => [new Recaptcha()],
        ]);

        $capture->fromWebsite($request, [
            'contact_name' => $request->name,
            'email'        => $request->email,
            'phone'        => $request->phone,
            'enquiry_type' => $this->enquiryType($request->subject),
            'source'       => 'website_contact',
        ], "Subject: {$request->subject}\n\n{$request->message}");

        return back()->with('contact_success', 'Thank you for contacting us. We will respond shortly.');
    }

    /** Map the contact form subject onto a lead enquiry type. */
    private function enquiryType(?string $subject): string
    {
        $s = strtolower((string) $subject);
        return match (true) {
            str_contains($s, 'room') || str_contains($s, 'reservation') => 'rooms',
            str_contains($s, 'conference') || str_contains($s, 'meeting') => 'conference',
            str_contains($s, 'event') || str_contains($s, 'wedding') => 'event',
            str_contains($s, 'restaurant') || str_contains($s, 'dining') => 'restaurant',
            default => 'other',
        };
    }
}
