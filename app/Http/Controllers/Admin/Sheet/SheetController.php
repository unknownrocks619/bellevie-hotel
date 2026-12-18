<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Tag;
use App\Models\UserPreference;
use App\Services\Sheet\ChangeFeed;
use App\Services\Sheet\SheetService;
use App\Services\Sheet\StayMerge;
use App\Services\Sheet\StayService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Client Sheet → Daily Sheet: floor map and ledger of every room for a day, with search, filters and the user's saved views.
 * Filters are plain query parameters (building, f, company, floor, tag, q), so they are remembered per user by
 * RememberListPreferences and a saved view is just a stored query (SheetViewController).
 */
class SheetController extends Controller
{
    public const AREA = 'admin.sheet.index';

    /** Screen preferences kept per user (UserPreference key "ui"). */
    /** Rooms per page in the ledger. */

    /** Columns the ledger can be sorted by. */
    public const SORTS = ['room', 'guest', 'company', 'stay', 'rent', 'total', 'extras', 'paid', 'due', 'status', 'rooms'];

    public const UI_DEFAULTS = ['map' => true, 'density' => 'compact', 'extras' => 'sum', 'merge' => false, 'empty' => false];

    public function index(Request $request, SheetService $sheet)
    {
        $liveVersion = ChangeFeed::version();   // read before anything is drawn: a change that lands while this page is built is then reported by the next poll
        $light = $request->hasHeader('X-Live-Refresh');   // an open sheet refreshing itself: it only needs the page, not the dialogs and their data
        $user = $request->user();

        // A saved view keeps its own filters and sorting; "Everything" (no view) keeps its own, remembered by the middleware.
        $views = $this->views($user);
        $viewId = (string) $request->query('view', '');
        $activeView = null;
        if ($viewId !== '') {
            $activeView = collect($views)->firstWhere('id', $viewId);
            if (!$activeView) { // a deleted view
                return redirect()->route('admin.sheet.index', collect($request->query())->except(['view', 'sync'])->all());
            }
            $stated = $request->has('sync') || array_intersect_key($request->query(), array_flip(SheetService::FILTER_KEYS));
            if (!$stated && $activeView['query']) { // opened by address: show the view as saved
                return redirect()->route('admin.sheet.index', ['view' => $viewId, 'sync' => 1] + $activeView['query'] + array_intersect_key($request->query(), ['date' => 1]));
            }
        }

        $day = $this->day($request->query('date'));
        $buildings = Building::active()->with(['floors.rooms.tags'])->orderBy('sort_order')->orderBy('name')->get();
        $all = $request->query('building') === 'all' && $buildings->count() > 1;
        $building = $all ? null : ($buildings->firstWhere('id', (int) $request->query('building')) ?? $buildings->first());
        $selected = $all ? $buildings : ($building ? collect([$building]) : collect());

        $stays = $sheet->stays($day);
        $roomsTotal = $buildings->sum(fn ($b) => $b->floors->sum(fn ($f) => $f->rooms->count()));
        $isToday = $day->isSameDay(today());

        $filters = self::filtersFrom($request->query());
        $ui = array_merge(self::UI_DEFAULTS, UserPreference::read($user, self::AREA, 'ui', []) ?: []);
        $blocks = $selected->flatMap(fn ($b) => collect($sheet->board($b, $day, $stays))->map(fn ($blk) => $blk + ['building' => $b]))->all();
        $base = $sheet->filter($blocks, array_diff_key($filters, ['f' => 1]));
        // guests who have left are listed only under Check-out (or when someone searches for them); their rooms show as empty
        $showLeft = in_array($filters['f'], ['leaving', 'auto'], true) || $filters['q'] !== '';   // Auto continued also lists the guests moved to CONTINUE who then left
        $visible = $filters['f'] ? $sheet->filter($showLeft ? $base : $sheet->hideLeft($base), ['f' => $filters['f']]) : ($showLeft ? $base : $sheet->hideLeft($base));
        $blocks = $sheet->hideLeft($blocks);
        $matchIds = collect($visible)->flatMap(fn ($b) => collect($b['rooms'])->pluck('room.id'))->flip();

        // "Show empty rooms" off: vacant rooms leave the ledger (blocked rooms stay), unless the person is looking for them
        if (!$ui['empty'] && $filters['f'] !== 'empty' && $filters['q'] === '') {
            $visible = collect($visible)->map(function ($b) {
                $b['rooms'] = array_values(array_filter($b['rooms'], fn ($r) => !empty($r['rows']) || $r['room']->isBlocked()));

                return $b;
            })->filter(fn ($b) => $b['rooms'])->values()->all();
        }

        $pageBlocks = $this->ledger($visible, $sheet, $filters, (bool) $ui['merge']);

        if ($activeView && self::normalise($filters) != self::normalise($activeView['query'])) {
            $activeView['query'] = self::normalise($filters);
            $this->storeViewQuery($user, $viewId, $activeView['query']);
            $views = $this->views($user);
        }
        $this->rememberLast($user, $viewId);

        $view = view('admin.sheet.index', [
            'liveVersion' => $liveVersion,
            'day'         => $day,
            'isToday'     => $isToday,
            'checkinRoom' => $request->query('checkin') ? \App\Models\Sheet\Room::find((int) $request->query('checkin')) : null,   // opened from a room's history page
            'buildings'   => $buildings,
            'building'    => $building,
            'allBuildings' => $all,
            'mapBlocks'   => $blocks,
            'matchIds'    => $matchIds,
            'blocks'      => $visible,
            'pageBlocks'  => $pageBlocks,
            'counts'      => $sheet->counts($base),
            'filters'     => $filters,
            'hasFilters'  => collect($filters)->except(['building', 'dir'])->filter()->isNotEmpty(),
            'views'       => $views,
            'activeView'  => $activeView,
            'everything'  => $this->everythingQuery($user),
            'ui'          => $ui,
            'summary'     => $sheet->summary($stays, $day, $roomsTotal),
            'movement'    => $sheet->movement($day),
            'syncInfo'    => self::syncInfo(),
            'sheet'       => $sheet,
            // The "row removed from the Google Sheet" warning is its own permission (sheet.sync_warnings; super admin always).
            'syncWarnings' => $user->hasPermission('sheet', 'sync_warnings')
                ? \App\Models\Sheet\SyncWarning::open()->whereHas('stay', fn ($q) => $q->whereIn('status', ['reserved', 'in_house']))->with(['stay.room.building', 'stay.company'])->orderBy('raised_at')->get()
                    ->each(fn ($w) => $w->setRelation('twin', $user->canRoute('admin.sheet.stays.move') ? app(StayMerge::class)->twin($w->stay) : null))   // "looks like they moved to room 216"
                : collect(),
            // Guests who are in two rooms at once: the super admin picks the room that is the final one.
            'duplicates'  => $user->isSuperAdmin() ? app(StayMerge::class)->duplicates() : collect(),
            'hotel'       => Setting::get('hotel_name', 'Bellevie Hotel'),
            'companies'   => Company::active()->orderBy('name')->get(['id', 'name']),
            'tags'        => Tag::orderBy('name')->get(['id', 'name']),
            'floorsList'  => $selected->flatMap(fn ($b) => $b->floors->map(fn ($f) => ['id' => $f->id, 'label' => ($selected->count() > 1 ? $b->tabLabel() . ' · ' : '') . $f->heading()]))->values(),
            'lastRates'   => $light ? collect() : Stay::whereNotNull('company_id')->orderByDesc('id')->get(['company_id', 'rate'])->unique('company_id')->pluck('rate', 'company_id'),   // only the New check-in dialog uses it
            'methods'     => Payment::methods(),
            'currency'    => Setting::get('currency_symbol', '$'),
            'perBuilding' => $buildings->mapWithKeys(fn ($b) => [$b->id => $stays->filter(fn (Stay $s) => $b->floors->flatMap->rooms->pluck('id')->contains($s->room_id) && $s->status === 'in_house')->count()]),
        ]);

        return $light ? response($view->fragment('sx'))->header('Cache-Control', 'no-store') : $view;   // the light render: just the part the open sheet patches
    }

    /**
     * The ledger lists EVERY room of the chosen building (or of all buildings), floor by floor, on one page: no paging, so no room
     * (114, 115...) is ever hidden behind a "page 2". Each floor ends with its totals row.
     *
     * @return array the blocks to draw
     */
    private function ledger(array $visible, SheetService $sheet, array $filters, bool $merge = false): array
    {
        $sorted = $filters['sort'] !== '';
        $entries = [];
        foreach ($visible as $bi => $blk) {
            foreach ($blk['rooms'] as $r) {
                $entries[] = [$bi, $r + ['floor' => $blk['floor'], 'building' => $blk['building'] ?? null]];
            }
        }
        if ($sorted && $merge) { // one table for every floor
            $entries = $this->sortEntries($entries, $filters['sort'], $filters['dir'] ?: 'asc', $sheet);
        } elseif ($sorted) { // each floor is sorted on its own and stays in its own block
            $by = [];
            foreach ($entries as $e) {
                $by[$e[0]][] = $e;
            }
            $entries = [];
            foreach ($by as $group) {
                $entries = array_merge($entries, $this->sortEntries($group, $filters['sort'], $filters['dir'] ?: 'asc', $sheet));
            }
        }
        $flat = $sorted && $merge;

        $lastOfBlock = [];
        foreach ($entries as $i => [$bi]) {
            $lastOfBlock[$bi] = $i;
        }
        $out = [];
        foreach ($entries as $i => [$bi, $r]) {
            if ($flat) {
                // merged sorted lists are flat: no floor headings or floor totals, each room says which floor it is on
                $out[0] ??= ['floor' => null, 'building' => null, 'rooms' => [], 'last' => false, 'flat' => true, 'sum' => null, 'occupied' => 0, 'pax' => 0, 'due' => 0.0];
                $out[0]['rooms'][] = $r;
                continue;
            }
            if (!isset($out[$bi])) {
                $blk = $visible[$bi];
                $rows = collect($blk['rooms'])->flatMap(fn ($x) => $x['rows']);
                $out[$bi] = array_merge($blk, ['rooms' => [], 'last' => false, 'sum' => [
                    'total'   => $rows->sum(fn ($x) => $x['fig']['total']),
                    'resto'   => $rows->sum(fn ($x) => $x['fig']['resto']),
                    'laundry' => $rows->sum(fn ($x) => $x['fig']['laundry']),
                    'other'   => $rows->sum(fn ($x) => $x['fig']['other']),
                    'paid'    => $rows->sum(fn ($x) => $x['fig']['paid']),
                    'due'     => $rows->sum(fn ($x) => max(0, $x['fig']['due'])),
                ]]);
            }
            $out[$bi]['rooms'][] = $r;
            $out[$bi]['last'] = $lastOfBlock[$bi] === $i;
        }

        return array_values($out);
    }

    /** Room entries ordered by a column; rooms without a stay (no value) always come last. */
    private function sortEntries(array $entries, string $sort, string $dir, SheetService $sheet): array
    {
        $value = function (array $r) use ($sort, $sheet) {
            $row = $r['rows'][0] ?? null;
            if ($sort === 'room') {
                return $r['room']->number;
            }
            if (!$row) {
                return null;
            }
            $s = $row['stay'];
            $f = $row['fig'];

            return match ($sort) {
                'guest'   => mb_strtolower($s->guest_name),
                'company' => mb_strtolower($s->company->name ?? 'individual'),
                'stay'    => $s->arrival_date->timestamp,
                'rent'    => (float) $s->rate,
                'total'   => $f['total'],
                'extras'  => $f['resto'] + $f['laundry'] + $f['other'],
                'paid'    => $f['paid'],
                'due'     => $f['due'],
                'status'  => $f['due'] > 0.004 ? 1 : 0,
                'rooms'   => $sheet->roomStatus($row)->sort_order,
                default   => null,
            };
        };
        $sign = $dir === 'desc' ? -1 : 1;
        usort($entries, function (array $a, array $b) use ($value, $sign) {
            [$x, $y] = [$value($a[1]), $value($b[1])];
            if ($x === null || $y === null) {
                if ($x === $y) {
                    return strnatcasecmp($a[1]['room']->number, $b[1]['room']->number);
                }

                return $x === null ? 1 : -1; // empty rooms last, whatever the direction
            }
            $c = is_string($x) ? strnatcasecmp($x, $y) : $x <=> $y;

            return $c !== 0 ? $c * $sign : strnatcasecmp($a[1]['room']->number, $b[1]['room']->number);
        });

        return $entries;
    }

    /** The filter parameters of a query, cleaned: building, f (quick filter), company, floor, tag, q. */
    public static function filtersFrom(array $query): array
    {
        $f = in_array($query['f'] ?? '', array_keys(SheetService::QUICK), true) ? $query['f'] : '';
        $company = (string) ($query['company'] ?? '');

        return [
            'building' => (string) ($query['building'] ?? ''),
            'f'        => $f,
            'company'  => $company === 'none' || ctype_digit($company) ? $company : '',
            'floor'    => ctype_digit((string) ($query['floor'] ?? '')) ? (string) $query['floor'] : '',
            'tag'      => mb_substr(trim((string) ($query['tag'] ?? '')), 0, 60),
            'q'        => mb_substr(trim((string) ($query['q'] ?? '')), 0, 80),
            'sort'     => in_array($query['sort'] ?? '', self::SORTS, true) ? $query['sort'] : '',
            'dir'      => ($query['dir'] ?? '') === 'desc' && in_array($query['sort'] ?? '', self::SORTS, true) ? 'desc' : '', // blank = ascending
        ];
    }

    /** Empty values dropped and keys sorted, so two filters can be compared. */
    public static function normalise(array $query): array
    {
        $f = array_filter(self::filtersFrom($query), fn ($v) => $v !== '');
        ksort($f);

        return $f;
    }

    /** The filters "Everything" was left with (what the middleware remembers when no view is selected). */
    private function everythingQuery($user): array
    {
        return self::normalise(UserPreference::read($user, self::AREA) ?: []);
    }

    private function storeViewQuery($user, string $id, array $query): void
    {
        $views = collect($this->views($user))->map(fn ($v) => $v['id'] === $id ? array_merge($v, ['query' => $query]) : $v)->values()->all();
        UserPreference::write($user, self::AREA, $views, 'views');
    }

    /** Which view was open last ('' = Everything), so the sidebar link reopens it. */
    private function rememberLast($user, string $viewId): void
    {
        if (((UserPreference::read($user, self::AREA, 'last', []) ?: [])['id'] ?? '') !== $viewId) {
            UserPreference::write($user, self::AREA, ['id' => $viewId], 'last');
        }
    }

    /** Query that reopens the last view (view id + its saved filters), or null when "Everything" was last. */
    public static function lastViewQuery($user): ?array
    {
        $id = (UserPreference::read($user, self::AREA, 'last', []) ?: [])['id'] ?? '';
        $view = $id === '' ? null : collect(UserPreference::read($user, self::AREA, 'views', []) ?: [])->firstWhere('id', $id);

        return $view ? ['view' => $id, 'sync' => 1] + $view['query'] : null;
    }

    private function views($user): array
    {
        return array_values(UserPreference::read($user, self::AREA, 'views', []) ?: []);
    }

    private function day(?string $value): Carbon
    {
        try {
            return $value ? Carbon::parse($value)->startOfDay() : today();
        } catch (\Throwable) {
            return today();
        }
    }

    /** What the sync icon and the header line need (also served by pulse()). */
    public static function syncInfo(): array
    {
        return ['on' => Setting::get('sheet_google_id', '') !== '', 'checked' => Setting::get('sheet_sync_checked_at', ''), 'error' => (string) Setting::get('sheet_sync_error', ''), 'editor' => (string) Setting::get('sheet_last_editor', ''), 'edited_at' => Setting::get('sheet_last_edited_at', ''), 'ran' => \App\Models\Sheet\SyncRun::where('status', 'ok')->latest('id')->value('started_at')];
    }

    /** Hover text of the sync icon and whether it is in its "failed" state. @return array{0: string, 1: bool} */
    public static function syncTip(array $info, bool $canSyncNow): array
    {
        $when = collect([$info['checked'], $info['ran']])->filter()->map(fn ($t) => Carbon::parse($t))->sortDesc()->first();
        $bad = $info['error'] !== '';
        $tip = $bad ? 'Last Google Sheet sync failed: ' . $info['error'] . ($canSyncNow ? ' Click to try again.' : '')
            : ($when ? 'Google Sheet synced ' . $when->diffForHumans() . ($canSyncNow ? '. Click to sync now.' : '.') : 'Google Sheet connected, not synced yet' . ($canSyncNow ? '. Click to sync now.' : '.'));

        return [$tip, $bad];
    }

    /**
     * Polled by the open Daily Sheet every few seconds: a cheap "did the Google Sheet sync change anything?" answer.
     * The token moves when a sync wrote a change or the sheet's last editor changed; the page then fetches itself once and patches only
     * the rows that differ. Also carries the icon's hover text so "synced 3 minutes ago" does not go stale on a page left open.
     */
    public function pulse(Request $request)
    {
        $info = self::syncInfo();
        [$tip, $bad] = self::syncTip($info, $request->user()->canRoute('admin.sheet.sync'));

        // Live updates between staff: what other people changed since the version this page holds (see ChangeFeed). No version = ask for a reset.
        $since = $request->query('since');
        $client = (string) $request->query('client', '');
        $live = ChangeFeed::enabled()
            ? ChangeFeed::since(is_string($since) && ctype_digit($since) ? (int) $since : -1, preg_match('/^[A-Za-z0-9_-]{6,40}$/', $client) ? $client : null)
            : null;

        // `csrf` and `me`: a sheet left open across a sign-out / sign-in must not go on with the old form token (every save would fail), nor with
        // the previous person's buttons: the page takes the new token, and reloads itself if somebody else signed in.
        return response()->json(['token' => self::pulseToken(), 'clock' => self::clockToken(), 'tip' => $tip, 'bad' => $bad, 'on' => $info['on'], 'live' => $live, 'csrf' => csrf_token(), 'me' => (int) $request->user()->id])->header('Cache-Control', 'no-store');
    }

    /**
     * Moves when the hotel clock passes the check-out time + grace of today (and when the day changes): from then on the guests due out today who
     * are still in the house show CONTINUE. The open sheet compares it with the one it was drawn with and fetches itself, with no Google Sheet
     * involved (the sync token above only moves on a sync). Also moves if the check-out time or the grace is changed across the cut-off.
     */
    public static function clockToken(): string
    {
        return today()->toDateString() . '|' . (!StayService::autoContinueOn() ? 'off' : (StayService::pastLeaveBy(today()) ? 'late' : 'early'));   // 'off' → 'early' when the hotel switches it on: open sheets refresh
    }

    public static function pulseToken(): string
    {
        return (\App\Models\Sheet\SyncChange::where('direction', 'pull')->max('id') ?? 0) . '|' . Setting::get('sheet_last_edited_at', '');
    }
}
