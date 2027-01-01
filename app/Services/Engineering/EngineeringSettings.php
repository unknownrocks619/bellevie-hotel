<?php

namespace App\Services\Engineering;

use App\Models\Setting;
use App\Services\Sheet\DayCloser;
use Illuminate\Support\Carbon;

/** The fault list, the two notice periods and who is emailed (Engineering setup): the settings table, group "engineering". */
class EngineeringSettings
{
    public const GROUP = 'engineering';
    public const DEFAULT_FAULTS = ['Not cooling', 'Leaking', 'No power', 'Noise', 'No picture', 'No internet', 'Broken', 'Other'];

    /** Setting keys. The faults are stored as a JSON list. */
    public const FAULTS = 'engineering_faults';
    public const WARRANTY_NOTICE = 'engineering_warranty_notice_days';
    public const CHECK_NOTICE = 'engineering_check_notice_days';
    public const REPORT_EMAIL = 'engineering_report_email';

    /** @return array<int, string> */
    public static function faults(): array
    {
        $list = json_decode((string) Setting::get(self::FAULTS), true);
        $list = is_array($list) ? array_values(array_filter(array_map(fn ($f) => is_string($f) ? trim($f) : '', $list), 'strlen')) : [];

        return $list ?: self::DEFAULT_FAULTS;
    }

    /** How long before a warranty ends it is warned about. */
    public static function warrantyNoticeDays(): int
    {
        return self::days(self::WARRANTY_NOTICE, 30);
    }

    /** How long before a regular check is due it shows on the work list. */
    public static function checkNoticeDays(): int
    {
        return self::days(self::CHECK_NOTICE, 7);
    }

    /** Who is emailed about each new problem; null = nobody (left empty, or not an email address). */
    public static function reportEmail(): ?string
    {
        $email = trim((string) Setting::get(self::REPORT_EMAIL));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** Today on the hotel's clock, at midnight: what warranties and check dates are compared with. */
    public static function today(): Carbon
    {
        return Carbon::parse(DayCloser::clock()->toDateString());
    }

    private static function days(string $key, int $default): int
    {
        $v = Setting::get($key);

        return is_numeric($v) && (int) $v >= 0 ? (int) $v : $default;
    }
}
