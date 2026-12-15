<?php

namespace App\Services\Sheet;

use Illuminate\Support\Carbon;

/**
 * One tab of the client's Google Sheet as it is typed (formulas as `=…` text), with the same reading rules as the pull:
 * a room row is a row inside an `R.NO.` … `ROOMS OCCUPIED` block whose column A is a room number.
 */
class SheetTab
{
    public function __construct(public string $title, public int $sheetId, private array $rows, private WorkbookParser $parser)
    {
    }

    public static function col(string $letter): int
    {
        return ord(strtoupper($letter)) - 65;
    }

    public function label(int $row, string $col): string
    {
        return $this->title . '!' . strtoupper($col) . ($row + 1);
    }

    public function raw(int $row, string $col): mixed
    {
        $v = $this->rows[$row][self::col($col)] ?? '';

        return is_string($v) ? trim($v) : $v;
    }

    /** Text of a plain cell ('' for a formula or an empty cell). */
    public function text(int $row, string $col): string
    {
        $v = $this->raw($row, $col);

        return $v === null || $this->isFormula($v) ? '' : trim((string) $v);
    }

    public function isFormula(mixed $raw): bool
    {
        return is_string($raw) && str_starts_with($raw, '=');
    }

    public function isEmpty(int $row, string $col): bool
    {
        $v = $this->raw($row, $col);

        return $v === '' || $v === null;
    }

    /** A formula made only of numbers and + / − (what the sheet's staff type for itemised amounts). */
    public static function isSimpleSum(mixed $raw): bool
    {
        return is_string($raw) && (bool) preg_match('/^=\s*\+?\s*\d+(\.\d+)?(\s*[+\-]\s*\d+(\.\d+)?)*\s*$/', $raw);
    }

    /** The number a cell holds: typed number, a simple sum evaluated, 0 for an empty cell, null for anything else (custom formula, text). */
    public function num(int $row, string $col): ?float
    {
        return self::numOf($this->raw($row, $col));
    }

    public static function numOf(mixed $v): ?float
    {
        if ($v === '' || $v === null) {
            return 0.0;
        }
        if (is_numeric($v)) {
            return round((float) $v, 2);
        }
        if (self::isSimpleSum($v)) {
            preg_match_all('/([+\-]?)\s*(\d+(?:\.\d+)?)/', ltrim(substr($v, 1)), $m, PREG_SET_ORDER);
            $sum = 0.0;
            foreach ($m as $t) {
                $sum += ($t[1] === '-' ? -1 : 1) * (float) $t[2];
            }

            return round($sum, 2);
        }

        return null;
    }

    /** The sheet's own date in B1 (what `=$B$1` stands for). */
    public function asOf(): ?Carbon
    {
        return self::serialToDate($this->rows[0][1] ?? null);
    }

    /** A date cell: a typed date, or the sheet's `=$B$1`. */
    public function date(int $row, string $col): ?Carbon
    {
        return $this->dateOf($this->raw($row, $col));
    }

    public function dateOf(mixed $v): ?Carbon
    {
        if (is_string($v) && preg_match('/^=\s*\$?B\$?1\s*$/i', $v)) {
            return $this->asOf();
        }

        return self::serialToDate($v);
    }

    public static function serialToDate(mixed $v): ?Carbon
    {
        if (!is_numeric($v) || (float) $v < 30000) {
            return null;
        }

        return Carbon::create(1899, 12, 30)->addDays((int) floor((float) $v))->startOfDay();
    }

    public static function dateToSerial(Carbon $d): int
    {
        return (int) Carbon::create(1899, 12, 30)->startOfDay()->diffInDays($d->copy()->startOfDay());
    }

    /** The 0-based row of a room in this tab (the one with a guest when the number appears twice), or null. */
    public function findRoom(string $number): ?int
    {
        $want = mb_strtolower($this->parser->roomNumber($number));
        $inBlock = false;
        $found = null;
        foreach ($this->rows as $i => $r) {
            $a = trim((string) ($r[0] ?? ''));
            if ($a !== '' && preg_match('/^R\W*NO\W*$/i', $a)) {
                $inBlock = true;
                continue;
            }
            if (isset($r[1]) && stripos((string) $r[1], 'OCCUPIED') !== false) {
                $inBlock = false;
                continue;
            }
            if (!$inBlock || $a === '' || !preg_match('/^(?:[A-Za-z]{1,3}[\s\-]?)?\d{1,4}(?:\.0+)?$/', $a)) {
                continue;
            }
            if (mb_strtolower($this->parser->roomNumber($a)) !== $want) {
                continue;
            }
            if (trim((string) ($r[1] ?? '')) !== '') {
                return $i;
            }
            $found ??= $i;
        }

        return $found;
    }
}
