<?php

namespace App\Services\Sheet;

use Illuminate\Support\Carbon;

/**
 * Turns the client's Excel workbook into buildings → floors → rooms → stays.
 *
 * One tab = one building (BV2, BV3). A block starts at a header row ("R.NO. / CLIENT NAME …") and ends at the "ROOMS OCCUPIED" row;
 * each following row is a room: number, guest, pax, company, date from / to, rent, resto, laundry, other, payment, ROOMS STATUS
 * (CHECKIN / CONTINUE / CHECKOUT / EMPTY / BLOCK) and FACTURE numbers. Anything outside those blocks is ignored, including loose notes
 * typed elsewhere on the tab. The floor comes from the room number (1–11 = ground, 101 = 1, 201 = 2, SD-3001 = 3).
 */
class WorkbookParser
{
    /** ROOMS STATUS words the sheet derives by itself (spaces ignored); anything else is a custom status. */
    private const KNOWN_STATUS = ['', 'CHECKIN', 'CONTINUE', 'CHECKOUT', 'EMPTY', 'BLOCK', 'OVERDUE', 'NOTARRIVED'];

    /** @return array{buildings: array, warnings: string[]} */
    public function parse(array $sheets): array
    {
        $buildings = [];
        $warnings = [];
        foreach ($sheets as $title => $rows) {
            $b = $this->building((string) $title, $rows, $warnings);
            if ($b['rooms']) {
                $buildings[] = $b;
            } else {
                $warnings[] = "Tab “{$title}” has no room rows and was skipped.";
            }
        }

        return ['buildings' => $buildings, 'warnings' => $warnings];
    }

    private function building(string $title, array $rows, array &$warnings): array
    {
        $asOf = isset($rows[1]['B']) ? $this->date($rows[1]['B']) : null;
        $asOf ??= today();
        $rooms = [];
        $inBlock = false;

        foreach ($rows as $n => $r) {
            $a = $r['A'] ?? '';
            if ($a !== '' && preg_match('/^R\W*NO\W*$/i', $a)) {
                $inBlock = true;
                continue;
            }
            if (isset($r['B']) && stripos($r['B'], 'OCCUPIED') !== false) {
                $inBlock = false;
                continue;
            }
            if (!$inBlock || $a === '' || !preg_match('/^(?:[A-Za-z]{1,3}[\s\-]?)?\d{1,4}(?:\.0+)?$/', $a)) {
                continue;
            }
            $number = $this->roomNumber($a);
            $room = ['number' => $number, 'floor' => $this->floor($number), 'row' => $n, 'blocked' => null, 'stay' => null];
            $status = strtoupper($r['Q'] ?? '');

            if ($status === 'BLOCK') {
                $room['blocked'] = $this->sentence($r['R'] ?? '') ?: 'Blocked';
            } elseif (($r['B'] ?? '') !== '') {
                $room['stay'] = $this->stay($r, $status, $asOf, $number, $warnings);
            }

            if (isset($rooms[$number])) { // the same room number typed twice on a tab: keep the row that has the guest
                $kept = $rooms[$number];
                if (!$kept['stay'] && ($room['stay'] || $room['blocked'])) {
                    $rooms[$number] = $room;
                } elseif ($kept['stay'] && $room['stay']) {
                    $warnings[] = "{$title}: room {$number} appears twice with a guest each time; the second one (row {$n}) was skipped.";
                }
                continue;
            }
            $rooms[$number] = $room;
        }

        return ['name' => $title, 'code' => $title, 'as_of' => $asOf, 'rooms' => array_values($rooms)];
    }

    private function stay(array $r, string $status, Carbon $asOf, string $room, array &$warnings): ?array
    {
        $from = isset($r['F']) ? $this->date($r['F']) : null;
        if (!$from) {
            $warnings[] = "Room {$room}: {$r['B']} has no DATE FROM, so no stay was created for them.";

            return null;
        }
        $to = isset($r['G']) ? $this->date($r['G']) : null;
        $checkedOut = $status === 'CHECKOUT';
        $company = trim($r['E'] ?? '');

        $stay = [
            'guest'      => preg_replace('/\s+/', ' ', $r['B']),
            'pax'        => max(1, (int) ($r['D'] ?? 1)),
            'company'    => ($company === '' || strcasecmp($company, 'INDIVIDUAL') === 0) ? null : $company,
            'from'       => $from,
            'status'     => $checkedOut ? 'checked_out' : 'in_house',
            'out_on'     => $checkedOut ? ($to ?? $asOf) : null,
            'rate'       => $this->money($r['H'] ?? ''),
            'resto'      => $this->money($r['K'] ?? ''),
            'laundry'    => $this->money($r['L'] ?? ''),
            'other'      => $this->money($r['M'] ?? ''),
            'paid'       => $this->money($r['N'] ?? ''),
            'factures'   => preg_match_all('/\d+/', $r['R'] ?? '', $m) ? $m[0] : [],
            'excel_due'  => isset($r['O']) ? $this->money($r['O']) : null,
            // the ROOMS STATUS word exactly as typed (used by the Google Sheet sync, which mirrors it)
            'word' => mb_substr(preg_replace('/\s+/', ' ', strtoupper(trim($status))), 0, 30),
            // a ROOMS STATUS word that is not one the sheet already works out (CHECKIN, CONTINUE…): kept so it can map to a status of that name
            'status_word' => in_array(strtoupper(preg_replace('/\s+/', '', $status)), self::KNOWN_STATUS, true) ? null : mb_substr(strtoupper(trim($status)), 0, 30),
        ];
        $until = $checkedOut ? $stay['out_on'] : ($to ?? $asOf);
        $days = max(1, (int) $from->diffInDays($until) + 1);
        $stay['days'] = $days;
        $stay['due'] = round($days * $stay['rate'] + $stay['resto'] + $stay['laundry'] + $stay['other'] - $stay['paid'], 2);

        // Marked PAID in the sheet's STATUS column but with no (or too small a) PAYMENT amount: it is imported as paid in full,
        // so the amount shows in the Paid column instead of leaving a balance the sheet itself says is settled.
        $stay['paid_assumed'] = 0.0;
        if (strtoupper(trim($r['P'] ?? '')) === 'PAID' && $stay['due'] > 0.004) {
            $stay['paid_assumed'] = $stay['due'];
            $stay['paid'] = round($stay['paid'] + $stay['due'], 2);
            $stay['due'] = 0.0;
            if (isset($r['O']) && abs($this->money($r['O'])) > 0.5) {
                $warnings[] = "Room {$room}: {$r['B']} is marked PAID but the sheet's AMT DUE says {$r['O']}; imported as paid in full.";
            }
        }

        return $stay;
    }

    /** "101.0" → "101", "SD 3008" → "SD-3008". */
    private function roomNumber(string $a): string
    {
        $a = preg_replace('/\.0+$/', '', trim($a));
        if (preg_match('/^([A-Za-z]{1,3})[\s\-]?(\d+)$/', $a, $m)) {
            return strtoupper($m[1]) . '-' . $m[2];
        }

        return $a;
    }

    private function floor(string $number): int
    {
        $digits = preg_replace('/\D/', '', $number);
        if (strlen($digits) >= 4) {
            return (int) substr($digits, 0, -3);
        }

        return strlen($digits) === 3 ? (int) $digits[0] : 0;
    }

    private function date(string $v): ?Carbon
    {
        if (!is_numeric($v) || (float) $v < 30000) {
            return null;
        }

        return Carbon::create(1899, 12, 30)->addDays((int) floor((float) $v))->startOfDay();
    }

    private function money(string $v): float
    {
        return is_numeric($v) ? round((float) $v, 2) : 0.0;
    }

    private function sentence(string $v): string
    {
        $v = trim($v);

        return $v === '' ? '' : ucfirst(mb_strtolower($v));
    }
}
