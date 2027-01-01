<?php

namespace App\Services\Inventory;

use App\Models\InvItem;
use App\Models\Setting;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Warning signs of stock going missing. These are signals to check, not proof:
 * a miscount, a forgotten issue slip or a broken case all look the same in the numbers.
 *
 * Signals per item (high = 3 points, medium = 1):
 *  - shortage            stock found missing at counts / bar sheets in the period, by value
 *  - repeated_shortage   short on 3 or more of its last 5 counts / bar sheets
 *  - bar_over_allowance  bar sheet shortages beyond twice the spillage allowance
 *  - high_writeoff       wastage + giveaways above a share of the item's usage
 *  - usage_spike         last 7 days' usage more than twice the usual weekly pace
 * Only posted entries count (reversed ones are left out). Every method can be narrowed to one location.
 */
class LossWatch
{
    public const LEVEL_POINTS = ['high' => 3, 'medium' => 1];

    public function __construct(private UsageForecast $usage)
    {
    }

    /**
     * Items with at least one signal, highest score first:
     * [item, signals: [[code, level, text]], score, at_risk (hotel currency)].
     */
    public function flagged(CarbonInterface $from, CarbonInterface $to, int|array|null $location = null): array
    {
        $alert = (float) Setting::get('inventory_variance_alert_value', 2000);
        $writeoffPct = (float) Setting::get('inventory_writeoff_alert_pct', 10);
        $signals = [];
        $atRisk = [];
        $add = function (int $itemId, string $code, string $level, string $text, float $value = 0) use (&$signals, &$atRisk) {
            $signals[$itemId][] = ['code' => $code, 'level' => $level, 'text' => $text];
            $atRisk[$itemId] = max($atRisk[$itemId] ?? 0, $value);
        };

        // 1. Shortages found at counts and bar sheets.
        $short = $this->postedMovements($from, $to, $location)->where('m.kind', 'count_variance')->where('m.value', '<', 0)
            ->groupBy('m.item_id')->selectRaw('m.item_id, -SUM(m.value) as value, -SUM(m.qty) as qty')->get();
        foreach ($short as $r) {
            $value = (float) $r->value;
            if ($value > $alert) {
                $add($r->item_id, 'shortage', 'high', $this->cur() . $this->money($value) . ' found missing at counts', $value);
            } elseif ($value > $alert / 2) {
                $add($r->item_id, 'shortage', 'medium', $this->cur() . $this->money($value) . ' found missing at counts', $value);
            }
        }

        // 2. Short again and again (last 5 counts / bar sheets in the last 90 days).
        $lines = DB::table('inv_document_lines as dl')->join('inv_documents as d', 'd.id', '=', 'dl.document_id')
            ->where('d.status', 'posted')->whereIn('d.type', ['count', 'bar_sheet'])->whereNotNull('dl.variance_qty')
            ->when($location !== null, fn ($q) => $q->whereIn('d.from_location_id', (array) $location))
            ->whereBetween('d.doc_date', [$to->copy()->subDays(90)->toDateString(), $to->toDateString()])
            ->orderByDesc('d.doc_date')->orderByDesc('d.id')
            ->get(['dl.item_id', 'dl.variance_qty'])->groupBy('item_id');
        foreach ($lines as $itemId => $rows) {
            $last = $rows->take(5);
            $shortCount = $last->filter(fn ($r) => (float) $r->variance_qty < -0.0005)->count();
            if ($shortCount >= 3) {
                $add($itemId, 'repeated_shortage', 'high', "Short on {$shortCount} of the last {$last->count()} counts");
            }
        }

        // 3. Bar sheet shortages beyond the spillage allowance.
        $bar = DB::table('inv_document_lines as dl')->join('inv_documents as d', 'd.id', '=', 'dl.document_id')
            ->where('d.status', 'posted')->where('d.type', 'bar_sheet')->whereNotNull('dl.variance_qty')
            ->when($location !== null, fn ($q) => $q->whereIn('d.from_location_id', (array) $location))
            ->whereBetween('d.doc_date', [$from->toDateString(), $to->toDateString()])
            ->get(['dl.item_id', 'dl.qty', 'dl.variance_qty'])->groupBy('item_id');
        $barItems = InvItem::whereIn('id', $bar->keys())->get()->keyBy('id');
        foreach ($bar as $itemId => $rows) {
            $red = $rows->filter(fn ($r) => BarMath::isRed($barItems[$itemId], (float) $r->qty, (float) $r->variance_qty))->count();
            if ($red) {
                $add($itemId, 'bar_over_allowance', $red >= 2 ? 'high' : 'medium',
                    $red === 1 ? 'One bar sheet short beyond the spillage allowance' : "{$red} bar sheets short beyond the spillage allowance");
            }
        }

        // 4. Wastage and giveaways out of proportion to usage.
        $used = $this->usage->usedByItem($from, $to, true, $location);
        $writeoffs = $this->postedMovements($from, $to, $location)->whereIn('m.kind', ['wastage', 'complimentary'])
            ->groupBy('m.item_id')->selectRaw('m.item_id, -SUM(m.value) as value')->pluck('value', 'item_id');
        foreach ($writeoffs as $itemId => $value) {
            $value = (float) $value;
            $usedValue = $used[$itemId]['value'] ?? 0;
            if ($value > 500 && $usedValue > 0 && $value / $usedValue * 100 > $writeoffPct) {
                $add($itemId, 'high_writeoff', 'medium',
                    'Wastage and giveaways are ' . round($value / $usedValue * 100) . '% of usage (' . $this->cur() . $this->money($value) . ')', $value);
            }
        }

        // 5. Usage spike: last 7 days against the 28 days before them (count corrections left out).
        $weekStart = $to->copy()->subDays(6);
        $week = $this->usage->usedByItem($weekStart, $to, false, $location);
        $base = $this->usage->usedByItem($weekStart->copy()->subDays(28), $weekStart->copy()->subDay(), false, $location);
        foreach ($week as $itemId => $w) {
            $usual = ($base[$itemId]['value'] ?? 0) / 4;
            if ($usual > 0 && $w['value'] > 2 * $usual && $w['value'] - $usual > 1000) {
                $add($itemId, 'usage_spike', 'medium',
                    'Used ' . round($w['value'] / $usual, 1) . '× the usual weekly amount in the last 7 days', $w['value'] - $usual);
            }
        }

        $items = InvItem::with('category')->whereIn('id', array_keys($signals))->get()->keyBy('id');
        $rows = [];
        foreach ($signals as $itemId => $list) {
            if (!isset($items[$itemId])) {
                continue;
            }
            $rows[] = [
                'item' => $items[$itemId],
                'signals' => $list,
                'score' => array_sum(array_map(fn ($s) => self::LEVEL_POINTS[$s['level']], $list)),
                'at_risk' => round($atRisk[$itemId] ?? 0, 2),
            ];
        }
        usort($rows, fn ($a, $b) => [$b['score'], $b['at_risk']] <=> [$a['score'], $a['at_risk']]);

        return $rows;
    }

    /** Wastage and complimentary entries per person who posted them: [user, entries, value]. */
    public function byStaff(CarbonInterface $from, CarbonInterface $to, int|array|null $location = null): array
    {
        return DB::table('inv_movements as m')->join('inv_documents as d', 'd.id', '=', 'm.document_id')
            ->leftJoin('users as u', 'u.id', '=', 'd.posted_by')
            ->where('d.status', 'posted')->whereIn('d.type', ['wastage', 'complimentary'])
            ->whereBetween('m.moved_on', [$from->toDateString(), $to->toDateString()])
            ->when($location !== null, fn ($q) => $q->whereIn('m.location_id', (array) $location))
            ->groupBy('d.posted_by', 'u.name')
            ->selectRaw('u.name as user, COUNT(DISTINCT d.id) as entries, -SUM(m.value) as value')
            ->orderByDesc('value')->get()
            ->map(fn ($r) => ['user' => $r->user ?? 'Unknown', 'entries' => (int) $r->entries, 'value' => round((float) $r->value, 2)])
            ->all();
    }

    /** Total value found missing at counts and bar sheets between two dates. */
    public function shortageValue(CarbonInterface $from, CarbonInterface $to, int|array|null $location = null): float
    {
        return round(-(float) $this->postedMovements($from, $to, $location)->where('m.kind', 'count_variance')->where('m.value', '<', 0)->sum('m.value'), 2);
    }

    /** Value found missing at counts and bar sheets per week, for the last $weeks weeks. */
    public function weeklyShortage(int $weeks = 12, ?CarbonInterface $to = null, int|array|null $location = null): array
    {
        $end = ($to ?? Carbon::today())->copy()->endOfWeek();
        $start = $end->copy()->subWeeks($weeks)->addDay()->startOfDay();
        $rows = $this->postedMovements($start, $end, $location)->where('m.kind', 'count_variance')->where('m.value', '<', 0)
            ->selectRaw('m.moved_on, -SUM(m.value) as value')->groupBy('m.moved_on')->get();

        $labels = [];
        $values = array_fill(0, $weeks, 0.0);
        for ($i = 0; $i < $weeks; $i++) {
            $labels[] = $start->copy()->addWeeks($i)->format('j M');
        }
        foreach ($rows as $r) {
            $i = intdiv((int) $start->diffInDays(Carbon::parse($r->moved_on)), 7);
            if ($i >= 0 && $i < $weeks) {
                $values[$i] = round($values[$i] + (float) $r->value, 2);
            }
        }
        return ['labels' => $labels, 'values' => $values];
    }

    private function postedMovements(CarbonInterface $from, CarbonInterface $to, int|array|null $location = null)
    {
        return DB::table('inv_movements as m')->join('inv_documents as d', 'd.id', '=', 'm.document_id')
            ->where('d.status', 'posted')
            ->whereBetween('m.moved_on', [$from->toDateString(), $to->toDateString()])
            ->when($location !== null, fn ($q) => $q->whereIn('m.location_id', (array) $location));
    }

    private function cur(): string
    {
        return ExchangeRates::symbol();
    }

    private function money(float $v): string
    {
        return number_format($v, 0);
    }
}
