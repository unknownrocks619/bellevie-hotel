<?php

namespace App\Support;

use App\Models\User;

/**
 * Guest / client emails and phone numbers are shown in full only to users with
 * "See emails & phone numbers" (guests.see_contacts; super admins always). Everyone else sees them
 * masked (f•••••@path.org, ••••••• 012) on every admin page, the calendar, History and exports.
 * Search still matches the full value on the server. Printed proformas / invoices keep the full details.
 *
 * Blade: @contactEmail($v) / @contactPhone($v) print the (masked) value; Contact::visible() for links.
 */
class Contact
{
    public const PERMISSION = ['guests', 'see_contacts'];
    public const DOT = '•';

    /** Field names that hold contact details (History diffs, exports). */
    public const FIELDS = ['email', 'phone', 'guest_email', 'guest_phone', 'contact_email', 'contact_phone', 'to_address', 'whatsapp', 'mobile', 'alt_phone'];

    public static function visible(?User $user = null): bool
    {
        $user ??= auth()->user();
        return (bool) $user?->hasPermission(...self::PERMISSION);
    }

    public static function email(?string $value, ?User $user = null): ?string
    {
        return $value === null || $value === '' || self::visible($user) ? $value : self::maskEmail($value);
    }

    public static function phone(?string $value, ?User $user = null): ?string
    {
        return $value === null || $value === '' || self::visible($user) ? $value : self::maskPhone($value);
    }

    /** Any value: masked as an email when it has an @, else as a phone. */
    public static function any(?string $value, ?User $user = null): ?string
    {
        return str_contains((string) $value, '@') ? self::email($value, $user) : self::phone($value, $user);
    }

    // ── Search ──────────────────────────────────────────────────────────────
    // Users who see contacts match any part of an email / phone. Masked users only match when they
    // type the whole email address or the whole number (8+ digits), so a partial search can't be
    // used to rebuild a hidden value letter by letter.

    public static function orWhereEmail($query, string $column, ?string $term, ?User $user = null)
    {
        $term = trim((string) $term);
        if ($term === '') return $query;
        if (self::visible($user)) return $query->orWhere($column, 'like', "%{$term}%");

        return str_contains($term, '@') ? $query->orWhereRaw("LOWER({$column}) = ?", [mb_strtolower($term)]) : $query;
    }

    public static function orWherePhone($query, string $column, ?string $term, ?User $user = null)
    {
        $term = trim((string) $term);
        if ($term === '') return $query;
        if (self::visible($user)) return $query->orWhere($column, 'like', "%{$term}%");

        $digits = preg_replace('/\D+/', '', $term);
        if (strlen($digits) < 8 || preg_match('/[^\d\s+()\-.]/', $term)) return $query;
        $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$column}, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '')";

        // The whole number, with or without its country code.
        return $query->orWhere(fn ($q) => $q->whereRaw("{$clean} = ?", [$digits])->orWhereRaw("{$clean} like ?", ['%' . $digits])->whereRaw("LENGTH({$clean}) <= ?", [strlen($digits) + 4]));
    }

    // ── Edit forms ──────────────────────────────────────────────────────────
    // Without the permission a contact field starts empty with the masked value as its placeholder;
    // left blank it keeps the stored value (Contact::keep), typed into it replaces it.

    /** The input's value: the stored one when visible, else only what the user typed (old input). */
    public static function inputValue(?string $old, ?string $stored): ?string
    {
        if (self::visible() || !$stored) {
            return $old ?? $stored;
        }
        return $old !== null && $old !== $stored ? $old : null;
    }

    /** Placeholder for the input: the masked value when hidden, else $default. */
    public static function placeholder(?string $stored, string $default = ''): string
    {
        return !self::visible() && $stored ? self::any($stored) . ' (hidden, leave blank to keep)' : $default;
    }

    /** Whether the field can be required: never while its stored value is hidden (blank keeps it). */
    public static function canRequire(?string $stored): bool
    {
        return self::visible() || !$stored;
    }

    /**
     * Server side: for users who can't see contact details, blank (or missing) contact fields keep the
     * model's current values. Call before validating an update.
     */
    public static function keep(\Illuminate\Http\Request $request, ?\Illuminate\Database\Eloquent\Model $model, array $fields): void
    {
        if (!$model?->exists || self::visible()) {
            return;
        }
        $keep = [];
        foreach ($fields as $field) {
            if (trim((string) $request->input($field, '')) === '' && $model->{$field}) {
                $keep[$field] = $model->{$field};
            }
        }
        $request->merge($keep);
    }

    /** "fkebela@path.org" → "f••••••@path.org" (the domain stays, so staff can tell work from personal addresses). */
    public static function maskEmail(string $email): string
    {
        // A list ("a@x.com, b@y.com") masks each address.
        if (str_contains($email, ',')) {
            return collect(explode(',', $email))->map(fn ($e) => self::maskEmail(trim($e)))->join(', ');
        }
        [$local, $domain] = array_pad(explode('@', trim($email), 2), 2, '');
        $first = mb_substr($local, 0, 1);

        return $first . str_repeat(self::DOT, max(3, min(8, mb_strlen($local) - 1))) . ($domain !== '' ? '@' . $domain : '');
    }

    /**
     * Free text (timeline notes, History descriptions, flash messages): masks every email address and
     * phone-like number (8+ digits, spaces allowed, optional +) in it. Dates and amounts are left alone.
     */
    public static function text(?string $value, ?User $user = null): ?string
    {
        if ($value === null || $value === '' || self::visible($user)) {
            return $value;
        }
        $value = preg_replace_callback('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', fn ($m) => self::maskEmail($m[0]), $value);

        return preg_replace_callback('/(?<![\w\-\/.,])\+?\d[\d ]{6,}\d(?![\w\-\/.,])/', function ($m) {
            return strlen(preg_replace('/\D+/', '', $m[0])) >= 8 ? self::maskPhone($m[0]) : $m[0];
        }, $value);
    }

    /** A History field value: masked when the field holds a contact detail. */
    public static function field(string $field, mixed $value, ?User $user = null): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }
        $key = strtolower(str_contains($field, '.') ? substr($field, strrpos($field, '.') + 1) : $field);

        return in_array($key, self::FIELDS, true) ? self::any($value, $user) : self::text($value, $user);
    }

    /** "+977 9800012345" → "••••••• 345" (last 3 digits only). */
    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen($digits) <= 3) {
            return str_repeat(self::DOT, 4);
        }

        return str_repeat(self::DOT, 7) . ' ' . substr($digits, -3);
    }
}
