<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Floor;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\PushItem;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use App\Models\Sheet\SyncChange;
use App\Models\Sheet\SyncLink;
use App\Models\Sheet\SyncRun;
use App\Models\User;
use App\Services\Sheet\GoogleSheetFetcher;
use App\Services\Sheet\GoogleSheetsApi;
use App\Services\Sheet\PushQueue;
use App\Services\Sheet\SheetPush;
use App\Services\Sheet\SheetTab;
use App\Services\Sheet\StayService;
use App\Services\Sheet\SyncException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The in-memory Google Sheets: two tabs, every write recorded and applied so the next read sees it. */
class FakeSheets extends GoogleSheetsApi
{
    /** @var array<string, array> tab title => rows */
    public array $grids = [];
    public array $ids = ['BV2' => 11, 'BV3' => 12];
    public array $batches = [];
    public ?SyncException $failWrite = null;
    public ?bool $canEdit = true;
    public int $reads = 0;

    public function __construct()
    {
    }

    public function tabs(string $sheetId, bool $fresh = false): array
    {
        return collect($this->grids)->keys()->map(fn ($t) => ['title' => $t, 'id' => $this->ids[$t] ?? 99])->values()->all();
    }

    public function read(string $sheetId, string $title): array
    {
        $this->reads++;

        return $this->grids[$title];
    }

    public function write(string $sheetId, array $cells): void
    {
        if ($this->failWrite) {
            throw $this->failWrite;
        }
        $this->batches[] = $cells;
        foreach ($cells as $c) {
            $title = array_search($c['sheet'], $this->ids, true);
            $value = match ($c['type']) {
                'blank' => '', default => $c['value'],
            };
            $row = $this->grids[$title][$c['row']] ?? [];
            $row = array_pad($row, 18, '');
            $row[$c['col']] = $value;
            $this->grids[$title][$c['row']] = $row;
        }
    }

    public function canEdit(string $sheetId): ?bool
    {
        return $this->canEdit;
    }

    /** Every cell written so far as "BV2!H3 => value". */
    public function written(): array
    {
        $out = [];
        foreach ($this->batches as $b) {
            foreach ($b as $c) {
                $out[array_search($c['sheet'], $this->ids, true) . '!' . chr(65 + $c['col']) . ($c['row'] + 1)] = $c['value'];
            }
        }

        return $out;
    }
}

class SheetPushTest extends TestCase
{
    use DatabaseTransactions;

    private FakeSheets $api;
    /** @var array<string, array<string, array>> tab => room number => cells by column letter ({r} = its 1-based row number) */
    private array $rows = [];
    private array $staysByRoom = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-14 10:00:00');
        Setting::set('sheet_google_id', '1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg', 'sheet');
        Setting::set('sheet_push_mode', 'on', 'sheet');
        Setting::set('sheet_push_columns', '', 'sheet');
        Setting::set('sheet_push_retry_after', '', 'sheet');
        Setting::set('sheet_push_error', '', 'sheet');
        $this->app->instance(GoogleSheetFetcher::class, new class extends GoogleSheetFetcher {
            public function configured(): bool { return true; }
            public function keyProblem(): ?string { return null; }
            public function serviceEmail(): ?string { return 'sync@example.iam.gserviceaccount.com'; }
            public static ?string $file = null;
            public function lastEditor(string $sheetId): ?array { return ['name' => 'sync-service-account', 'at' => '2026-12-14T10:00:05Z']; }
            public function fetch(string $sheetId, ?int $limit = null): string
            {
                $copy = tempnam(sys_get_temp_dir(), 'sp') . '.xlsx';
                copy(self::$file, $copy);

                return $copy;
            }
        });
        $this->api = new FakeSheets();
        $this->app->instance(GoogleSheetsApi::class, $this->api);
    }

    protected function tearDown(): void
    {
        PushQueue::$paused = false;
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- fixtures

    private function serial(string $date): int
    {
        return SheetTab::dateToSerial(Carbon::parse($date));
    }

    /** A room row the way the client types it: formulas for days, total, due and status; plain everything else. */
    private function occupied(string $guest = 'ALPHA GUEST', array $more = []): array
    {
        return $more + [
            'B' => $guest, 'D' => 2, 'E' => 'ACME LTD', 'F' => $this->serial('2026-12-10'), 'G' => '=$B$1', 'H' => 80,
            'I' => '=G{r}-F{r}+1', 'J' => '=H{r}*I{r}', 'O' => '=+J{r}+K{r}+L{r}+M{r}-N{r}', 'P' => '=IF(O{r}<=0,"PAID",IF(O{r}>0,"DUE",0))', 'Q' => 'CONTINUE',
        ];
    }

    /** Put a guest in the sheet and in the system, as they would be after a pull (the link holds what the sheet had). */
    private function guestIn(string $tab, string $number, string $guest = 'ALPHA GUEST', array $cells = [], array $stay = [], array $state = []): Stay
    {
        $this->rows[$tab][$number] = $cells ?: $this->occupied($guest);
        $b = Building::firstOrCreate(['code' => $tab], ['name' => $tab, 'is_active' => true, 'sort_order' => 1]);
        $floor = Floor::firstOrCreate(['building_id' => $b->id, 'number' => 1]);
        $room = Room::firstOrCreate(['building_id' => $b->id, 'number' => $number], ['floor_id' => $floor->id, 'status' => 'active']);
        $company = Company::firstOrCreate(['name' => 'ACME LTD'], ['invoice_type' => 'individual', 'is_active' => true]);
        $was = PushQueue::$paused;
        PushQueue::$paused = true;
        $s = Stay::create($stay + ['room_id' => $room->id, 'company_id' => $company->id, 'guest_name' => $guest, 'pax' => 2, 'arrival_date' => '2026-12-10', 'status' => 'in_house', 'rate' => 80]);
        $key = 's|' . strtolower($tab) . '|' . strtolower($number) . '|2026-12-10';
        SyncLink::create(['kind' => 'stay', 'key' => $key, 'stay_id' => $s->id, 'room_id' => $room->id, 'last_seen_at' => now(), 'last_state' => $state + [
            'guest' => $guest, 'company' => 'ACME LTD', 'pax' => 2, 'rate' => 80.0, 'status' => 'in_house', 'out_on' => null,
            'resto' => 0.0, 'laundry' => 0.0, 'other' => 0.0, 'paid' => 0.0, 'factures' => [], 'word' => 'CONTINUE',
        ]]);
        PushQueue::$paused = $was;

        return $s;
    }

    private function emptyRoom(string $tab, string $number, array $cells = ['Q' => 'EMPTY']): Room
    {
        $this->rows[$tab][$number] = $cells;
        $b = Building::firstOrCreate(['code' => $tab], ['name' => $tab, 'is_active' => true, 'sort_order' => 1]);
        $floor = Floor::firstOrCreate(['building_id' => $b->id, 'number' => 1]);

        return Room::firstOrCreate(['building_id' => $b->id, 'number' => $number], ['floor_id' => $floor->id, 'status' => 'active']);
    }

    /** Build every tab's grid (row 1 = the sheet's date, row 2 = headers, then one row per room) and hand it to the fake. */
    private function publish(): void
    {
        foreach ($this->rows as $tab => $rooms) {
            $grid = [0 => [1 => $this->serial('2026-12-14')], 1 => ['R.NO.', 'CLIENT NAME']];
            $n = 3;
            foreach ($rooms as $number => $cells) {
                $row = array_fill(0, 18, '');
                $row[0] = (string) $number;
                foreach ($cells as $col => $v) {
                    $row[ord($col) - 65] = is_string($v) ? str_replace('{r}', (string) $n, $v) : $v;
                }
                $grid[] = $row;
                $this->staysByRoom[$tab][$number] = $n - 1;   // 0-based index
                $n++;
            }
            $grid[] = [1 => 'ROOMS OCCUPIED'];
            $this->api->grids[$tab] = $grid;
        }
        PushItem::query()->delete();
    }

    private function cell(string $tab, string $room, string $col): mixed
    {
        $v = $this->api->grids[$tab][$this->staysByRoom[$tab][$room]][ord($col) - 65] ?? '';

        return $v;
    }

    private function push(string $trigger = 'manual'): ?SyncRun
    {
        return app(SheetPush::class)->run($trigger);
    }

    private function admin(string $name = 'Rita Staff', string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => $name, 'email' => uniqid('sp') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([\App\Services\TwoFactor::SESSION => $u->id]);
    }

    // ---- the cells

    public function test_a_rent_change_writes_only_the_rent_cell_by_the_user_who_made_it_and_never_the_formula_columns(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $this->actingAs($this->admin('Rita Staff'));

        $stay->update(['rate' => 100]);
        $this->assertSame(1, PushItem::pending()->count());
        $this->assertSame('Rita Staff', PushItem::pending()->first()->user_name);

        $run = $this->push();

        $this->assertSame('ok', $run->status);
        $this->assertSame('push', $run->direction);
        $this->assertSame(['BV2!H3' => 100.0], $this->api->written());
        $this->assertSame('=H3*I3', $this->cell('BV2', '101', 'J'), 'the formula columns are left alone');
        $this->assertSame(0, PushItem::pending()->count());

        $c = SyncChange::where('run_id', $run->id)->first();
        $this->assertSame(['push', 'pushed', 'Rent', 'BV2!H3', 'Rita Staff'], [$c->direction, $c->kind, $c->field, $c->cell, $c->user_name]);
        $this->assertSame(['80', '100'], [$c->old_value, $c->new_value]);
        $this->assertEquals(100, SyncLink::where('stay_id', $stay->id)->first()->last_state['rate'], 'the baseline moves so the next pull sees no change');
    }

    public function test_name_pax_company_and_arrival_are_sent_and_the_link_follows_the_new_arrival(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $other = Company::create(['name' => 'BETA SA', 'invoice_type' => 'individual', 'is_active' => true]);

        $stay->update(['guest_name' => 'ALPHA GUEST SR', 'pax' => 3, 'company_id' => $other->id, 'arrival_date' => '2026-12-11']);
        $this->push();

        $this->assertSame(['BV2!B3' => 'ALPHA GUEST SR', 'BV2!D3' => 3, 'BV2!E3' => 'BETA SA', 'BV2!F3' => $this->serial('2026-12-11')], array_map(fn ($v) => is_float($v) ? (int) $v : $v, $this->api->written()));
        $link = SyncLink::where('stay_id', $stay->id)->first();
        $this->assertSame('s|bv2|101|2026-12-11', $link->key);
        $this->assertSame('ALPHA GUEST SR', $link->last_state['guest']);
    }

    public function test_a_company_removed_in_the_system_becomes_individual_in_the_sheet(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();

        $stay->update(['company_id' => null]);
        $this->push();

        $this->assertSame('INDIVIDUAL', $this->cell('BV2', '101', 'E'));
    }

    public function test_an_amount_typed_as_a_sum_is_extended_not_replaced_and_a_plain_amount_is_written(): void
    {
        $stay = $this->guestIn('BV2', '101', cells: $this->occupied('ALPHA GUEST', ['K' => '=46+32', 'L' => 25]), state: ['resto' => 78.0, 'laundry' => 25.0]);
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 78, 'charged_on' => '2026-12-12']);
        Charge::create(['stay_id' => $stay->id, 'kind' => 'laundry', 'amount' => 25, 'charged_on' => '2026-12-12']);
        PushItem::query()->delete();
        $this->publish();

        $this->actingAs($this->admin());
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 10, 'charged_on' => '2026-12-13']);
        Charge::create(['stay_id' => $stay->id, 'kind' => 'laundry', 'amount' => 5, 'charged_on' => '2026-12-13']);
        $this->push();

        $this->assertSame('=46+32+10', $this->cell('BV2', '101', 'K'), 'their itemised sum is kept and the new amount added');
        $this->assertEquals(30, $this->cell('BV2', '101', 'L'));
        $this->assertSame('=H3*I3', $this->cell('BV2', '101', 'J'));

        // a charge removed again: the difference is subtracted, never a guess at which term it was
        Charge::where('stay_id', $stay->id)->where('amount', 10)->first()->delete();
        $this->push();
        $this->assertSame('=46+32+10-10', $this->cell('BV2', '101', 'K'));
    }

    public function test_an_amount_that_is_back_to_zero_clears_the_cell_and_a_custom_formula_is_not_touched(): void
    {
        $stay = $this->guestIn('BV2', '101', cells: $this->occupied('ALPHA GUEST', ['K' => 40, 'M' => '=SUM(A1:A2)']), state: ['resto' => 40.0]);
        $c = Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 40, 'charged_on' => '2026-12-12']);
        $this->publish();

        $c->delete();
        Charge::create(['stay_id' => $stay->id, 'kind' => 'other', 'amount' => 9, 'charged_on' => '2026-12-12']);
        $run = $this->push();

        $this->assertSame('', $this->cell('BV2', '101', 'K'));
        $this->assertSame('=SUM(A1:A2)', $this->cell('BV2', '101', 'M'));
        $this->assertSame(1, SyncChange::where('run_id', $run->id)->where('kind', 'push_skipped')->where('message', 'like', '%formula%')->count());
    }

    public function test_a_payment_is_sent_to_the_payment_column_including_a_company_payment_spread_over_stays(): void
    {
        $a = $this->guestIn('BV2', '101', 'ALPHA GUEST');
        $b = $this->guestIn('BV2', '102', 'BRAVO GUEST');
        $this->publish();

        $pay = Payment::create(['amount' => 100, 'paid_on' => '2026-12-13', 'method' => 'cash']);
        PaymentAllocation::create(['payment_id' => $pay->id, 'stay_id' => $a->id, 'amount' => 60]);
        PaymentAllocation::create(['payment_id' => $pay->id, 'stay_id' => $b->id, 'amount' => 40]);
        $this->push();

        $this->assertEquals(60, $this->cell('BV2', '101', 'N'));
        $this->assertEquals(40, $this->cell('BV2', '102', 'N'));
        $this->assertSame('=+J3+K3+L3+M3-N3', $this->cell('BV2', '101', 'O'), 'the due amount and its status stay formulas');

        $pay->allocations()->get()->each->delete();
        $pay->delete();
        $this->push();
        $this->assertSame('', $this->cell('BV2', '101', 'N'));
    }

    public function test_check_out_writes_the_status_word_and_the_date_and_reopening_restores_the_sheets_today_formula(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();

        app(StayService::class)->checkOut($stay, Carbon::parse('2026-12-14'));
        $this->push();
        $this->assertSame('CHECKOUT', $this->cell('BV2', '101', 'Q'));
        $this->assertEquals($this->serial('2026-12-14'), $this->cell('BV2', '101', 'G'));
        $link = SyncLink::where('stay_id', $stay->id)->first();
        $this->assertSame(['checked_out', '2026-12-14', 'CHECKOUT'], [$link->last_state['status'], $link->last_state['out_on'], $link->last_state['word']]);

        app(StayService::class)->reopen($stay->fresh());
        $this->push();
        $this->assertSame('CONTINUE', $this->cell('BV2', '101', 'Q'));
        $this->assertSame('=$B$1', $this->cell('BV2', '101', 'G'));
    }

    public function test_our_extra_room_statuses_map_to_the_sheets_dropdown_and_unknown_ones_are_not_sent(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $mk = function (string $name) {
            $st = Status::create(['kind' => 'room', 'key' => null, 'name' => $name, 'color' => '#999999', 'is_default' => false, 'is_active' => true, 'sort_order' => 99]);
            Status::flush();

            return $st;
        };

        $stay->update(['status_id' => $mk('NOT ARRIVED')->id]);
        $this->push();
        $this->assertSame('RESERVED', $this->cell('BV2', '101', 'Q'));

        $stay->update(['status_id' => $mk('VIP ARRIVAL')->id]);
        $run = $this->push();
        $this->assertSame('RESERVED', $this->cell('BV2', '101', 'Q'), 'a word the dropdown does not have is not written');
        $this->assertSame(1, SyncChange::where('run_id', $run->id)->where('kind', 'push_skipped')->where('message', 'like', '%VIP ARRIVAL%')->count());
    }

    public function test_plain_days_total_due_and_status_cells_are_kept_in_line_but_formulas_never_are(): void
    {
        $plain = $this->occupied('ALPHA GUEST', ['I' => 5, 'J' => 400, 'O' => 400, 'P' => 'DUE']);
        $stay = $this->guestIn('BV2', '101', cells: $plain);
        $this->publish();

        $stay->update(['rate' => 100]);
        $this->push();

        $this->assertEquals(100, $this->cell('BV2', '101', 'H'));
        $this->assertEquals(5, $this->cell('BV2', '101', 'I'));
        $this->assertEquals(500, $this->cell('BV2', '101', 'J'));
        $this->assertEquals(500, $this->cell('BV2', '101', 'O'));
        $this->assertSame('DUE', $this->cell('BV2', '101', 'P'));

        $pay = Payment::create(['amount' => 500, 'paid_on' => '2026-12-13', 'method' => 'cash']);
        PaymentAllocation::create(['payment_id' => $pay->id, 'stay_id' => $stay->id, 'amount' => 500]);
        $this->push();
        $this->assertEquals(0, $this->cell('BV2', '101', 'O'));
        $this->assertSame('PAID', $this->cell('BV2', '101', 'P'));
    }

    // ---- the right tab, the right row

    public function test_the_change_goes_to_the_right_tab_when_two_buildings_have_the_same_room_number(): void
    {
        $this->guestIn('BV2', '101', 'ALPHA GUEST');
        $beta = $this->guestIn('BV3', '101', 'BETA GUEST');
        $this->publish();
        $before2 = $this->api->grids['BV2'];

        $beta->update(['rate' => 120]);
        $this->push();

        $this->assertSame(['BV3!H3' => 120.0], $this->api->written());
        $this->assertSame(12, $this->api->batches[0][0]['sheet'], 'the BV3 tab id');
        $this->assertSame($before2, $this->api->grids['BV2'], 'the other tab is untouched');
        $this->assertSame('BV3', SyncChange::where('direction', 'push')->first()->building);
    }

    public function test_the_row_is_found_by_room_number_even_when_rows_moved_and_nothing_is_sent_to_a_different_guests_row(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->emptyRoom('BV2', '100');   // a new row above shifts 101 down
        $this->rows['BV2'] = ['100' => $this->rows['BV2']['100'], '101' => $this->rows['BV2']['101']];
        $this->publish();

        $stay->update(['rate' => 95]);
        $this->push();
        $this->assertSame(['BV2!H4' => 95.0], $this->api->written());

        // someone else is in that row now
        $this->api->grids['BV2'][3][1] = 'SOMEONE ELSE';
        $stay->update(['rate' => 99]);
        $run = $this->push();
        $this->assertSame(['BV2!H4' => 95.0], $this->api->written(), 'nothing new was written');
        $note = SyncChange::where('run_id', $run->id)->first();
        $this->assertSame('push_skipped', $note->kind);
        $this->assertStringContainsString('SOMEONE ELSE', $note->message);
    }

    public function test_a_building_without_a_tab_is_reported_and_nothing_is_written(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $stay->room->building->update(['code' => 'ANNEX', 'name' => 'Annex']);
        $stay->update(['rate' => 90]);

        $run = $this->push();

        $this->assertSame([], $this->api->batches);
        $this->assertStringContainsString('no tab called “ANNEX”', SyncChange::where('run_id', $run->id)->first()->message);
    }

    // ---- the sheet wins

    public function test_a_cell_changed_in_the_sheet_since_the_last_pull_is_not_overwritten(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $this->api->grids['BV2'][2][7] = 90;   // someone typed 90 in the sheet; the pull has not seen it yet

        $stay->update(['rate' => 100]);
        $run = $this->push();

        $this->assertSame([], $this->api->batches);
        $note = SyncChange::where('run_id', $run->id)->first();
        $this->assertSame('push_skipped', $note->kind);
        $this->assertStringContainsString('The sheet wins', $note->message);
        $this->assertStringContainsString('BV2!H3', $note->message);
        $this->assertSame(0, PushItem::pending()->count(), 'not retried: the pull will bring the sheet value in');
    }

    public function test_nothing_is_written_when_the_sheet_already_has_the_value(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $this->api->grids['BV2'][2][7] = 100;   // typed in the sheet the same value
        $stay->update(['rate' => 100]);

        $run = $this->push();

        $this->assertSame([], $this->api->batches);
        $this->assertStringContainsString('already had', $run->message);
    }

    // ---- new guests

    public function test_a_guest_checked_in_here_is_written_to_an_empty_row_and_linked_so_the_pull_adopts_it(): void
    {
        $room = $this->emptyRoom('BV2', '102', ['Q' => 'EMPTY']);
        $this->publish();

        $this->actingAs($this->admin('Rita Staff'));
        $stay = app(StayService::class)->create($room, ['guest_name' => 'NEW GUEST', 'arrival_date' => '2026-12-14', 'pax' => 2, 'rate' => 70, 'company_id' => null], null);
        $this->push();

        $this->assertSame('New Guest', $this->cell('BV2', '102', 'B'));
        $this->assertEquals(2, $this->cell('BV2', '102', 'D'));
        $this->assertSame('INDIVIDUAL', $this->cell('BV2', '102', 'E'));
        $this->assertEquals($this->serial('2026-12-14'), $this->cell('BV2', '102', 'F'));
        $this->assertSame('=$B$1', $this->cell('BV2', '102', 'G'));
        $this->assertEquals(70, $this->cell('BV2', '102', 'H'));
        $this->assertSame('CHECKIN', $this->cell('BV2', '102', 'Q'), 'arrived today');
        $this->assertEquals(1, $this->cell('BV2', '102', 'I'), 'empty plain cells get the computed days, total, due and status');
        $this->assertEquals(70, $this->cell('BV2', '102', 'O'));
        $this->assertSame('DUE', $this->cell('BV2', '102', 'P'));

        $link = SyncLink::where('stay_id', $stay->id)->first();
        $this->assertSame('s|bv2|102|2026-12-14', $link->key);
        $this->assertSame('New Guest', $link->last_state['guest']);
        $this->assertNull($link->last_state['company']);
        $this->assertSame('Rita Staff', SyncChange::where('direction', 'push')->first()->user_name);
    }

    public function test_a_new_guest_is_not_written_over_someone_else_or_into_a_blocked_row(): void
    {
        $room = $this->emptyRoom('BV2', '102', ['B' => 'LEFT YESTERDAY', 'Q' => 'CHECKOUT']);
        $blocked = $this->emptyRoom('BV2', '103', ['Q' => 'BLOCK', 'R' => 'Repairs']);
        $this->publish();

        app(StayService::class)->create($room, ['guest_name' => 'NEW GUEST', 'arrival_date' => '2026-12-14', 'pax' => 1, 'rate' => 70], null);
        $blocked->update(['status' => 'active']);
        app(StayService::class)->create($blocked, ['guest_name' => 'OTHER GUEST', 'arrival_date' => '2026-12-14', 'pax' => 1, 'rate' => 70], null);
        $run = $this->push();

        $this->assertSame([], $this->api->batches);
        $messages = SyncChange::where('run_id', $run->id)->pluck('message')->implode(' | ');
        $this->assertStringContainsString('already has LEFT YESTERDAY', $messages);
        $this->assertStringContainsString('marked BLOCK', $messages);
        $this->assertSame(0, SyncLink::whereIn('stay_id', Stay::pluck('id'))->count());
    }

    // ---- modes, queue, failures

    public function test_preview_lists_what_would_be_sent_and_writes_nothing(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        Setting::set('sheet_push_mode', 'preview', 'sheet');

        $stay->update(['rate' => 100]);
        $run = $this->push();

        $this->assertSame([], $this->api->batches);
        $this->assertSame(80, (int) $this->cell('BV2', '101', 'H'));
        $c = SyncChange::where('run_id', $run->id)->first();
        $this->assertSame(['push_preview', 'BV2!H3', '80', '100'], [$c->kind, $c->cell, $c->old_value, $c->new_value]);
        $this->assertStringContainsString('Preview', $run->message);
        $this->assertEquals(80, SyncLink::where('stay_id', $stay->id)->first()->last_state['rate'], 'the baseline is not moved');
        $this->assertSame(0, PushItem::pending()->count());
    }

    public function test_nothing_is_queued_while_off_and_a_scheduled_run_with_an_empty_queue_leaves_no_trace(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        Setting::set('sheet_push_mode', 'off', 'sheet');
        $stay->update(['rate' => 100]);
        $this->assertSame(0, PushItem::count());

        Setting::set('sheet_push_mode', 'on', 'sheet');
        $runs = SyncRun::count();
        $this->assertNull($this->push('schedule'));
        $this->assertSame($runs, SyncRun::count());
        $this->assertSame(0, $this->api->reads, 'no call to Google when nothing is waiting');
    }

    public function test_several_edits_become_one_waiting_row_that_keeps_the_first_old_value_and_the_last_user(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();

        $this->actingAs($this->admin('First Person'));
        $stay->update(['rate' => 90]);
        $this->actingAs($this->admin('Second Person'));
        $stay->update(['rate' => 100]);

        $this->assertSame(1, PushItem::pending()->count());
        $i = PushItem::pending()->first();
        $this->assertSame(['80.00', '100.00', 'Second Person'], [$i->old_value, $i->new_value, $i->user_name]);
        $this->push();
        $this->assertSame(['BV2!H3' => 100.0], $this->api->written());
    }

    public function test_changes_the_pull_makes_are_never_queued_to_go_back(): void
    {
        $stay = $this->guestIn('BV2', '101');
        PushQueue::$paused = true;   // what the pull and the Excel loader do
        $stay->update(['rate' => 150]);
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => '2026-12-13']);
        PushQueue::$paused = false;

        $this->assertSame(0, PushItem::count());
    }

    public function test_a_google_failure_keeps_the_changes_waiting_and_a_refusal_waits_a_minute_but_a_timeout_does_not(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $stay->update(['rate' => 100]);

        $this->api->failWrite = new SyncException('Google will not let sync@example.iam.gserviceaccount.com change this sheet. Share it as Editor.');
        $run = $this->push();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('Editor', $run->message);
        $this->assertSame(1, PushItem::pending()->count());
        $this->assertSame(1, PushItem::pending()->first()->attempts);
        $this->assertNotSame('', (string) Setting::get('sheet_push_retry_after'));
        $this->assertNull($this->push('schedule'), 'scheduled runs wait a minute after a refusal');

        $this->api->failWrite = null;
        $run = $this->push();   // Send now is not held back
        $this->assertSame('ok', $run->status);
        $this->assertSame(['BV2!H3' => 100.0], $this->api->written());
        $this->assertSame('', (string) Setting::get('sheet_push_retry_after'));

        $stay->update(['rate' => 110]);
        $this->api->failWrite = SyncException::transient('Google did not answer in time.');
        $this->push();
        $this->assertSame('', (string) Setting::get('sheet_push_retry_after'), 'a timeout is tried again at the next check');
    }

    public function test_the_same_failure_repeated_is_one_history_row_and_changes_are_dropped_after_several_tries(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $stay->update(['rate' => 100]);
        $this->api->failWrite = SyncException::transient('Google did not answer in time.');

        for ($i = 0; $i < 3; $i++) {
            $this->push();
        }
        $this->assertSame(1, SyncRun::where('direction', 'push')->count());
        $this->assertSame(2, SyncRun::where('direction', 'push')->first()->counts['repeats']);

        $this->push();
        $this->push();
        $this->assertSame(0, PushItem::pending()->count(), 'dropped after five tries');
        $this->assertSame(1, SyncChange::where('kind', 'push_failed')->count());
    }

    public function test_a_switched_off_column_is_not_sent_and_says_so(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        Setting::set('sheet_push_columns', json_encode(['name', 'pax']), 'sheet');

        $stay->update(['rate' => 100, 'pax' => 4]);
        $run = $this->push();

        $this->assertSame(['BV2!D3' => 4], $this->api->written());
        $this->assertSame(1, SyncChange::where('run_id', $run->id)->where('kind', 'push_skipped')->where('message', 'like', '%Rent is switched off%')->count());
    }

    public function test_a_change_that_waited_too_long_is_dropped_with_a_note(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $stay->update(['rate' => 100]);
        PushItem::query()->update(['queued_at' => now()->subDays(4)]);

        $run = $this->push();

        $this->assertSame([], $this->api->batches);
        $this->assertStringContainsString('waited more than 3 days', SyncChange::where('run_id', $run->id)->first()->message);
    }

    public function test_a_push_by_the_scheduler_needs_a_chosen_sheet_and_shares_the_lock_with_the_pull(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $stay->update(['rate' => 100]);

        $lock = Cache::lock('sheet-sync', 60);
        $this->assertTrue($lock->get());
        $this->assertNull($this->push('schedule'), 'a pull is running: try again at the next check');
        $this->assertSame(1, PushItem::pending()->count());
        $this->expectException(SyncException::class);
        try {
            $this->push();   // Send now says so
        } finally {
            $lock->release();
        }
    }

    // ---- screens

    public function test_settings_save_the_mode_and_columns_and_switching_off_drops_what_was_waiting(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $admin = $this->admin();

        $this->act($admin)->post(route('admin.sheet-setup.data.push.settings'), ['mode' => 'preview', 'columns' => ['name', 'rate']])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('preview', PushQueue::mode());
        $this->assertSame(['name', 'rate'], SheetPush::enabledColumns());

        $stay->update(['rate' => 100]);
        $this->assertSame(1, PushItem::pending()->count());
        $this->act($admin)->post(route('admin.sheet-setup.data.push.settings'), ['mode' => 'off', 'columns' => ['rate']])->assertSessionHas('success');
        $this->assertSame(0, PushItem::pending()->count());

        $this->act($admin)->post(route('admin.sheet-setup.data.push.settings'), ['mode' => 'on', 'columns' => []])->assertSessionHas('error');
        $this->act($admin)->post(route('admin.sheet-setup.data.push.settings'), ['mode' => 'banana'])->assertSessionHasErrors('mode');
    }

    public function test_the_push_settings_have_their_own_permissions(): void
    {
        $viewer = $this->admin('Viewer', 'staff', ['sheet_data.view']);
        $this->act($viewer)->get(route('admin.sheet-setup.data.index'))->assertOk()->assertSee('Send changes to the Google Sheet')->assertDontSee(route('admin.sheet-setup.data.push.settings'), false);
        $this->act($viewer)->post(route('admin.sheet-setup.data.push.settings'), ['mode' => 'on', 'columns' => ['rate']])->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet-setup.data.push.run'))->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet-setup.data.push.test'))->assertForbidden();

        $sender = $this->admin('Sender', 'staff', ['sheet_data.view', 'sheet_data.sync']);
        $this->act($sender)->post(route('admin.sheet-setup.data.push.run'))->assertRedirect();
        $this->act($sender)->post(route('admin.sheet-setup.data.push.settings'), ['mode' => 'on', 'columns' => ['rate']])->assertForbidden();
    }

    public function test_send_now_and_test_sending_report_what_happened(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->emptyRoom('BV3', '201');
        $this->publish();
        $stay->update(['rate' => 100]);
        $admin = $this->admin();

        $this->act($admin)->post(route('admin.sheet-setup.data.push.run'))->assertSessionHas('success');
        $this->assertSame(['BV2!H3' => 100.0], $this->api->written());
        $this->act($admin)->post(route('admin.sheet-setup.data.push.run'))->assertSessionHas('success', 'Nothing is waiting to be sent. A guest created while sending was off is not queued: use Send on the guest\'s row in the Daily Sheet.');

        $res = $this->act($admin)->post(route('admin.sheet-setup.data.push.test'));
        $test = $res->getSession()->get('sheet_push_test');
        $this->assertTrue($test['ok']);
        $labels = collect($test['steps'])->pluck('label')->implode(' | ');
        $this->assertStringContainsString('Building BV2 → tab “BV2”', $labels);

        $this->api->canEdit = false;
        $test = $this->act($admin)->post(route('admin.sheet-setup.data.push.test'))->getSession()->get('sheet_push_test');
        $this->assertFalse($test['ok']);
        $this->assertStringContainsString('can only view', collect($test['steps'])->pluck('label')->implode(' | '));
    }

    public function test_the_history_shows_both_directions_with_who_and_the_cell_and_can_be_filtered(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $this->actingAs($this->admin('Rita Staff'));
        $stay->update(['rate' => 100]);
        $this->push();
        $pull = SyncRun::create(['trigger' => 'schedule', 'direction' => 'pull', 'status' => 'ok', 'started_at' => now(), 'message' => 'x']);
        SyncChange::create(['run_id' => $pull->id, 'occurred_at' => now(), 'kind' => 'updated', 'direction' => 'pull', 'building' => 'BV2', 'room' => '101', 'guest' => 'ALPHA GUEST', 'field' => 'pax', 'old_value' => '1', 'new_value' => '2', 'editor_name' => 'Mohan Thapa']);
        $admin = $this->admin();

        $page = $this->act($admin)->get(route('admin.sheet-setup.data.sync.index'))->assertOk();
        $page->assertSee('Sent to the sheet')->assertSee('BV2!H3')->assertSee('Rita Staff')->assertSee('in the system')->assertSee('Mohan Thapa')->assertSee('in the Google Sheet');

        $only = $this->act($admin)->get(route('admin.sheet-setup.data.sync.index', ['direction' => 'push']))->assertOk();
        $only->assertSee('Rita Staff')->assertDontSee('Mohan Thapa');
        $this->act($admin)->get(route('admin.sheet-setup.data.sync.index', ['direction' => 'pull']))->assertOk()->assertSee('Mohan Thapa')->assertDontSee('BV2!H3');

        $csv = $this->act($admin)->get(route('admin.sheet-setup.data.sync.csv', ['direction' => 'push']))->streamedContent();
        $this->assertStringContainsString('Sent to the sheet', $csv);
        $this->assertStringContainsString('BV2!H3', $csv);
        $this->assertStringNotContainsString('Mohan Thapa', $csv);

        // the guest panel and the room history show it too
        $this->act($admin)->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertSee('sent to the sheet (BV2!H3), changed by Rita Staff');
    }

    public function test_pushing_does_not_make_the_open_daily_sheet_refresh(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $before = \App\Http\Controllers\Admin\Sheet\SheetController::pulseToken();
        $stay->update(['rate' => 100]);
        $this->push();

        $this->assertSame($before, \App\Http\Controllers\Admin\Sheet\SheetController::pulseToken());
    }

    // ---- Send on one guest's row: the whole row, replacing what the sheet holds for the room

    private function send(Stay $stay, ?User $by = null): SyncRun
    {
        return app(SheetPush::class)->sendStay($stay, $by?->id);
    }

    public function test_send_replaces_the_room_row_a_normal_push_refuses_to_write_into(): void
    {
        // room 102 still shows the guest who left; the new guest made here is refused by the normal push …
        $old = $this->guestIn('BV2', '102', 'LEFT YESTERDAY', ['B' => 'LEFT YESTERDAY', 'D' => 1, 'E' => 'OLD CO', 'F' => $this->serial('2026-12-08'), 'G' => $this->serial('2026-12-13'), 'H' => 50, 'K' => '=10+5', 'L' => 12, 'N' => 40, 'Q' => 'CHECKOUT'],
            ['arrival_date' => '2026-12-08', 'status' => 'checked_out', 'checked_out_on' => '2026-12-13'], ['word' => 'CHECKOUT', 'status' => 'checked_out']);
        SyncLink::where('stay_id', $old->id)->update(['key' => 's|bv2|102|2026-12-08']);
        $this->publish();
        $by = $this->admin('Rita Staff');
        $this->actingAs($by);
        $company = Company::firstOrCreate(['name' => 'ACME LTD'], ['invoice_type' => 'individual', 'is_active' => true]);
        $new = app(StayService::class)->create($old->room, ['guest_name' => 'NEW GUEST', 'arrival_date' => '2026-12-14', 'pax' => 2, 'rate' => 70, 'company_id' => $company->id], null);
        $this->push();
        $this->assertSame('LEFT YESTERDAY', $this->cell('BV2', '102', 'B'), 'the normal push does not write over someone else');
        $this->assertSame(0, PushItem::pending()->count());

        // … Send writes it over the row
        $run = $this->send($new, $by);

        $this->assertSame('ok', $run->status);
        $this->assertStringContainsString('New Guest', $run->message);
        $this->assertSame('New Guest', $this->cell('BV2', '102', 'B'));
        $this->assertEquals(2, $this->cell('BV2', '102', 'D'));
        $this->assertSame('ACME LTD', $this->cell('BV2', '102', 'E'));
        $this->assertEquals($this->serial('2026-12-14'), $this->cell('BV2', '102', 'F'));
        $this->assertSame('=$B$1', $this->cell('BV2', '102', 'G'), 'the previous guest\'s check-out date goes, the sheet\'s own "still here" formula comes back');
        $this->assertEquals(70, $this->cell('BV2', '102', 'H'));
        $this->assertSame('', $this->cell('BV2', '102', 'K'), 'the previous guest\'s typed sum is cleared, not extended');
        $this->assertSame('', $this->cell('BV2', '102', 'L'));
        $this->assertSame('', $this->cell('BV2', '102', 'N'));
        $this->assertSame('CHECKIN', $this->cell('BV2', '102', 'Q'));
        $this->assertSame(['Rita Staff'], SyncChange::where('run_id', $run->id)->pluck('user_name')->unique()->values()->all());

        $this->assertNotNull(SyncLink::where('stay_id', $old->id)->first()->gone_at, 'the replaced guest is marked gone so the next read does not report a vanished row');
        $link = SyncLink::where('stay_id', $new->id)->first();
        $this->assertSame('s|bv2|102|2026-12-14', $link->key);
        $this->assertNull($link->gone_at);
        $this->assertSame('New Guest', $link->last_state['guest']);

        // and what comes after is an ordinary push for a guest who is in the sheet
        $new->update(['rate' => 75]);
        $this->push();
        $this->assertEquals(75, $this->cell('BV2', '102', 'H'));
    }

    public function test_send_overrides_a_cell_changed_in_the_sheet_but_never_the_sheets_formulas(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $this->api->grids['BV2'][2][7] = 90;   // someone typed a different rent in the sheet: the normal push would let the sheet win
        $stay->update(['rate' => 100]);
        $this->push();
        $this->assertEquals(90, $this->cell('BV2', '101', 'H'));
        $this->assertTrue(SyncChange::where('kind', 'push_skipped')->where('message', 'like', '%The sheet wins%')->exists());

        $run = $this->send($stay);

        $this->assertEquals(100, $this->cell('BV2', '101', 'H'));
        $this->assertSame('=H3*I3', $this->cell('BV2', '101', 'J'));
        $this->assertSame('=G3-F3+1', $this->cell('BV2', '101', 'I'));
        $this->assertSame(['BV2!H3' => 100.0], $this->api->written(), 'only the cell that differed is written');
        $this->assertStringContainsString('1 cell(s) updated', $run->message);
    }

    public function test_send_clears_what_was_waiting_for_the_guest_and_says_so_when_the_sheet_already_matches(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $stay->update(['rate' => 100]);
        $this->assertSame(1, PushItem::pending()->count());

        $this->send($stay);
        $this->assertSame(0, PushItem::pending()->count(), 'the whole row covers what was queued');
        $this->assertEquals(100, $this->cell('BV2', '101', 'H'));

        $again = $this->send($stay);
        $this->assertStringContainsString('already had these values', $again->message);
    }

    public function test_send_in_preview_writes_nothing_and_a_blocked_room_is_refused(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $blocked = $this->emptyRoom('BV2', '103', ['Q' => 'BLOCK', 'R' => 'Repairs']);
        $this->publish();
        $stay->update(['rate' => 100]);
        Setting::set('sheet_push_mode', 'preview', 'sheet');

        $run = $this->send($stay);
        $this->assertSame([], $this->api->batches);
        $this->assertStringContainsString('Preview', $run->message);
        $this->assertSame(['push_preview'], SyncChange::where('run_id', $run->id)->pluck('kind')->unique()->values()->all());
        $this->assertEquals(80, $this->cell('BV2', '101', 'H'));

        Setting::set('sheet_push_mode', 'on', 'sheet');
        $b = Stay::create(['room_id' => $blocked->id, 'guest_name' => 'OTHER GUEST', 'pax' => 1, 'arrival_date' => '2026-12-14', 'status' => 'in_house', 'rate' => 60]);
        $run = $this->send($b);
        $this->assertSame([], $this->api->batches);
        $this->assertStringContainsString('marked BLOCK', SyncChange::where('run_id', $run->id)->value('message'));
        $this->assertSame('BLOCK', $this->cell('BV2', '103', 'Q'));
    }

    public function test_send_does_not_start_when_sending_is_off_or_the_stay_is_cancelled_or_a_sync_is_running(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();

        Setting::set('sheet_push_mode', 'off', 'sheet');
        try {
            $this->send($stay);
            $this->fail('off');
        } catch (SyncException $e) {
            $this->assertStringContainsString('switched off', $e->getMessage());
        }
        Setting::set('sheet_push_mode', 'on', 'sheet');

        $cancelled = $this->guestIn('BV2', '102', 'GONE GUEST', [], ['status' => 'cancelled']);
        try {
            $this->send($cancelled);
            $this->fail('cancelled');
        } catch (SyncException $e) {
            $this->assertStringContainsString('cancelled', $e->getMessage());
        }

        $lock = Cache::lock('sheet-sync', 60);
        $this->assertTrue($lock->get());
        try {
            $this->send($stay);
            $this->fail('locked');
        } catch (SyncException $e) {
            $this->assertStringContainsString('Another sync is running', $e->getMessage());
        } finally {
            $lock->release();
        }
    }

    public function test_the_send_button_is_its_own_permission_and_only_shows_while_sending_is_on_or_preview(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $url = route('admin.sheet.stays.send-to-sheet', $stay);
        $plain = $this->admin('Plain Staff', 'staff', ['sheet.view', 'sheet.status']);
        $sender = $this->admin('Sender', 'staff', ['sheet.view', 'sheet.send_row']);

        $this->act($plain)->get(route('admin.sheet.index'))->assertOk()->assertDontSee($url, false);
        $this->act($plain)->post($url)->assertForbidden();
        $this->act($sender)->get(route('admin.sheet.index'))->assertOk()->assertSee($url, false)->assertSee('replaces what the sheet shows for room 101', false);
        $this->act($this->admin())->get(route('admin.sheet.index'))->assertSee($url, false);

        $stay->update(['rate' => 100]);
        $this->act($sender)->post($url)->assertRedirect()->assertSessionHas('success');
        $this->assertEquals(100, $this->cell('BV2', '101', 'H'));

        Setting::set('sheet_push_mode', 'off', 'sheet');
        $this->act($sender)->get(route('admin.sheet.index'))->assertOk()->assertDontSee($url, false);
        $this->act($sender)->post($url)->assertSessionHas('error');
    }

    public function test_the_guest_panel_has_the_send_button_and_says_why_when_it_cannot_be_used(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $url = route('admin.sheet.stays.send-to-sheet', $stay);
        $plain = $this->admin('Plain Staff', 'staff', ['sheet.view', 'sheet.status']);
        $sender = $this->admin('Sender', 'staff', ['sheet.view', 'sheet.send_row']);

        $this->act($this->admin())->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertSee($url, false)->assertSee('Send to Google Sheet')->assertSee('replaces what the sheet shows for room 101', false);
        $this->act($sender)->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertSee($url, false);
        $this->act($plain)->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertDontSee($url, false)->assertDontSee('Send to Google Sheet');

        Setting::set('sheet_push_mode', 'preview', 'sheet');
        $this->act($this->admin())->get(route('admin.sheet.stays.show', $stay))->assertSee('Preview send to Google Sheet')->assertSee($url, false);

        Setting::set('sheet_push_mode', 'off', 'sheet');   // the button stays, disabled, with the reason
        $this->act($this->admin())->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertDontSee($url, false)->assertSee('Send to Google Sheet')->assertSee('switched off. Switch it on to Preview or On', false);
    }

    public function test_send_now_reports_a_refused_guest_as_a_problem_not_a_success(): void
    {
        $room = $this->emptyRoom('BV2', '102', ['B' => 'LEFT YESTERDAY', 'Q' => 'CHECKOUT']);
        $this->publish();
        app(StayService::class)->create($room, ['guest_name' => 'NEW GUEST', 'arrival_date' => '2026-12-14', 'pax' => 1, 'rate' => 70], null);

        $res = $this->act($this->admin())->post(route('admin.sheet-setup.data.push.run'));

        $res->assertSessionHas('error');
        $this->assertStringContainsString('Send on the guest', session('error'));
        $this->assertSame([], $this->api->batches);
    }

    // ---- the two directions agree

    /** What Google would calculate for a cell of the test grid (just the formulas the client's sheet uses). */
    private function evaluated(array $grid, int $rowIdx, int $col): mixed
    {
        $v = $grid[$rowIdx][$col] ?? '';
        if (!is_string($v) || !str_starts_with($v, '=')) {
            return $v;
        }
        $at = fn (string $c) => (float) ($this->evaluated($grid, $rowIdx, ord($c) - 65) ?: 0);
        $shape = preg_replace('/(?<=[A-Z])\d+/', '', $v);
        return match (true) {
            $shape === '=$B$1'                 => $grid[0][1],
            $shape === '=G-F+1'                => $at('G') - $at('F') + 1,
            $shape === '=H*I'                  => $at('H') * $at('I'),
            $shape === '=+J+K+L+M-N'           => $at('J') + $at('K') + $at('L') + $at('M') - $at('N'),
            str_starts_with($shape, '=IF(O<=0') => $at('O') <= 0 ? 'PAID' : 'DUE',
            default                            => SheetTab::numOf($v),
        };
    }

    /** The grid as the .xlsx the pull downloads (calculated values, like Google's export). */
    private function workbook(): string
    {
        $sheets = '';
        $files = [];
        $i = 1;
        foreach ($this->api->grids as $title => $grid) {
            $rows = '';
            foreach ($grid as $r => $cells) {
                $x = '';
                for ($c = 0; $c < 18; $c++) {
                    $v = $this->evaluated($grid, $r, $c);
                    if ($v === '' || $v === null) {
                        continue;
                    }
                    $ref = chr(65 + $c) . ($r + 1);
                    $x .= is_numeric($v) ? "<c r=\"{$ref}\"><v>{$v}</v></c>" : "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>" . htmlspecialchars((string) $v) . '</t></is></c>';
                }
                $rows .= '<row r="' . ($r + 1) . "\">{$x}</row>";
            }
            $files["xl/worksheets/sheet{$i}.xml"] = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $rows . '</sheetData></worksheet>';
            $sheets .= "<sheet name=\"{$title}\" sheetId=\"{$i}\" r:id=\"rId{$i}\"/>";
            $i++;
        }
        $path = tempnam(sys_get_temp_dir(), 'wb') . '.xlsx';
        $z = new \ZipArchive();
        $z->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheets . '</sheets></workbook>');
        foreach ($files as $name => $xml) {
            $z->addFromString($name, $xml);
        }
        $z->close();

        return $path;
    }

    public function test_after_a_push_the_next_pull_finds_nothing_to_change_and_names_the_edit_this_system(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $other = $this->guestIn('BV3', '101', 'BETA GUEST');
        $this->publish();
        $this->actingAs($this->admin('Rita Staff'));

        $stay->update(['rate' => 100, 'pax' => 3]);
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 20, 'charged_on' => '2026-12-13']);
        $pay = Payment::create(['amount' => 50, 'paid_on' => '2026-12-13', 'method' => 'cash']);
        PaymentAllocation::create(['payment_id' => $pay->id, 'stay_id' => $stay->id, 'amount' => 50]);
        app(StayService::class)->checkOut($other, Carbon::parse('2026-12-14'));
        $this->assertSame('ok', $this->push()->status);

        $file = $this->workbook();
        $fetcher = app(GoogleSheetFetcher::class);
        $fetcher::$file = $file;
        $run = app(\App\Services\Sheet\SheetSync::class)->run('manual');
        @unlink($file);

        $this->assertSame('ok', $run->status, (string) $run->message);
        $this->assertSame(0, SyncChange::where('run_id', $run->id)->count(), 'the pull sees exactly what was pushed: no change');
        $this->assertSame('2 added to the guest list', $run->message, 'no stay changed; only the two guests joined the CRM guest list');
        $this->assertSame('This system (push)', $run->editor_name);
        $this->assertSame('This system (push)', Setting::get('sheet_last_editor'));
        $stay->refresh();
        $this->assertEquals([100, 3], [(float) $stay->rate, $stay->pax]);
        $this->assertSame('checked_out', $other->fresh()->status);
        $this->assertSame(0, PushItem::pending()->count(), 'and the pull queued nothing to send back');
    }

    public function test_a_change_the_pull_brings_in_is_not_sent_back_to_the_sheet(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $this->api->grids['BV2'][2][7] = 110;   // staff typed a new rent in the sheet

        $file = $this->workbook();
        app(GoogleSheetFetcher::class)::$file = $file;
        $run = app(\App\Services\Sheet\SheetSync::class)->run('manual');
        @unlink($file);

        $this->assertSame('ok', $run->status, (string) $run->message);
        $this->assertEquals(110, (float) $stay->fresh()->rate);
        $this->assertSame(0, PushItem::count());
        $this->assertNull($this->push());
    }

    // ---- a guest deleted here

    public function test_a_guest_deleted_here_is_cleared_from_their_row_but_the_sheets_formulas_stay(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->guestIn('BV2', '102', 'OTHER GUEST', $this->occupied('OTHER GUEST'));
        $this->publish();
        $this->actingAs($this->admin('Rita Staff'));

        $stay->delete();
        $this->assertSame(1, PushItem::pending()->where('field', 'remove')->count());
        $run = $this->push();

        $this->assertSame('ok', $run->status, (string) $run->message);
        foreach (['B', 'D', 'E', 'F', 'G', 'H'] as $col) {
            $this->assertSame('', $this->cell('BV2', '101', $col), "{$col} is cleared");
        }
        $this->assertSame('EMPTY', $this->cell('BV2', '101', 'Q'));
        $this->assertStringStartsWith('=', $this->cell('BV2', '101', 'I'), 'the days formula is left alone');
        $this->assertStringStartsWith('=', $this->cell('BV2', '101', 'P'), 'the status formula is left alone');
        $this->assertSame('OTHER GUEST', $this->cell('BV2', '102', 'B'), 'the next room is untouched');
        $row = SyncChange::where('run_id', $run->id)->where('field', 'Guest')->first();
        $this->assertSame('pushed', $row->kind);
        $this->assertSame('ALPHA GUEST', $row->old_value);
        $this->assertSame('Rita Staff', $row->user_name);
        $this->assertSame('BV2!B3', $row->cell);
        $this->assertNotNull(SyncLink::where('stay_id', $stay->id)->first()->gone_at);
        $this->assertSame(0, PushItem::pending()->count());

        // the pull then finds an empty room: nothing to flag
        $file = $this->workbook();
        app(GoogleSheetFetcher::class)::$file = $file;
        $pull = app(\App\Services\Sheet\SheetSync::class)->run('manual');
        @unlink($file);
        $this->assertSame('ok', $pull->status, (string) $pull->message);
        $this->assertSame(0, \App\Models\Sheet\SyncWarning::count());
        $this->assertSame(0, Stay::where('guest_name', 'Alpha Guest')->count());
    }

    public function test_the_pull_does_not_bring_back_a_guest_that_is_waiting_to_be_cleared(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $stay->delete();

        $file = $this->workbook();
        app(GoogleSheetFetcher::class)::$file = $file;
        $pull = app(\App\Services\Sheet\SheetSync::class)->run('manual');
        @unlink($file);

        $this->assertSame('ok', $pull->status, (string) $pull->message);
        $this->assertSame(0, Stay::where('guest_name', 'Alpha Guest')->count(), 'not created again from the sheet row');
        $this->assertSame(1, PushItem::pending()->where('field', 'remove')->count(), 'still waiting to be cleared');

        $this->push();
        $this->assertSame('', $this->cell('BV2', '101', 'B'));
    }

    public function test_a_row_that_now_shows_someone_else_is_not_cleared(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $this->api->grids['BV2'][2][1] = 'NEW PERSON';   // the sheet moved on

        $stay->delete();
        $run = $this->push();

        $this->assertSame([], $this->api->batches);
        $note = SyncChange::where('run_id', $run->id)->first();
        $this->assertSame('push_skipped', $note->kind);
        $this->assertStringContainsString('now shows NEW PERSON instead of ALPHA GUEST', $note->message);
    }

    public function test_money_typed_in_the_sheet_since_the_last_read_stops_the_row_from_being_cleared(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        $this->api->grids['BV2'][2][10] = 45;   // resto typed in the sheet; the pull has not seen it

        $stay->delete();
        $run = $this->push();

        $this->assertSame([], $this->api->batches);
        $this->assertStringContainsString('The sheet wins', SyncChange::where('run_id', $run->id)->first()->message);
        $this->assertSame('ALPHA GUEST', $this->cell('BV2', '101', 'B'));
    }

    public function test_an_already_empty_row_is_left_alone_and_preview_only_lists_the_clearing(): void
    {
        $gone = $this->guestIn('BV2', '101');
        $kept = $this->guestIn('BV3', '101', 'BETA GUEST');
        $this->publish();
        $this->api->grids['BV2'][2][1] = '';   // someone already cleared it in the sheet
        $this->api->grids['BV2'][2][5] = '';

        $gone->delete();
        $this->assertSame('ok', $this->push()->status);
        $this->assertSame([], $this->api->batches, 'nothing to clear');

        Setting::set('sheet_push_mode', 'preview', 'sheet');
        $kept->delete();
        $run = $this->push();
        $this->assertSame([], $this->api->batches, 'preview writes nothing');
        $this->assertSame('BETA GUEST', $this->cell('BV3', '101', 'B'));
        $this->assertSame('push_preview', SyncChange::where('run_id', $run->id)->where('field', 'Guest')->first()->kind);
    }

    public function test_nothing_is_queued_for_a_deleted_guest_while_the_push_is_off(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $this->publish();
        Setting::set('sheet_push_mode', 'off', 'sheet');

        $stay->delete();

        $this->assertSame(0, PushItem::count());
    }

    public function test_the_sync_log_keeps_only_the_last_three_months(): void
    {
        $make = function (string $dir, $when) {
            $r = SyncRun::create(['trigger' => 'schedule', 'direction' => $dir, 'status' => 'ok', 'started_at' => $when, 'finished_at' => $when]);
            SyncChange::insert([['run_id' => $r->id, 'occurred_at' => $when, 'kind' => $dir === 'push' ? 'pushed' : 'updated', 'direction' => $dir]]);

            return $r->id;
        };
        $oldPull = $make('pull', now()->subMonths(3)->subDay());
        $oldPush = $make('push', now()->subMonths(5));
        $recentPull = $make('pull', now()->subMonths(3)->addDay());
        $recentPush = $make('push', now()->subDay());
        // a long streak of unchanged checks: started long ago, last check recent -> stays
        $streak = SyncRun::create(['trigger' => 'schedule', 'direction' => 'pull', 'status' => 'unchanged', 'started_at' => now()->subMonths(4), 'finished_at' => now()]);

        $gone = SyncRun::prune(3);

        $this->assertSame(['runs' => 2, 'changes' => 2], $gone);
        $this->assertEqualsCanonicalizing([$recentPull, $recentPush, $streak->id], SyncRun::pluck('id')->all());
        $this->assertSame(2, SyncChange::count());

        $this->assertSame(['runs' => 0, 'changes' => 0], SyncRun::prune(3), 'nothing more to remove');
        $this->artisan('sheet:prune-history')->assertSuccessful();
        $this->artisan('sheet:prune-history', ['--months' => 1])->assertSuccessful();
        $this->assertEqualsCanonicalizing([$recentPush, $streak->id], SyncRun::pluck('id')->all(), 'a shorter window removes more');
    }

    // ---- two people in the name column ("A & B")

    public function test_a_row_that_reads_a_and_b_is_not_cut_down_to_a(): void
    {
        $stay = $this->guestIn('BV2', '101', 'ALPHA GUEST', $this->occupied('ALPHA GUEST & BETA PERSON'), [], ['guest' => 'ALPHA GUEST & BETA PERSON', 'split' => 1]);
        $stay->people()->create(['name' => 'Beta Person']);
        $this->publish();
        $this->actingAs($this->admin('Rita Staff'));

        // a rent change leaves the name cell alone
        $stay->update(['rate' => 100]);
        // the main guest's title typed in: the sheet already holds this guest and the other person, so B is not rewritten
        $stay->update(['guest_initials' => 'Mr']);
        $this->push();

        $this->assertSame(['BV2!H3' => 100.0], $this->api->written());
        $this->assertSame('ALPHA GUEST & BETA PERSON', $this->cell('BV2', '101', 'B'));
        $this->assertSame(0, PushItem::pending()->count());
    }

    public function test_renaming_the_main_guest_keeps_the_other_names_of_the_cell(): void
    {
        // the sheet has two people, this system only knows the first (nobody was added here)
        $stay = $this->guestIn('BV2', '101', 'ALPHA GUEST', $this->occupied('ALPHA GUEST & BETA PERSON'), [], ['guest' => 'ALPHA GUEST & BETA PERSON', 'split' => 1]);
        $this->publish();

        $stay->update(['guest_name' => 'ALPHA GUEST SR']);
        $this->push();

        $this->assertSame('ALPHA GUEST SR & BETA PERSON', $this->cell('BV2', '101', 'B'), 'the second person is still in the cell');
        $link = SyncLink::where('stay_id', $stay->id)->first();
        $this->assertSame('ALPHA GUEST SR & BETA PERSON', $link->last_state['guest']);
        $this->assertSame(1, $link->last_state['split'] ?? null, 'the marker that the row was read as several people survives a push');
    }

    public function test_a_person_added_here_is_added_to_the_cell_when_the_name_is_sent_anyway(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $stay->people()->create(['initials' => 'Mrs', 'name' => 'Beta Person']);
        $this->publish();

        $stay->update(['guest_name' => 'ALPHA GUEST SR']);
        $this->push();

        $this->assertSame('ALPHA GUEST SR & Mrs Beta Person', $this->cell('BV2', '101', 'B'));
    }

    public function test_a_new_guest_with_a_named_person_is_written_as_both_names_and_the_pull_reads_them_back_as_the_same_two(): void
    {
        $room = $this->emptyRoom('BV2', '102', ['Q' => 'EMPTY']);
        $this->publish();
        $this->actingAs($this->admin('Rita Staff'));

        $stay = app(StayService::class)->create($room, ['guest_name' => 'NEW GUEST', 'arrival_date' => '2026-12-14', 'pax' => 1, 'rate' => 70, 'company_id' => null,
            'people' => [['initials' => 'Mrs', 'name' => 'Beta Person']]], null);
        $this->push();

        $this->assertSame('New Guest & Mrs Beta Person', $this->cell('BV2', '102', 'B'));
        $this->assertEquals(2, $this->cell('BV2', '102', 'D'), 'two people in the room');

        $file = $this->workbook();
        app(GoogleSheetFetcher::class)::$file = $file;
        $run = app(\App\Services\Sheet\SheetSync::class)->run('manual');
        @unlink($file);

        $this->assertSame('ok', $run->status, (string) $run->message);
        $this->assertSame(1, Stay::where('room_id', $room->id)->count());
        $this->assertSame(['Beta Person'], $stay->fresh()->people()->pluck('name')->all(), 'not added a second time');
        $this->assertSame('New Guest', $stay->fresh()->guest_name);
        $this->assertSame(0, PushItem::pending()->count());
    }

    public function test_send_writes_both_names_and_leaves_a_cell_that_already_has_them(): void
    {
        $room = $this->emptyRoom('BV2', '102', ['B' => 'LEFT YESTERDAY', 'Q' => 'CHECKOUT']);
        $this->publish();
        $by = $this->admin('Rita Staff');
        $this->actingAs($by);
        $stay = app(StayService::class)->create($room, ['guest_name' => 'NEW GUEST', 'arrival_date' => '2026-12-14', 'pax' => 2, 'rate' => 70, 'people' => [['name' => 'Beta Person']]], null);

        $this->send($stay, $by);
        $this->assertSame('New Guest & Beta Person', $this->cell('BV2', '102', 'B'));

        $before = count($this->api->batches);
        $this->send($stay->fresh(), $by);   // pressed again: the cell already has the same two people
        $this->assertSame($before, count($this->api->batches), 'nothing to write');

        // the sheet spells the second person differently: still the same two people, not rewritten
        $this->api->grids['BV2'][$this->staysByRoom['BV2']['102']][1] = 'new guest and BETA PERSON';
        $this->send($stay->fresh(), $by);
        $this->assertSame('new guest and BETA PERSON', $this->cell('BV2', '102', 'B'));
    }

    public function test_a_guest_deleted_here_is_cleared_even_when_the_row_reads_a_and_b(): void
    {
        $stay = $this->guestIn('BV2', '101', 'ALPHA GUEST', $this->occupied('ALPHA GUEST & BETA PERSON'), [], ['guest' => 'ALPHA GUEST & BETA PERSON', 'split' => 1]);
        $stay->people()->create(['name' => 'Beta Person']);
        $this->publish();
        $this->actingAs($this->admin('Rita Staff'));

        $stay->delete();
        $run = $this->push();

        $this->assertSame('ok', $run->status, (string) $run->message);
        $this->assertSame('', $this->cell('BV2', '101', 'B'), 'the row was recognised as the guest who was deleted');
        $this->assertSame('EMPTY', $this->cell('BV2', '101', 'Q'));
    }

    public function test_a_row_that_now_shows_a_different_first_person_is_still_not_touched(): void
    {
        $stay = $this->guestIn('BV2', '101', 'ALPHA GUEST', $this->occupied('SOMEONE ELSE & BETA PERSON'));
        $this->publish();

        $stay->update(['rate' => 100]);
        $this->push();

        $this->assertSame([], $this->api->written());
        $this->assertSame('SOMEONE ELSE & BETA PERSON', $this->cell('BV2', '101', 'B'));
    }

    // ---- a move or a merge is never written back to the sheet

    private function moveStay(Stay $stay, Room $to)
    {
        $u = $this->admin();

        return $this->act($u)->post(route('admin.sheet.stays.move', $stay), ['to_room_id' => $to->id, 'moved_on' => '2026-12-14', 'reason' => 'Moved in the Google Sheet']);
    }

    public function test_merging_a_guest_into_the_room_the_sheet_already_shows_them_in_writes_nothing_back_to_the_sheet(): void
    {
        $old = $this->guestIn('BV2', '101');
        $new = $this->guestIn('BV2', '102');
        $this->rows['BV2']['101'] = ['Q' => 'EMPTY'];   // in the sheet they were moved: 101 cleared, the guest typed into 102
        $this->publish();
        $before = $this->api->grids;

        $this->moveStay($old, $new->room)->assertSessionHas('success')->assertSessionMissing('error');

        $this->assertNull(Stay::find($old->id), 'the record that moved ends');
        $this->assertSame(0, PushItem::count(), 'nothing is waiting for the sheet: not for the ending record, not for the one that stays');
        $this->push();
        $this->assertSame([], $this->api->batches, 'the push writes nothing');
        $this->assertSame($before, $this->api->grids, 'the sheet is exactly as it was');
        $this->assertFalse(PushQueue::$paused);
    }

    public function test_a_merge_does_not_clear_the_old_rooms_row_even_when_the_sheet_still_shows_the_guest_there(): void
    {
        $old = $this->guestIn('BV2', '101');
        $new = $this->guestIn('BV2', '102');
        $this->publish();   // both rows still hold the guest

        $this->moveStay($old, $new->room)->assertSessionHas('success');

        $this->assertSame(0, PushItem::count(), 'no "clear this row" is queued for the deleted record');
        $this->push();
        $this->assertSame([], $this->api->batches);
        $this->assertSame('ALPHA GUEST', $this->cell('BV2', '101', 'B'));
        $this->assertSame('ALPHA GUEST', $this->cell('BV2', '102', 'B'));
    }

    public function test_a_plain_move_to_a_free_room_writes_nothing_to_the_sheet_either(): void
    {
        $stay = $this->guestIn('BV2', '101');
        $free = $this->emptyRoom('BV2', '103');
        $this->publish();
        $before = $this->api->grids;

        $this->moveStay($stay, $free)->assertSessionHas('success');

        $this->assertSame($free->id, $stay->fresh()->room_id);
        $this->assertSame(0, PushItem::count());
        $this->push();
        $this->assertSame([], $this->api->batches);
        $this->assertSame($before, $this->api->grids);
    }

    public function test_after_a_merge_the_surviving_record_is_still_pushed_normally(): void
    {
        $old = $this->guestIn('BV2', '101');
        $new = $this->guestIn('BV2', '102');
        $this->rows['BV2']['101'] = ['Q' => 'EMPTY'];
        $this->publish();

        $this->moveStay($old, $new->room)->assertSessionHas('success');
        $this->actingAs($this->admin('Rita Staff'));
        $new->refresh()->update(['rate' => 95]);

        $this->push();
        $this->assertSame(['BV2!H4' => 95.0], $this->api->written(), 'only the real edit is written, to the surviving record\'s own row');
    }

    public function test_force_keeping_the_moving_record_writes_nothing_and_a_later_edit_goes_to_the_target_rooms_row(): void
    {
        $mover = $this->guestIn('BV2', '101');   // arrived 10/12, rent 80
        $target = $this->guestIn('BV2', '102', cells: $this->occupied('ALPHA GUEST', ['F' => $this->serial('2026-12-11'), 'H' => 60]), stay: ['arrival_date' => '2026-12-11', 'rate' => 60], state: ['rate' => 60.0]);
        SyncLink::where('stay_id', $target->id)->update(['key' => 's|bv2|102|2026-12-11']);
        $this->rows['BV2']['101'] = ['Q' => 'EMPTY'];   // the sheet moved the guest: 101 cleared, typed into 102 with another date and rent
        $this->publish();
        $before = $this->api->grids;

        $this->act($this->admin())->post(route('admin.sheet.stays.move', $mover), ['to_room_id' => $target->room_id, 'moved_on' => '2026-12-14', 'reason' => 'Moved in the sheet', 'force' => '1', 'keep' => 'mover'])->assertSessionHas('success');

        $this->assertNull(Stay::find($target->id));
        $this->assertSame($target->room_id, $mover->fresh()->room_id);
        $this->assertSame(0, PushItem::count());
        $this->push();
        $this->assertSame([], $this->api->batches, 'the push writes nothing: the survivor\'s rent (80) and date (10/12) are not put into the row (60, 11/12)');
        $this->assertSame($before, $this->api->grids);

        $this->actingAs($this->admin('Rita Staff'));
        $mover->refresh()->update(['rate' => 95]);
        $this->assertSame(1, PushItem::pending()->count());
        $this->push();
        $this->assertSame(['BV2!H4' => 95.0], $this->api->written(), 'a real edit goes to the row of the room the record is in now (102), not the one it left (101)');
        $this->assertSame('ALPHA GUEST', $this->cell('BV2', '102', 'B'));
        $this->assertSame('', (string) $this->cell('BV2', '101', 'B'));
    }
}
