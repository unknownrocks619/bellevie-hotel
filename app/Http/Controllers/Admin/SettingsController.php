<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Image;
use App\Models\Setting;
use App\Services\ImageService;
use App\Support\InvoiceNumbering;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SettingsController extends Controller
{
    private ImageService $images;

    public function __construct(ImageService $images)
    {
        $this->images = $images;
    }

    public function index()
    {
        $settings  = Setting::all()->pluck('value', 'key')->toArray();
        $logoImage = null;
        if (!empty($settings['logo_url'])) {
            // Try to find the Image record by URL for the picker to display
            $logoImage = Image::where('url', $settings['logo_url'])->first();
        }
        $mailAccounts = \App\Models\MailAccount::withCount('users')->orderByDesc('is_default')->orderBy('name')->get();
        // Statuses tab: lead statuses (needs the "Manage lead statuses" extra) and the Daily Sheet's (Sheet Statuses permission).
        $user = auth()->user();
        $leadStatusCounts = $user->canRoute('admin.settings.lead-statuses.update') ? LeadStatusController::counts() : [];
        $sheetStatuses = $user->canRoute('admin.sheet-setup.statuses.index') ? \App\Http\Controllers\Admin\Sheet\StatusController::viewData() : null;
        return view('admin.settings.index', compact('settings', 'logoImage', 'mailAccounts', 'leadStatusCounts', 'sheetStatuses'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'hotel_name'           => 'nullable|string',
            'hotel_tagline'        => 'nullable|string',
            'hotel_description'    => 'nullable|string',
            'hotel_email'          => 'nullable|email',
            'hotel_phone'          => 'nullable|string',
            'hotel_address'        => 'nullable|string',
            'hotel_city'           => 'nullable|string',
            'hotel_country'        => 'nullable|string',
            'tax_rate'             => 'nullable|numeric|min:0',
            'vat_label'            => 'nullable|string|max:40',
            'currency'             => 'nullable|string',
            'currency_symbol'      => 'nullable|string',
            'check_in_time'        => 'nullable|string',
            'check_out_time'       => 'nullable|string',
            'facebook_url'         => 'nullable|url',
            'instagram_url'        => 'nullable|url',
            'twitter_url'          => 'nullable|url',
            'mail_host'            => 'nullable|string',
            'mail_port'            => 'nullable|integer',
            'mail_username'        => 'nullable|string',
            'mail_password'        => 'nullable|string',
            'mail_from_name'       => 'nullable|string',
            'mail_from_address'    => 'nullable|email',
            'booking_enquiry_email'=> 'nullable|email',
            'mail_cc_all'          => ['nullable', 'string', 'max:500', function ($attr, $value, $fail) {
                foreach (\App\Support\MailCc::parse($value) as $addr) {
                    if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                        $fail("“{$addr}” is not a valid email address.");
                    }
                }
            }],
            'primary_color'        => 'nullable|string',
            'site_logo_type'       => 'nullable|in:text,image',
            'map_embed'            => 'nullable|string',
            'logo_image_id'        => 'nullable|exists:images,id',
            'recaptcha_site_key'   => 'nullable|string',
            'two_factor_remember_days' => 'nullable|integer|min:0|max:' . \App\Services\TwoFactor::MAX_REMEMBER_DAYS,
            'recaptcha_secret_key' => 'nullable|string',
            'lead_alert_email'     => 'nullable|email',
            'hotel_pan_number'     => 'nullable|string|max:50',
            'service_charge_rate'  => 'nullable|numeric|min:0|max:100',
            'proforma_bank_details'=> 'nullable|string|max:2000',
            'proforma_terms'       => 'nullable|string|max:5000',
            'no_show_reasons'      => 'nullable|array|max:30',
            'no_show_reasons.*'    => 'nullable|string|max:255',
            'document_link_days'   => 'nullable|integer|min:1|max:90',
            'document_categories'  => 'nullable|array|max:30',
            'document_categories.*'=> 'nullable|string|max:120',
            'payment_banks'        => 'nullable|array|max:30',
            'payment_banks.*.name' => 'nullable|string|max:120',
            'payment_banks.*.account_name'   => 'nullable|string|max:160',
            'payment_banks.*.account_number' => 'nullable|string|max:60',
            'payment_banks.*.swift'          => 'nullable|string|max:20',
            'normalisee_url'       => 'nullable|url|max:255',
            // Invoices tab (App\Support\InvoiceNumbering)
            'invoice_prefix'       => ['required_with:invoice_settings_present', 'string', 'max:12', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/'],
            'invoice_numbering'    => ['required_with:invoice_settings_present', \Illuminate\Validation\Rule::in(array_keys(InvoiceNumbering::MODES))],
            'invoice_format'       => ['required_with:invoice_settings_present', \Illuminate\Validation\Rule::in(array_keys(InvoiceNumbering::FORMATS))],
            'invoice_digits'       => ['required_with:invoice_settings_present', \Illuminate\Validation\Rule::in(InvoiceNumbering::DIGITS)],
            'invoice_last_number'  => ['nullable', 'integer', 'min:0', 'max:9999999'],
        ], [
            'invoice_prefix.regex' => 'The prefix can use letters, numbers, dots, dashes and slashes, with no spaces.',
            'no_show_reasons.*.max' => 'A no-show reason can be at most 255 characters.',
            'document_link_days.max' => 'Signing links can last at most 90 days.',
            'document_link_days.min' => 'Signing links must last at least 1 day.',
            'document_categories.*.max' => 'A category can be at most 120 characters.',
        ]);

        $settingKeys = [
            'hotel_name', 'hotel_tagline', 'hotel_description',
            'hotel_email', 'hotel_phone', 'hotel_address', 'hotel_city', 'hotel_country',
            'currency', 'currency_symbol', 'tax_rate', 'vat_label', 'check_in_time', 'check_out_time',
            'facebook_url', 'instagram_url', 'twitter_url', 'map_embed',
            'mail_host', 'mail_port', 'mail_username', 'mail_password',
            'mail_from_name', 'mail_from_address', 'booking_enquiry_email', 'mail_cc_all',
            'primary_color', 'site_logo_type',
            'recaptcha_site_key', 'recaptcha_secret_key',
            'lead_alert_email', 'hotel_pan_number', 'service_charge_rate',
            'proforma_bank_details', 'proforma_terms',
        ];

        foreach ($settingKeys as $key) {
            if ($request->has($key)) {
                Setting::set($key, $request->input($key));
            }
        }

        // No-show reasons (Bookings tab): trimmed, blanks and duplicates dropped, order kept.
        if ($request->has('no_show_reasons_present')) {
            $reasons = collect($request->input('no_show_reasons', []))->map(fn ($r) => trim((string) $r))->filter()
                ->unique(fn ($r) => mb_strtolower($r))->values()->all();
            Setting::set('no_show_reasons', json_encode($reasons, JSON_UNESCAPED_UNICODE), 'bookings');
        }

        // Payments tab: banks (rows without a name dropped, duplicates by name + account number dropped) and the Normalisée site.
        if ($request->has('payment_settings_present')) {
            $banks = collect($request->input('payment_banks', []))
                ->map(fn ($b) => array_map(fn ($v) => trim((string) $v), array_intersect_key((array) $b + ['name' => '', 'account_name' => '', 'account_number' => '', 'swift' => ''], array_flip(['name', 'account_name', 'account_number', 'swift']))))
                ->filter(fn ($b) => $b['name'] !== '')
                ->unique(fn ($b) => mb_strtolower($b['name'] . '|' . $b['account_number']))->values()->all();
            Setting::set('payment_banks', json_encode($banks, JSON_UNESCAPED_UNICODE), 'payments');
            if ($request->filled('normalisee_url')) {
                Setting::set('normalisee_url', $request->input('normalisee_url'), 'payments');
            }
        }

        // Invoices tab: how invoice numbers are written and counted.
        if ($request->has('invoice_settings_present')) {
            Setting::set('invoice_prefix', rtrim($request->input('invoice_prefix'), '-/._'), 'invoices');
            foreach (['invoice_numbering', 'invoice_format', 'invoice_digits'] as $key) {
                Setting::set($key, (string) $request->input($key), 'invoices');
            }
            Setting::set('invoice_include_year', $request->boolean('invoice_include_year') ? '1' : '0', 'invoices');
            $last = (int) $request->input('invoice_last_number', 0);
            if ($last !== (int) Setting::get('invoice_last_number', 0)) {   // the figure belongs to the year it was entered in
                Setting::set('invoice_last_number', (string) $last, 'invoices');
                Setting::set('invoice_last_number_year', (string) now()->year, 'invoices');
            }
        }

        // Documents tab: link expiry and categories (trimmed, blanks and duplicates dropped, order kept).
        if ($request->has('document_settings_present')) {
            if ($request->filled('document_link_days')) {
                Setting::set('document_link_days', (string) (int) $request->input('document_link_days'), 'documents');
            }
            $cats = collect($request->input('document_categories', []))->map(fn ($c) => trim((string) $c))->filter()
                ->unique(fn ($c) => mb_strtolower($c))->values()->all();
            Setting::set('document_categories', json_encode($cats, JSON_UNESCAPED_UNICODE), 'documents');
        }

        // Boolean toggles — checkboxes are absent when unchecked, so handle explicitly
        Setting::set('show_featured_room_price', $request->has('show_featured_room_price') ? '1' : '0');
        Setting::set('recaptcha_enabled', $request->has('recaptcha_enabled') ? '1' : '0');
        // Two-factor sign-in (App\Services\TwoFactor). Turning it on sends signed-in users to the code / setup page on their next admin page.
        if ($request->has('two_factor_present')) {
            Setting::set('two_factor_enabled', $request->has('two_factor_enabled') ? '1' : '0', 'security');
            Setting::set('two_factor_remember_days', (string) (int) $request->input('two_factor_remember_days', 15), 'security');
        }
        if ($request->has('protect_present')) {
            Setting::set('admin_block_copy', $request->has('admin_block_copy') ? '1' : '0', 'security');
            Setting::set('admin_blur_screenshots', $request->has('admin_blur_screenshots') ? '1' : '0', 'security');
        }
        Setting::set('analytics_enabled', $request->has('analytics_enabled') ? '1' : '0', 'analytics');
        Setting::set('analytics_respect_dnt', $request->has('analytics_respect_dnt') ? '1' : '0', 'analytics');

        // Handle logo image from picker
        if ($request->filled('logo_image_id')) {
            $img = $this->images->find((int) $request->logo_image_id);
            if ($img) {
                Setting::set('logo_url', $img->url);
            }
        }

        Cache::flush();

        return back()->with('success', 'Settings saved successfully');
    }
}
