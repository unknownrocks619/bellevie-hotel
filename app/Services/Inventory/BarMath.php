<?php

namespace App\Services\Inventory;

use App\Models\InvDocumentLine;
use App\Models\InvItem;

/**
 * Arithmetic of the daily bar closing sheet. All quantities in the item's base unit (ml for liquor).
 *
 *   sold      = small pegs × small peg ml + large pegs × large peg ml   (non-peg items: units × count factor)
 *   counted   = full bottles × bottle ml + open ml (or ml from the open bottle's weight)
 *   expected  = balance − sold − complimentary
 *   variance  = counted − expected
 *   allowance = spillage % × sold; a variance beyond 2 × allowance is "red" and needs a note.
 */
class BarMath
{
    public static function soldQty(InvItem $item, InvDocumentLine $line): float
    {
        if ($item->soldByPeg()) {
            return round((float) $line->sold_small * (float) $item->peg_small_ml + (float) $line->sold_large * (float) $item->peg_large_ml, 3);
        }
        return round((float) $line->sold_large * ($item->count_unit_factor ?: 1), 3);
    }

    /** Counted base quantity from full bottles / units and the open bottle; null when nothing was counted. */
    public static function countedQty(InvItem $item, ?float $full, ?float $openMl, ?float $openWeightG): ?float
    {
        if ($full === null && $openMl === null && $openWeightG === null) {
            return null;
        }
        if ($item->is_liquor && $item->bottle_ml > 0) {
            $open = $openWeightG !== null ? ($item->mlFromWeight($openWeightG) ?? (float) $openMl) : (float) $openMl;
            return round((float) $full * $item->bottle_ml + $open, 3);
        }
        return round((float) $full * ($item->count_unit_factor ?: 1), 3);
    }

    public static function allowance(InvItem $item, float $sold): float
    {
        return round($sold * (float) $item->spillage_pct / 100, 3);
    }

    /** A shortage beyond twice the spillage allowance (and more than a splash). */
    public static function isRed(InvItem $item, float $sold, float $variance): bool
    {
        return $variance < 0 && abs($variance) > max(2 * self::allowance($item, $sold), 5);
    }

    /** expected, variance and red flag for a line, given the current balance. */
    public static function evaluate(InvItem $item, InvDocumentLine $line, float $balance): array
    {
        $sold = self::soldQty($item, $line);
        $expected = round($balance - $sold - (float) $line->comp_qty, 3);
        $variance = $line->counted_qty === null ? null : round((float) $line->counted_qty - $expected, 3);
        return [
            'sold' => $sold, 'expected' => $expected, 'variance' => $variance,
            'allowance' => self::allowance($item, $sold),
            'red' => $variance !== null && self::isRed($item, $sold, $variance),
        ];
    }
}
