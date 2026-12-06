<?php

namespace App\Services\Inventory;

/**
 * Reads an uploaded CSV into rows keyed by header. Headers are normalised (lower case, spaces and
 * dashes to "_", text in brackets dropped: "Opening qty (kg)" → opening_qty) and mapped through
 * $aliases. Handles a UTF-8 BOM, ";" or tab separated files (Excel in some locales) and
 * skips empty lines. Each row carries `_row`, its line number in the file (header = 1).
 */
class CsvReader
{
    public static function rows(string $path, array $aliases = []): array
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($text, "\n") ?: '';
        $sep = collect([',', ';', "\t"])->sortByDesc(fn ($s) => substr_count($first, $s))->first();

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        $header = null;
        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($fh, 0, $sep, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || !array_filter($cells, fn ($c) => trim((string) $c) !== '')) {
                continue;
            }
            if ($header === null) {
                $header = array_map(fn ($h) => $aliases[$k = self::key($h)] ?? $k, $cells);
                continue;
            }
            $row = ['_row' => $line];
            foreach ($header as $i => $key) {
                if ($key !== '') {
                    $row[$key] = trim((string) ($cells[$i] ?? ''));
                }
            }
            $rows[] = $row;
        }
        fclose($fh);
        return ['header' => $header ?? [], 'rows' => $rows];
    }

    public static function key(string $h): string
    {
        $h = mb_strtolower(trim(preg_replace('/\(.*?\)/', '', $h)));
        return trim(preg_replace('/[^a-z0-9]+/', '_', $h), '_');
    }

    /** Name for matching: trimmed, single spaces, lower case. */
    public static function norm(?string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $s)));
    }

    /** Name for saving: trimmed, single spaces. */
    public static function clean(?string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $s));
    }

    /** "1,234.5" / "1 234,5" / "" → float|null; false when not a number. */
    public static function number(?string $s): float|null|false
    {
        $s = str_replace([' ', "\u{00A0}"], '', trim((string) $s));
        if ($s === '') {
            return null;
        }
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^-?\d+,\d+$/', $s)) {
            $s = str_replace(',', '.', $s);
        }
        return is_numeric($s) ? (float) $s : false;
    }
}
