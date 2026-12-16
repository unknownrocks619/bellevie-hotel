<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place an invoice number comes from (booking, lead, daily-sheet guest and company invoices), set up in
 * Settings → Invoices. Every invoice keeps its year (`number_year`, from the invoice date) and its place in the series
 * (`number_seq`), so the count never depends on how the number is written: the prefix or format can change at any time.
 *
 * - yearly: the count starts again each year. continuous: it carries on across years.
 * - "Last number used in the old system" is a floor: with yearly numbers it applies to the year it was entered for.
 * - A number is never reused (deleted invoices keep theirs) and is unique within its year; the database enforces it.
 */
class InvoiceNumbering
{
    /** format key => template. {P} prefix, {YYYY} / {YY} year, {N} the padded count. */
    public const FORMATS = [
        'year-number'  => '{P}-{YYYY}-{N}',
        'short-number' => '{P}-{YY}-{N}',
        'number-short' => '{P}-{N}/{YY}',
        'number-year'  => '{P}-{N}/{YYYY}',
        'slashes'      => '{P}/{YYYY}/{N}',
    ];

    public const WITHOUT_YEAR = '{P}-{N}';

    public const MODES = ['yearly' => 'Start again at 1 each year', 'continuous' => 'Keep counting from year to year'];

    public const DIGITS = [3, 4, 5, 6];

    public static function config(): array
    {
        $format = (string) Setting::get('invoice_format', 'year-number');
        $digits = (int) Setting::get('invoice_digits', 4);
        $mode = (string) Setting::get('invoice_numbering', 'yearly');

        return [
            'prefix'       => (string) (Setting::get('invoice_prefix') ?: 'INV'),
            'numbering'    => isset(self::MODES[$mode]) ? $mode : 'yearly',
            'include_year' => (string) Setting::get('invoice_include_year', '1') !== '0',
            'format'       => isset(self::FORMATS[$format]) ? $format : 'year-number',
            'digits'       => in_array($digits, self::DIGITS, true) ? $digits : 4,
            'last'         => (int) Setting::get('invoice_last_number', 0),
            'last_year'    => (int) Setting::get('invoice_last_number_year', 0),
        ];
    }

    public static function format(int $seq, int $year, array $cfg): string
    {
        return strtr($cfg['include_year'] ? self::FORMATS[$cfg['format']] : self::WITHOUT_YEAR, [
            '{P}' => $cfg['prefix'], '{YYYY}' => (string) $year, '{YY}' => substr((string) $year, -2),
            '{N}' => str_pad((string) $seq, $cfg['digits'], '0', STR_PAD_LEFT),
        ]);
    }

    /** The highest count already used: in that year, or ever (null). Deleted invoices count. */
    public static function used(?int $year, bool $lock = false): int
    {
        return (int) Invoice::withTrashed()->when($year, fn ($q) => $q->where('number_year', $year))->when($lock, fn ($q) => $q->lockForUpdate())->max('number_seq');
    }

    /** Give the invoice its number. Must run inside the transaction that saves it (Invoice::save() sees to that). */
    public static function assign(Invoice $invoice): void
    {
        self::lock();
        $cfg = self::config();
        $year = (int) ($invoice->issue_date ?? now())->format('Y');
        $yearly = $cfg['numbering'] === 'yearly';
        $floor = !$yearly || $cfg['last_year'] === $year ? $cfg['last'] : 0;

        $seq = max(self::used($yearly ? $year : null, true), $floor);
        do {
            $number = self::format(++$seq, $year, $cfg);
        } while (Invoice::withTrashed()->where('number_year', $year)->where('number', $number)->lockForUpdate()->exists());

        $invoice->forceFill(['number' => $number, 'number_year' => $year, 'number_seq' => $seq]);
    }

    /**
     * A super admin's correction (matching the numbers of the old system). The number must be free within the invoice's year,
     * deleted invoices included. Written in the current format it moves the count too; written another way the invoice keeps
     * its place in the series, so the number it had before isn't handed out again.
     */
    public static function rename(Invoice $invoice, string $number): void
    {
        DB::transaction(function () use ($invoice, $number) {
            self::lock();
            $year = (int) ($invoice->number_year ?? $invoice->issue_date->format('Y'));
            $others = fn () => Invoice::withTrashed()->where('number_year', $year)->where('id', '!=', $invoice->id)->lockForUpdate();
            if ($others()->where('number', $number)->exists()) {
                throw ValidationException::withMessages(['number' => "Another invoice of {$year} already has the number {$number} (deleted invoices keep theirs)."]);
            }
            $seq = self::parse($number, $year, self::config());
            if ($seq === null || $others()->where('number_seq', $seq)->exists()) {
                $seq = $invoice->number_seq;
            }
            $invoice->forceFill(['number' => $number, 'number_year' => $year, 'number_seq' => $seq])->save();
        });
    }

    /** The count inside a number written in the current format, or null when it is written another way. */
    public static function parse(string $number, int $year, array $cfg): ?int
    {
        $template = $cfg['include_year'] ? self::FORMATS[$cfg['format']] : self::WITHOUT_YEAR;
        $pattern = strtr(preg_quote($template, '~'), [
            '\\{P\\}' => preg_quote($cfg['prefix'], '~'), '\\{YYYY\\}' => (string) $year, '\\{YY\\}' => substr((string) $year, -2), '\\{N\\}' => '(\\d{1,9})',
        ]);

        return preg_match('~^' . $pattern . '$~i', $number, $m) ? (int) $m[1] : null;
    }

    /** One invoice is numbered at a time: the row stays locked until the saving transaction ends. */
    private static function lock(): void
    {
        $row = fn () => DB::table('invoice_counters')->where('id', 1)->lockForUpdate()->first();
        if (!$row()) {
            DB::table('invoice_counters')->insertOrIgnore(['id' => 1]);
            $row();
        }
    }
}
