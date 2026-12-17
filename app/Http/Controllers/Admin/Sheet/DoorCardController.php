<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\Door;
use App\Models\Sheet\DoorCard;
use App\Models\Sheet\DoorDevice;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Services\Sheet\DoorCardCheck;
use App\Services\Sheet\DoorCardHistory;
use App\Services\Sheet\DoorCards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Daily Sheet → Door cards (permissions sheet.door_cards to look, sheet.door_cards_settings to set up; the Mockup is super admin only). The
 * page compares the key cards that BTLock says are live (sent by the reader program on the front-desk PC, see Api\DoorCardApiController)
 * with the guests on the sheet. Nothing on it can change a card or a door: the only things saved here are this system's own settings, the
 * reader's token and which BTLock door belongs to which room.
 */
class DoorCardController extends Controller
{
    /** The tabs of the page, in order. */
    public const TABS = ['attention' => 'Needs attention', 'cards' => 'Live cards', 'master' => 'Master cards', 'setup' => 'Set up'];

    /** The states of the Master cards tab (filter chips) and the rows of one call of it. */
    public const MASTER_STATES = ['live' => 'Live', 'ended' => 'Ended', 'disabled' => 'Disabled', 'all' => 'All'];
    public const MASTER_PAGE = 40;

    public const FLAG_LABELS = ['past_departure' => 'Past departure', 'ends_early' => 'Ends early', 'after_checkout' => 'After check-out', 'no_guest' => 'No guest', 'extra_cards' => 'Several cards', 'shared_issuer' => 'Shared login'];

    /** How much each AJAX call carries: rows of the Live cards tab, and cards / history lines of one room in the Mockup drawer. */
    public const CARDS_PAGE = 40;
    public const ROOM_CARDS_PAGE = 5;
    public const ROOM_HISTORY_PAGE = 10;

    /** The Live cards room grid: how many rooms one AJAX call carries (the page asks again until every room is in). */
    public const GRID_PAGE = 100;

    /** The two ways to look at the Live cards tab. The room grid is the default; ?view=table (or the switch) shows the table of cards. */
    public const VIEWS = ['grid', 'table'];

    public function index(Request $request, DoorCardCheck $check)
    {
        $user = $request->user();
        $canSettings = $user->hasPermission('sheet', 'door_cards_settings');
        // Master cards: its own opt-in permission; before Go live only people who set Door cards up can look (to check the card types).
        $canMaster = $user->hasPermission('sheet', 'door_cards_master') && (DoorCards::isLive() || $canSettings);
        $tab = (string) $request->query('tab', 'attention');
        if (!array_key_exists($tab, self::TABS) || ($tab === 'setup' && !$canSettings) || ($tab === 'master' && !$canMaster)) {
            $tab = 'attention';
        }
        $tabs = self::TABS;
        if (!$canSettings) {
            unset($tabs['setup']);
        }
        if (!$canMaster) {
            unset($tabs['master']);
        }

        // ?view=grid|table is only what the URL asks for; with none, the page uses the browser's remembered choice and then the grid.
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : null;

        $data = [
            'check'       => $check->run(),
            'view'        => $view,
            'live'        => DoorCards::isLive(),
            'liveSince'   => DoorCards::liveSince(),
            'stage'       => DoorCards::stage(),
            'ready'       => DoorCards::readiness(),
            'enabled'     => DoorCards::enabled(),
            'canSettings' => $canSettings,
            'canSheet'    => $user->hasPermission('sheet', 'view'),   // the room and guest on Needs attention link to the Daily Sheet only for someone who may open it
            'isBoss'      => $user->isSuperAdmin(),
            'tab'         => $tab,
            'tabs'        => $tabs,
            'masterLive'  => $canMaster ? DoorCard::master()->whereNull('disabled_at')->where(fn ($q) => $q->whereNull('end_at')->orWhere('end_at', '>', DoorCards::now()->format('Y-m-d H:i:s')))->count() : 0,
            'grace'       => DoorCards::graceMinutes(),
            'silent'      => DoorCards::silentMinutes(),
            'shared'      => implode(', ', DoorCards::sharedIssuers()),
            'checkOut'    => DoorCards::checkOutTime(),
            // A reader's token that was just made: kept for a while for the one who made it (DoorCards::holdToken), not only for one page load.
            'newToken'    => $canSettings ? (DoorCards::heldToken($user->id) ?? session('door_token')) : null,
        ];
        if ($tab === 'master') {
            $data['masterCounts'] = $this->masterCounts();
            $data['masterEvents'] = $this->masterEvents();
        }
        if ($tab === 'setup') {
            $data['cardTypes'] = DoorCards::cardTypesSeen();
            $data['devices'] = DoorDevice::active()->with('starter')->orderBy('id')->get();
            $data['revoked'] = DoorDevice::whereNotNull('revoked_at')->count();
            $data['doors'] = Door::with('room.building', 'confirmer')->orderByRaw('room_id IS NOT NULL')->orderByRaw('confirmed_at IS NOT NULL')->orderBy('door_name')->get();
            $data['liveByDoor'] = DoorCard::whereNull('disabled_at')->where('end_at', '>', DoorCards::now()->format('Y-m-d H:i:s'))->selectRaw('door_id, count(*) n')->groupBy('door_id')->pluck('n', 'door_id');
            $data['rooms'] = Room::with('building')->get()
                ->map(fn (Room $r) => ['id' => $r->id, 'label' => DoorCardCheck::roomLabel($r)])
                ->sort(fn ($a, $b) => strnatcasecmp($a['label'], $b['label']))->values();
        }

        return view('admin.sheet.door-cards', $data);
    }

    /** Super admin only: room by room, what the sheet says against what BTLock says. Looks only; saves nothing. */
    public function mockup(Request $request, DoorCardCheck $check)
    {
        // The List view's rows are not in the page (they would double its size): the page asks for them the first time List is pressed.
        if ($request->query('part') === 'list') {
            return view('admin.sheet._door-mockup-list', ['m' => $check->mockup()]);
        }

        return view('admin.sheet.door-cards-mockup', [
            'm'           => $check->mockup(),
            'enabled'     => DoorCards::enabled(),
            'canSettings' => $request->user()->hasPermission('sheet', 'door_cards_settings'),
        ]);
    }

    /**
     * One room's detail for the Mockup drawer, fetched when the room is clicked (so the page itself carries only the light grid).
     * ?part=cards|history&offset=N returns just the next few cards or history lines, so no call is ever big.
     */
    public function mockupRoom(Request $request, Room $room, DoorCardCheck $check)
    {
        return $this->roomDetail($request, $room, $check, 'admin.sheet.door-cards.mockup.room');
    }

    /**
     * The same drawer for the Live cards grid, for everyone who may see Door cards (the Mockup's own is super admin only). Only once Door cards is
     * live: before that staff see nothing from BTLock.
     */
    public function room(Request $request, Room $room, DoorCardCheck $check)
    {
        abort_unless(DoorCards::isLive(), 404);

        return $this->roomDetail($request, $room, $check, 'admin.sheet.door-cards.room');
    }

    /** One room's drawer (or its next few cards / history lines). $routeName is the route the "Show more" buttons of the drawer call again. */
    private function roomDetail(Request $request, Room $room, DoorCardCheck $check, string $routeName)
    {
        $d = $check->mockupRoom($room);
        abort_unless($d['row'], 404);
        $part = (string) $request->query('part', 'all');
        $offset = max(0, (int) $request->query('offset', 0));
        $args = ['r' => $d['row'], 'now' => $d['now'], 'started' => $d['started'], 'roomRoute' => $routeName, 'canSettings' => $request->user()->hasPermission('sheet', 'door_cards_settings')];

        return match ($part) {
            'cards'   => view('admin.sheet._door-room-cards', $args + ['offset' => $offset, 'limit' => self::ROOM_CARDS_PAGE]),
            'history' => view('admin.sheet._door-room-history', $args + ['offset' => $offset, 'limit' => self::ROOM_HISTORY_PAGE]),
            default   => view('admin.sheet._door-room-detail', $args),
        };
    }

    /** Mockup search: the rooms whose number, current or past guest, door name or card number (any card, also ended ones) contains the text. Ids only. */
    public function mockupSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['rooms' => []]);
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $rooms = Room::where('number', 'like', $like)->limit(100)->pluck('id')
            ->merge(Stay::where('guest_name', 'like', $like)->where('status', '!=', 'cancelled')->limit(300)->pluck('room_id'));
        if (DoorDevice::active()->whereNotNull('started_at')->exists()) {   // before Start nothing from BTLock is shown, so nothing from it is searched
            $rooms = $rooms->merge(Door::where('door_name', 'like', $like)->whereNotNull('room_id')->limit(100)->pluck('room_id'));
            if (ctype_digit($q)) {
                $doorIds = DoorCard::where('card_no', 'like', $q . '%')->limit(100)->pluck('door_id');
                $rooms = $rooms->merge(Door::whereIn('door_id', $doorIds)->whereNotNull('room_id')->pluck('room_id'));
            }
        }

        return response()->json(['rooms' => $rooms->filter()->unique()->values()->take(200)]);
    }

    /**
     * The Live cards tab as a room grid (the default view): the Mockup's tiles, grouped by building, for the same live data the table shows. Like the
     * table it is not in the page: the page asks for it, GRID_PAGE rooms a call (?offset=), and keeps asking until every room is in. The answer is
     * JSON: `sections` (one per building in this slice: id, name, the building's room and in-house totals, and `html` = its tiles in this slice,
     * to be appended to the building's grid), `unmatched` (the doors with live cards and no room, first call only), and `shown`/`total`/`left`.
     */
    public function grid(Request $request, DoorCardCheck $check): JsonResponse
    {
        $empty = ['sections' => [], 'unmatched' => '', 'shown' => 0, 'total' => 0, 'left' => 0];
        if (!DoorCards::isLive()) {
            return response()->json($empty);
        }
        $offset = max(0, (int) $request->query('offset', 0));
        $m = $check->mockup();
        $rows = $m['rows'];
        $page = $rows->slice($offset, self::GRID_PAGE)->values();
        $byBuilding = $rows->groupBy(fn ($r) => $r['room']->building_id);
        $sections = $page->groupBy(fn ($r) => $r['room']->building_id)->map(function ($list, $buildingId) use ($byBuilding) {
            $all = $byBuilding->get($buildingId, collect());

            return [
                'id'       => $buildingId,
                'name'     => $list->first()['room']->building?->name,
                'rooms'    => $all->count(),
                'in_house' => $all->where('state', 'in_house')->count(),
                'html'     => view('admin.sheet._door-grid-tiles', ['rows' => $list, 'roomRoute' => 'admin.sheet.door-cards.room'])->render(),
            ];
        })->values();

        return response()->json([
            'sections'  => $sections,
            'unmatched' => $offset === 0 ? view('admin.sheet._door-grid-unmatched', ['unmatched' => $m['unmatched'], 'canSettings' => $request->user()->hasPermission('sheet', 'door_cards_settings')])->render() : '',
            'shown'     => $offset + $page->count(),
            'total'     => $rows->count(),
            'left'      => max(0, $rows->count() - $offset - $page->count()),
        ])->header('Cache-Control', 'no-store');
    }
    /** The Live cards tab as a table, a page of rows at a time (40) and optionally filtered, so the tab opens at once however many cards are live. */
    public function cards(Request $request, DoorCardCheck $check): JsonResponse
    {
        if (!DoorCards::isLive()) {
            return response()->json(['html' => '', 'shown' => 0, 'total' => 0, 'left' => 0]);
        }
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $offset = max(0, (int) $request->query('offset', 0));
        $rows = $check->run()['cards'];
        if ($q !== '') {
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower(($r['room_label'] ?? '') . ' ' . ($r['door']?->door_name ?? '') . ' ' . $r['card']->card_no . ' ' . ($r['stay']?->displayName() ?? '') . ' ' . $r['card']->issuer_id), $q));
        }
        $total = $rows->count();
        $page = $rows->slice($offset, self::CARDS_PAGE)->values();

        return response()->json([
            'html'  => view('admin.sheet._door-cards-rows', ['rows' => $page, 'flagLabels' => self::FLAG_LABELS])->render(),
            'shown' => $offset + $page->count(),
            'total' => $total,
            'left'  => max(0, $total - $offset - $page->count()),
        ]);
    }

    /** The SQL of a Master cards state: live (not switched off and not past its end, or no end given), ended, disabled. */
    private function masterState($q, string $state, string $nowSql)
    {
        return match ($state) {
            'live'     => $q->whereNull('disabled_at')->where(fn ($w) => $w->whereNull('end_at')->orWhere('end_at', '>', $nowSql)),
            'ended'    => $q->whereNull('disabled_at')->whereNotNull('end_at')->where('end_at', '<=', $nowSql),
            'disabled' => $q->whereNotNull('disabled_at'),
            default    => $q,
        };
    }

    /** @return array{live:int, ended:int, disabled:int, all:int} */
    private function masterCounts(): array
    {
        $nowSql = DoorCards::now()->format('Y-m-d H:i:s');
        $r = DoorCard::master()->selectRaw('count(*) as a, sum(case when disabled_at is not null then 1 else 0 end) as d, sum(case when disabled_at is null and end_at is not null and end_at <= ? then 1 else 0 end) as e', [$nowSql])->first();
        $all = (int) ($r->a ?? 0);
        $disabled = (int) ($r->d ?? 0);
        $ended = (int) ($r->e ?? 0);

        return ['live' => $all - $disabled - $ended, 'ended' => $ended, 'disabled' => $disabled, 'all' => $all];
    }

    /** The latest changes to master cards (made, extended, switched off...), for the foot of the Master cards tab. */
    private function masterEvents()
    {
        return \App\Models\Sheet\DoorCardEvent::whereIn('card_no', DoorCard::master()->select('card_no'))->orderByDesc('id')->limit(12)->get();
    }

    /** The Master cards tab, a page of rows at a time (?state=live|ended|disabled|all, ?q= card number, type, door or BTLock login). */
    public function master(Request $request): JsonResponse
    {
        $empty = ['html' => '', 'shown' => 0, 'total' => 0, 'left' => 0];
        if (!DoorCards::isLive() && !$request->user()->hasPermission('sheet', 'door_cards_settings')) {
            return response()->json($empty);   // before Go live only the people who set it up can look
        }
        $nowSql = DoorCards::now()->format('Y-m-d H:i:s');
        $state = array_key_exists((string) $request->query('state'), self::MASTER_STATES) ? (string) $request->query('state') : 'live';
        $q = trim((string) $request->query('q', ''));
        $offset = max(0, (int) $request->query('offset', 0));

        $query = $this->masterState(DoorCard::master(), $state, $nowSql);
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $query->where(fn ($w) => $w->where('card_no', 'like', $q . '%')->orWhere('card_type', 'like', $like)->orWhere('issuer_id', 'like', $like)
                ->orWhere('disabler_id', 'like', $like)->orWhere('door_id', 'like', $like)
                ->orWhereIn('door_id', Door::where('door_name', 'like', $like)->select('door_id')));
        }
        $total = (clone $query)->count();
        $page = $query->orderByDesc('issued_at')->orderByDesc('id')->offset($offset)->limit(self::MASTER_PAGE)->get();

        $doorNames = Door::whereIn('door_id', $page->pluck('door_id')->filter()->unique())->pluck('door_name', 'door_id');
        $roomDoorIds = Door::whereNotNull('room_id')->pluck('door_id')->all();

        return response()->json([
            'html'  => view('admin.sheet._door-master-rows', ['cards' => $page, 'doorNames' => $doorNames, 'roomDoorIds' => $roomDoorIds, 'modes' => DoorCards::cardTypeModes(), 'nowSql' => $nowSql])->render(),
            'shown' => $offset + $page->count(),
            'total' => $total,
            'left'  => max(0, $total - $offset - $page->count()),
        ]);
    }

    /** Set Up > Card types: how each type BTLock reports is treated (automatic, master card, room card). */
    public function cardTypes(Request $request): RedirectResponse
    {
        // The form posts index => type and index => mode (a type code can hold characters a form key cannot), so they are matched by position.
        $data = $request->validate([
            'types'   => ['required', 'array', 'max:200'], 'types.*' => ['nullable', 'string', 'max:8'],
            'modes'   => ['required', 'array', 'max:200'], 'modes.*' => ['in:auto,master,room'],
        ]);
        $modes = [];
        foreach ($data['types'] as $i => $type) {
            if (isset($data['modes'][$i])) {
                $modes[(string) $type] = $data['modes'][$i];
            }
        }
        DoorCards::setCardTypeModes($modes);

        return $this->back('setup')->with('success', 'Card types saved.');
    }

    /** The small "card" chips of the Daily Sheet: one call for the stays on the page (up to 120 ids), only once Door cards is live. Keyed by stay id. */
    public function stayCards(Request $request, DoorCardHistory $history): JsonResponse
    {
        if (!DoorCards::isLive()) {
            return response()->json((object) []);
        }
        $ids = collect(explode(',', (string) $request->query('stays', '')))->map(fn ($i) => (int) $i)->filter()->unique()->take(120);

        return response()->json((object) $history->summaryForStays(Stay::whereIn('id', $ids)->get()));
    }

    /** The "Card issued" block of one guest's panel on the Daily Sheet, fetched when the button is pressed. */
    public function keyCards(Stay $stay, DoorCardHistory $history)
    {
        return view('admin.sheet._key-cards', ['keyCards' => DoorCards::isLive() ? $history->cardsForStay($stay) : null]);
    }

    /**
     * The reader program as a zip (the exe and the install steps), for the front-desk PC. Only people who may set Door cards up (a token is made
     * there too). The zip carries no token and no address: those are typed into the program's own setup screen.
     */
    public function download(): BinaryFileResponse
    {
        $path = DoorCards::readerPackage();
        abort_unless($path !== null, 404, 'The reader program is not in this copy of the system.');

        return response()->download($path, 'DoorCardsReader.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store']);
    }

    /** The connection pill of the Daily Sheet, asked again every minute while the sheet stays open. `connection` is null when this person sees none. */
    public function status(Request $request): JsonResponse
    {
        return response()->json(['connection' => DoorCards::connectionFor($request->user())])->header('Cache-Control', 'no-store');
    }

    /** The numbers the comparison uses and the BTLock logins that several people share. */
    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'grace'  => ['required', 'integer', 'min:0', 'max:720'],
            'silent' => ['required', 'integer', 'min:2', 'max:1440'],
            'shared' => ['nullable', 'string', 'max:500'],
        ]);
        Setting::set('doorcards_grace_minutes', (string) $data['grace'], 'sheet');
        Setting::set('doorcards_silent_minutes', (string) $data['silent'], 'sheet');
        Setting::set('doorcards_shared_issuers', trim((string) ($data['shared'] ?? '')), 'sheet');
        DoorCards::forgetBadge();

        return $this->back()->with('success', 'Door cards settings saved.');
    }

    /**
     * Make the reader's sign-in. The database keeps only a fingerprint of the token. The token itself stays on this page, for the person who made
     * it, until they press "I have copied it" or 30 minutes pass (DoorCards::holdToken); after that it cannot be shown again.
     */
    public function readerStore(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        [$device, $token] = DoorDevice::issue(trim($data['name']), $request->user()->id);
        DoorCards::holdToken($request->user()->id, $device->name, $token);

        return $this->back()->with('door_token', ['name' => $device->name, 'token' => $token])
            ->with('success', 'The reader “' . $device->name . '” was made. Its token is at the top of this page: copy it now.');
    }

    /** "I have copied it": the token is no longer kept anywhere. */
    public function readerTokenDone(Request $request): RedirectResponse
    {
        DoorCards::dropToken($request->user()->id);

        return $this->back();
    }

    /** Stop a reader signing in (a lost PC, a new token). The cards it already sent stay. */
    public function readerRevoke(DoorDevice $device): RedirectResponse
    {
        if (!$device->isRevoked()) {
            $device->update(['revoked_at' => now()]);
        }
        DoorCards::forgetBadge();

        return $this->back()->with('success', 'The reader “' . $device->name . '” can no longer sign in.');
    }

    /** "Start integration": from now the server takes what this reader sends. Until a person presses this it refuses everything (409 not_started). */
    public function readerStart(Request $request, DoorDevice $device): RedirectResponse
    {
        if ($device->isRevoked()) {
            return $this->back()->with('error', 'This reader was revoked. Make a new one.');
        }
        if (!$device->isStarted()) {
            $device->forceFill(['started_at' => now(), 'started_by' => $request->user()->id])->save();
        }
        DoorCards::forgetBadge();

        return $this->back()->with('success', 'Integration started for “' . $device->name . '”. The reader may now send BTLock\'s doors and cards. Nothing is compared or shown to staff until you check the door matches and press Go live.');
    }

    /** Match a BTLock door to a room (or clear it). Matching by hand counts as checking it; a door matched by hand is never changed by the automatic match again. */
    public function doorUpdate(Request $request, Door $door): RedirectResponse
    {
        $data = $request->validate(['room_id' => ['nullable', 'integer', 'exists:cs_rooms,id']]);
        $roomId = $data['room_id'] ?? null;
        $door->update(['room_id' => $roomId, 'mapped_by' => 'manual', 'confirmed_at' => $roomId ? now() : null, 'confirmed_by' => $roomId ? $request->user()->id : null]);
        DoorCards::forgetBadge();

        return $this->back('doors')->with('success', 'Door ' . $door->label() . ($door->room_id ? ' now belongs to room ' . DoorCardCheck::roomLabel($door->room()->with('building')->first()) . '.' : ' is no longer matched to a room.'));
    }

    /** A person has checked the match the system suggested for one door (by its name) and says it is right. */
    public function doorConfirm(Request $request, Door $door): RedirectResponse
    {
        if ($door->room_id === null) {
            return $this->back('doors')->with('error', 'Door ' . $door->label() . ' has no room to confirm. Choose one first.');
        }
        if ($door->confirmed_at === null) {
            $door->forceFill(['confirmed_at' => now(), 'confirmed_by' => $request->user()->id])->save();
        }
        DoorCards::forgetBadge();

        return $this->back('doors')->with('success', 'Door ' . $door->label() . ' is confirmed for room ' . DoorCardCheck::roomLabel($door->room()->with('building')->first()) . '.');
    }

    /** Confirm every suggested match in one go, once someone has read the list. */
    public function doorsConfirmAll(Request $request): RedirectResponse
    {
        $n = Door::whereNotNull('room_id')->whereNull('confirmed_at')->update(['confirmed_at' => now(), 'confirmed_by' => $request->user()->id]);
        DoorCards::forgetBadge();

        return $this->back('doors')->with('success', $n ? $n . ' suggested door match' . ($n === 1 ? ' was' : 'es were') . ' confirmed.' : 'There was nothing left to confirm.');
    }

    /** Go live (staff see the warnings, the Daily Sheet count and "Card issued") or take Door cards offline again. Going live needs every check on the Set up tab to pass. */
    public function live(Request $request): RedirectResponse
    {
        $on = $request->validate(['state' => ['required', 'in:on,off']])['state'] === 'on';
        if ($on && !DoorCards::readiness()['ready']) {
            return $this->back('golive')->with('error', 'Door cards cannot go live yet: something on the checklist is not done.');
        }
        DoorCards::setLive($on, $request->user()->id);

        return $this->back('golive')->with('success', $on ? 'Door cards are live. Staff with the permission now see the warnings, the Daily Sheet count and "Card issued".' : 'Door cards are offline again. The reader keeps reporting, but staff no longer see warnings.');
    }

    private function back(?string $anchor = null): RedirectResponse
    {
        return redirect()->to(route('admin.sheet.door-cards.index', ['tab' => 'setup']) . ($anchor ? '#' . $anchor : ''));
    }
}
