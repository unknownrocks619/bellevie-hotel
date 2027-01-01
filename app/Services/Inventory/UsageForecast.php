<?php

namespace App\Services\Inventory;

use App\Models\InvCategory;
use App\Models\InvItem;
use App\Models\InvLocation;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * How fast stock is being used, and when it will run out.
 *
 * "Used" means stock that left the hotel's hands:
 *  - anything that arrives at a consumption point (kitchen, banquet, housekeeping) is treated as used
 *    the moment it arrives (net of returns and onward moves), because those places don't count stock;
 *  - everywhere else (stores, bar, minibar, engineering) stock is used when it is sold, wasted, given away,
 *    fitted into a room or a machine, or found missing at a count.
 * A reversal counts as the kind it reverses (with the opposite sign), so reversed entries cancel out.
 */
class UsageForecast
{
    public const CONSUMPTION_TYPES = ['kitchen', 'banquet', 'housekeeping'];

    /** Days of history the run rate is taken from. */
    public const WINDOW = 28;

    private const POINT_KINDS = ['purchase', 'purchase_return', 'issue_in', 'issue_out', 'transfer_in', 'transfer_out'];
    private const LOSS_KINDS = ['sold', 'wastage', 'complimentary', 'count_variance', 'fitted'];

    /**
     * Signed "used" quantity / value per movement, as SQL.
     * $withCounts = false leaves out count corrections (used by the spike check).
     */
    public static function usedSql(string $column = 'm.qty', bool $withCounts = true): string
    {
        $kind = "(CASE WHEN m.kind = 'reversal' THEN m.reason ELSE m.kind END)";
        $points = "'" . implode("','", self::CONSUMPTION_TYPES) . "'";
        $pointKinds = "'" . implode("','", self::POINT_KINDS) . "'";
        $lossKinds = "'" . implode("','", $withCounts ? self::LOSS_KINDS : array_diff(self::LOSS_KINDS, ['count_variance'])) . "'";

        return "(CASE WHEN l.type IN ($points) AND $kind IN ($pointKinds) THEN $column"
            . " WHEN l.type NOT IN ($points) AND $kind IN ($lossKinds) THEN -$column ELSE 0 END)";
    }

    /**
     * Movements joined with their location, item and category, between two dates (inclusive),
     * optionally at one location or several (an empty list is no location at all).
     */
    public static function movements(CarbonInterface $from, CarbonInterface $to, int|array|null $location = null)
    {
        return DB::table('inv_movements as m')
            ->join('inv_locations as l', 'l.id', '=', 'm.location_id')
            ->join('inv_items as i', 'i.id', '=', 'm.item_id')
            ->join('inv_categories as c', 'c.id', '=', 'i.category_id')
            ->whereBetween('m.moved_on', [$from->toDateString(), $to->toDateString()])
            ->when($location !== null, fn ($q) => $q->whereIn('m.location_id', (array) $location));
    }

    /** Used quantity (base) per item id between two dates, optionally at one location. */
    public function usedByItem(CarbonInterface $from, CarbonInterface $to, bool $withCounts = true, int|array|null $location = null): array
    {
        return self::movements($from, $to, $location)
            ->groupBy('m.item_id')
            ->selectRaw('m.item_id, SUM(' . self::usedSql('m.qty', $withCounts) . ') as used, SUM(' . self::usedSql('m.value', $withCounts) . ') as used_value')
            ->get()->keyBy('item_id')
            ->map(fn ($r) => ['qty' => (float) $r->used, 'value' => (float) $r->used_value])
            ->all();
    }

    /**
     * One row per active item with any stock or usage:
     * item, used (last 28 days, base), per_day, trend_pct, on_hand, on_order, days_cover,
     * runs_out (date|null), next_30 (base), next_30_value, status (out|critical|low|ok|idle).
     *
     * With $location: usage there only, and on order for it (lines bought for that department, or
     * delivered there with no department). Stock in hand is that location's, except for a consumption
     * point (kitchen, banquet, housekeeping), which uses up what it gets and is fed from the stores:
     * there the stores' stock is the cover.
     */
    public function itemForecasts(?int $location = null): array
    {
        $today = Carbon::today();
        $start = $today->copy()->subDays(self::WINDOW - 1);
        $recent = $this->usedByItem($start, $today, true, $location);
        $before = $this->usedByItem($start->copy()->subDays(self::WINDOW), $start->copy()->subDay(), true, $location);

        $place = $location ? InvLocation::find($location) : null;
        $stockLocations = $place && !in_array($place->type, self::CONSUMPTION_TYPES, true)
            ? collect([$place->id])
            : InvLocation::whereNotIn('type', self::CONSUMPTION_TYPES)->pluck('id');
        $onHand = DB::table('inv_balances')->whereIn('location_id', $stockLocations)
            ->groupBy('item_id')->selectRaw('item_id, SUM(qty) as qty')->pluck('qty', 'item_id');
        $onOrder = DB::table('inv_purchase_order_lines as pl')
            ->join('inv_purchase_orders as po', 'po.id', '=', 'pl.purchase_order_id')
            ->whereIn('po.status', ['pending_approval', 'ordered', 'partial'])
            ->when($location, fn ($q) => $q->where(fn ($w) => $w->where('pl.department_id', $location)
                ->orWhere(fn ($n) => $n->whereNull('pl.department_id')->where('po.location_id', $location))))
            ->groupBy('pl.item_id')
            ->selectRaw('pl.item_id, SUM(GREATEST(pl.qty - pl.received_qty - pl.rejected_qty, 0)) as qty')
            ->pluck('qty', 'item_id');

        $ids = collect(array_keys($recent))->merge($place && in_array($place->type, self::CONSUMPTION_TYPES, true) ? collect() : $onHand->filter(fn ($q) => abs($q) > 0.0005)->keys())->unique();
        $items = InvItem::with('category')->whereIn('id', $ids)->where('is_active', true)->get();

        $rows = [];
        foreach ($items as $item) {
            $used = round($recent[$item->id]['qty'] ?? 0, 3);
            $prev = $before[$item->id]['qty'] ?? 0;
            $perDay = $used / self::WINDOW;
            $stock = (float) ($onHand[$item->id] ?? 0);
            $days = $perDay > 0.0005 ? max(0, $stock) / $perDay : null;

            $rows[] = [
                'item' => $item,
                'used' => $used,
                'per_day' => round($perDay, 3),
                'trend_pct' => $prev > 0.0005 ? round(($used - $prev) / $prev * 100) : null,
                'on_hand' => round($stock, 3),
                'on_order' => round((float) ($onOrder[$item->id] ?? 0), 3),
                'days_cover' => $days === null ? null : round($days, 1),
                'runs_out' => $days === null ? null : $today->copy()->addDays((int) floor($days)),
                'next_30' => round($perDay * 30, 3),
                'next_30_value' => round($perDay * 30 * (float) $item->avg_cost, 2),
                'status' => $this->status($item, $stock, $perDay, $days),
            ];
        }

        $order = ['out' => 0, 'critical' => 1, 'low' => 2, 'ok' => 3, 'idle' => 4];
        usort($rows, fn ($a, $b) => [$order[$a['status']], $a['days_cover'] ?? INF, $a['item']->name]
            <=> [$order[$b['status']], $b['days_cover'] ?? INF, $b['item']->name]);

        return $rows;
    }

    private function status(InvItem $item, float $stock, float $perDay, ?float $days): string
    {
        if ($perDay <= 0.0005) {
            return 'idle';
        }
        if ($stock <= 0.0005) {
            return 'out';
        }
        if ($days < 7) {
            return 'critical';
        }
        if ($days < 14 || $stock <= $item->reorderBase()) {
            return 'low';
        }
        return 'ok';
    }

    /**
     * Value used per category group for the last $months months (this month included),
     * plus a projection: this month scaled to a full month, and next month at the 28-day run rate.
     *
     * @return array{labels: string[], groups: array, actual: array<string, float[]>, projected: array<string, float[]>, next_label: string, next: array<string, float>}
     */
    public function monthlyUsage(int $months = 6, int|array|null $location = null): array
    {
        $today = Carbon::today();
        $first = $today->copy()->startOfMonth()->subMonths($months - 1);
        $rows = self::movements($first, $today, $location)
            ->groupBy('c.group', DB::raw("DATE_FORMAT(m.moved_on, '%Y-%m')"))
            ->selectRaw("c.group as grp, DATE_FORMAT(m.moved_on, '%Y-%m') as ym, SUM(" . self::usedSql('m.value') . ') as used')
            ->get();

        $groups = array_keys(InvCategory::GROUPS);
        $labels = [];
        $keys = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $first->copy()->addMonths($i);
            $keys[] = $month->format('Y-m');
            $labels[] = $month->format('M Y');
        }

        $actual = array_fill_keys($groups, array_fill(0, $months, 0.0));
        foreach ($rows as $r) {
            $i = array_search($r->ym, $keys, true);
            if ($i !== false && isset($actual[$r->grp])) {
                $actual[$r->grp][$i] = round((float) $r->used, 2);
            }
        }

        // This month so far, scaled to the whole month; next month at the last 28 days' pace.
        $scale = $today->daysInMonth / $today->day;
        $recent = self::movements($today->copy()->subDays(self::WINDOW - 1), $today, $location)
            ->groupBy('c.group')->selectRaw('c.group as grp, SUM(' . self::usedSql('m.value') . ') as used')
            ->pluck('used', 'grp');
        $nextMonth = $today->copy()->startOfMonth()->addMonth();

        $projected = [];
        $next = [];
        foreach ($groups as $g) {
            $projected[$g] = array_fill(0, $months, 0.0);
            $projected[$g][$months - 1] = round($actual[$g][$months - 1] * $scale, 2);
            $next[$g] = round((float) ($recent[$g] ?? 0) / self::WINDOW * $nextMonth->daysInMonth, 2);
        }

        return ['labels' => $labels, 'groups' => InvCategory::GROUPS, 'actual' => $actual, 'projected' => $projected,
            'next_label' => $nextMonth->format('M Y'), 'next' => $next];
    }
}
