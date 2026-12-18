<?php
namespace App\Support;

use App\Models\User;

/**
 * The sections of Settings and who may open them.
 *
 * Every section except Statuses is one View tick of the "Settings sections" row (settings_sections.<key>); Statuses opens for whoever can
 * see at least one of its cards (Lead status, Daily Sheet · Rooms status, Daily Sheet · Payment status), each of which has its own
 * permission row under "Statuses". All of it sits under Settings → View (see Permissions::requirements). The super admin has them all.
 *
 * Saving the General … Security forms is Settings → Edit, limited to the fields of the sections the person can open (FIELDS below),
 * so a person who can open General cannot change a Security switch by posting it by hand.
 */
class SettingsSections
{
    /** Menu order. key => [label, group, icon]. */
    public const SECTIONS = [
        'general'    => ['General', 'Hotel', 'bi-building'],
        'appearance' => ['Appearance', 'Hotel', 'bi-palette'],
        'social'     => ['Social Media', 'Hotel', 'bi-share'],
        'pricing'    => ['Pricing', 'Money', 'bi-cash-coin'],
        'payments'   => ['Payments', 'Money', 'bi-credit-card'],
        'invoices'   => ['Invoices', 'Money', 'bi-receipt'],
        'bookings'   => ['Bookings', 'Operations', 'bi-calendar-x'],
        'documents'  => ['Documents', 'Operations', 'bi-file-earmark-text'],
        'leads'      => ['Leads & Analytics', 'Operations', 'bi-bar-chart-line'],
        'statuses'   => ['Statuses', 'Operations', 'bi-palette'],
        'email'      => ['Email / SMTP', 'System', 'bi-envelope'],
        'security'   => ['Security', 'System', 'bi-shield-lock'],
    ];

    /** The cards of Statuses and the permission row behind each. */
    public const CARDS = [
        'lead'    => 'settings_lead_statuses',
        'room'    => 'settings_room_statuses',
        'payment' => 'settings_payment_statuses',
    ];

    /** Plain settings keys each form section may save (the fields of its pane). The "…_present" blocks are handled in SettingsController. */
    public const FIELDS = [
        'general'    => ['hotel_name', 'hotel_tagline', 'hotel_description', 'hotel_email', 'hotel_phone', 'hotel_address', 'hotel_city', 'hotel_country', 'map_embed'],
        'appearance' => ['primary_color', 'site_logo_type'],
        'social'     => ['facebook_url', 'instagram_url', 'twitter_url'],
        'pricing'    => ['currency', 'currency_symbol', 'tax_rate', 'vat_label', 'check_in_time', 'check_out_time'],
        'leads'      => ['lead_alert_email', 'hotel_pan_number', 'service_charge_rate', 'proforma_bank_details', 'proforma_terms'],
        'email'      => ['booking_enquiry_email', 'mail_cc_all', 'mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_from_name', 'mail_from_address'],
        'security'   => ['recaptcha_site_key', 'recaptcha_secret_key'],
    ];

    /** Can this person open the section? */
    public static function can(User $user, string $section): bool
    {
        if (!isset(self::SECTIONS[$section])) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }
        if (!$user->hasPermission('settings', 'view')) {
            return false;
        }

        return $section === 'statuses'
            ? self::cards($user) !== []
            : $user->hasPermission('settings_sections', $section);
    }

    /** Section keys this person can open, in menu order. */
    public static function available(User $user): array
    {
        return array_values(array_filter(array_keys(self::SECTIONS), fn (string $s) => self::can($user, $s)));
    }

    /** The available sections that are part of the settings form (all but Statuses). */
    public static function forms(User $user): array
    {
        return array_values(array_diff(self::available($user), ['statuses']));
    }

    /** The Statuses cards this person sees: any of lead, room, payment. */
    public static function cards(User $user): array
    {
        return array_values(array_filter(array_keys(self::CARDS), fn (string $c) => $user->hasPermission(self::CARDS[$c], 'view')));
    }

    /** Can this person do $action (view, create, edit, delete) on a Statuses card (lead, room, payment)? */
    public static function card(User $user, string $card, string $action): bool
    {
        return isset(self::CARDS[$card]) && $user->hasPermission(self::CARDS[$card], $action);
    }
}
