<?php
namespace App\Support;

use App\Models\Setting;

/**
 * Brand details shared by every email the app sends (emails/layouts/brand.blade.php):
 * name and wordmark, logo, colours, contact details for the footer.
 * Edited in System → Email Design (email_logo_url, email_footer_note) and Settings.
 */
class MailBrand
{
    public const NAVY = '#0D1B2A';
    public const GOLD = '#C9A227';
    /** Darker gold for text on white (the brand gold fails contrast for small text). */
    public const GOLD_TEXT = '#8A6D12';

    public static function data(): array
    {
        $get = function (string $key, $default = null) {
            try {
                return Setting::get($key, $default);
            } catch (\Throwable) {
                return $default; // settings table not ready (fresh install)
            }
        };

        $name = trim((string) $get('hotel_name', 'Bellevie Hotel')) ?: 'Bellevie Hotel';
        // "Bellevie Hotel" → wordmark BELLEVIE with HOTEL underneath
        $sub = null;
        $main = $name;
        if (preg_match('/^(.+?)\s+(hotel|resort|inn|lodge|suites|residences|hotel & spa)$/i', $name, $m)) {
            [$main, $sub] = [$m[1], $m[2]];
        }

        $logo = trim((string) $get('email_logo_url', ''));
        if ($logo === '' && $get('site_logo_type') === 'image') {
            $logo = trim((string) $get('logo_url', ''));
        }

        $website = rtrim((string) config('app.url'), '/');

        return [
            'name'        => $name,
            'wordmark'    => mb_strtoupper($main),
            'wordmarkSub' => $sub ? mb_strtoupper($sub) : null,
            'logo'        => $logo ?: null,
            'address'     => trim(implode(', ', array_filter([$get('hotel_address'), $get('hotel_city')])), ', '),
            'phone'       => $get('hotel_phone'),
            'email'       => $get('hotel_email'),
            'website'     => $website,
            'websiteText' => preg_replace('#^https?://(www\.)?#', '', $website),
            'footerNote'  => trim((string) $get('email_footer_note', '')) ?: null,
            'currency'    => $get('currency_symbol', '$'),
            'checkIn'     => $get('check_in_time', '14:00'),
            'checkOut'    => $get('check_out_time', '12:00'),
            'navy'        => self::NAVY,
            'gold'        => self::GOLD,
            'goldText'    => self::GOLD_TEXT,
            'serif'       => "'Cormorant Garamond', Georgia, 'Times New Roman', serif",
            'sans'        => "'Poppins', 'Helvetica Neue', Helvetica, Arial, sans-serif",
        ];
    }

    /** "14:00" → "2:00 PM" */
    public static function time(?string $value): ?string
    {
        if (!$value) {
            return null;
        }
        try {
            return \Carbon\Carbon::createFromFormat('H:i', substr($value, 0, 5))->format('g:i A');
        } catch (\Throwable) {
            return $value;
        }
    }

    public static function money(float|int|string|null $amount, ?string $currency = null): string
    {
        $currency = (string) ($currency ?? self::data()['currency']);
        return (mb_strlen($currency) > 1 ? $currency . ' ' : $currency) . number_format((float) $amount, 2);
    }
}
