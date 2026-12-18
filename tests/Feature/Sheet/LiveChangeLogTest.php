<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Sheet\Building;
use App\Models\Sheet\Change;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Facture;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Room;
use App\Models\Sheet\Status;
use App\Models\Sheet\Stay;
use App\Models\Setting;
use App\Models\Sheet\StayPerson;
use App\Models\Sheet\SyncWarning;
use App\Models\User;
use App\Services\Sheet\ChangeFeed;
use App\Services\Sheet\SheetMoves;
use App\Services\Sheet\StayMerge;
use App\Services\Sheet\StayService;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Daily Sheet live updates: every write on the sheet leaves one line in the change log (cs_changes), once, after it is saved.
 * The page polls that log (see LiveUpdatesPollTest) to know when to refresh itself and the open guest panel.
 */
class LiveChangeLogTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        ChangeFeed::reset();
        Change::query()->delete();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        ChangeFeed::reset();
        parent::tearDown();
    }

    private function admin(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'Rita ' . uniqid(), 'email' => uniqid('lv') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(string $number = '101'): Room
    {
        $b = Building::create(['name' => 'LV' . uniqid()]);
        $f = $b->floors()->create(['number' => 1]);
        $room = $f->rooms()->create(['building_id' => $b->id, 'number' => $number]);
        ChangeFeed::flush();
        Change::query()->delete();   // setting the rooms up is not what the tests are about

        return $room;
    }

    private function stay(Room $room, array $a = []): Stay
    {
        return Stay::create($a + ['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => now()->subDays(3)->toDateString(), 'rate' => 95, 'status' => 'in_house']);
    }

    /** A stay that already exists with nothing pending in the log: what the tests then change. */
    private function settled(array $a = [], string $number = '101'): Stay
    {
        $s = $this->stay($this->room($number), $a);
        ChangeFeed::flush();
        Change::query()->delete();

        return $s;
    }

    private function rows(): \Illuminate\Support\Collection
    {
        ChangeFeed::flush();

        return Change::orderBy('id')->get();
    }

    // ---- the stay itself

    public function test_a_new_check_in_writes_check_in(): void
    {
        $room = $this->room('212');
        $stay = app(StayService::class)->create($room, ['guest_name' => 'Amani Bora', 'arrival_date' => now()->toDateString(), 'rate' => 80], null);

        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('check_in', $rows[0]->kind);
        $this->assertSame($stay->id, (int) $rows[0]->stay_id);
        $this->assertSame($room->id, (int) $rows[0]->room_id);
        $this->assertStringContainsString('checked in', $rows[0]->text);
    }

    public function test_a_reservation_that_has_not_arrived_is_added_not_checked_in(): void
    {
        $this->stay($this->room(), ['status' => 'reserved']);

        $row = $this->rows()->sole();
        $this->assertSame('check_in', $row->kind);
        $this->assertStringContainsString('reservation', $row->text);
    }

    public function test_check_out_over_http_writes_check_out_with_who_and_which_tab(): void
    {
        $stay = $this->settled();
        $user = $this->admin();

        $this->act($user)->withHeader('X-Live-Client', 'tab-abcdef')->post(route('admin.sheet.stays.check-out', $stay), ['date' => now()->toDateString()])->assertSessionHas('success');

        $row = Change::orderBy('id')->get()->sole();   // the middleware flushed it before the response left
        $this->assertSame('check_out', $row->kind);
        $this->assertSame($stay->id, (int) $row->stay_id);
        $this->assertSame($user->id, (int) $row->user_id);
        $this->assertSame($user->name, $row->user_name);
        $this->assertSame('tab-abcdef', $row->client);
        $this->assertStringContainsString('checked out', $row->text);
    }

    public function test_a_client_id_that_is_not_a_plain_token_is_not_stored(): void
    {
        $stay = $this->settled();

        $this->act($this->admin())->withHeader('X-Live-Client', '<script>alert(1)</script>')->post(route('admin.sheet.stays.check-out', $stay), ['date' => now()->toDateString()]);

        $this->assertNull(Change::orderBy('id')->get()->sole()->client);
    }

    public function test_undoing_a_check_out_writes_reopen(): void
    {
        $stay = $this->settled();
        app(StayService::class)->checkOut($stay, now());
        ChangeFeed::flush();
        Change::query()->delete();

        app(StayService::class)->reopen($stay->fresh());

        $row = $this->rows()->sole();
        $this->assertSame('reopen', $row->kind);
        $this->assertStringContainsString('check-out', $row->text);
    }

    public function test_a_status_label_over_http_writes_status(): void
    {
        $stay = $this->settled();
        $vip = Status::create(['kind' => 'room', 'name' => 'VIP', 'color' => '#7C3AED', 'sort_order' => 20]);
        ChangeFeed::flush();
        Change::query()->delete();

        $this->act($this->admin())->post(route('admin.sheet.stays.status', $stay), ['status_id' => $vip->id])->assertSessionHasNoErrors();

        $row = Change::orderBy('id')->get()->sole();
        $this->assertSame('status', $row->kind);
        $this->assertSame($stay->id, (int) $row->stay_id);
    }

    public function test_a_move_writes_one_move_naming_both_rooms(): void
    {
        $from = $this->room('101');
        $to = $from->floor->rooms()->create(['building_id' => $from->building_id, 'number' => '102']);
        $stay = $this->stay($from);
        ChangeFeed::flush();
        Change::query()->delete();

        app(StayService::class)->move($stay, $to, now(), 'Air conditioning broke', null);

        $row = $this->rows()->sole();   // the stay's room change and the move record are one change
        $this->assertSame('move', $row->kind);
        $this->assertSame($to->id, (int) $row->room_id);
        $this->assertSame($from->id, (int) $row->prev_room_id);
        $this->assertStringContainsString('101', $row->text);
        $this->assertStringContainsString('102', $row->text);
        $this->assertStringNotContainsString('Air conditioning', $row->text);   // reasons stay private
    }

    public function test_editing_the_stay_details_writes_edit(): void
    {
        $stay = $this->settled();

        $stay->update(['rate' => 120, 'notes' => 'Late arrival']);

        $this->assertSame('edit', $this->rows()->sole()->kind);
    }

    public function test_a_save_that_changes_nothing_writes_nothing(): void
    {
        $stay = $this->settled();

        $stay->update(['rate' => $stay->rate]);
        $stay->touch();

        $this->assertCount(0, $this->rows());
    }

    public function test_removing_a_stay_writes_removed(): void
    {
        $stay = $this->settled();

        $stay->delete();

        $row = $this->rows()->sole();
        $this->assertSame('removed', $row->kind);
        $this->assertSame($stay->id, (int) $row->stay_id);
    }

    // ---- what hangs off a stay

    public function test_a_charge_added_and_removed_writes_charge_for_that_stay(): void
    {
        $stay = $this->settled();

        $charge = Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 37, 'charged_on' => now()->toDateString()]);
        $this->assertSame(['charge'], $this->rows()->pluck('kind')->all());
        $this->assertSame($stay->id, (int) $this->rows()->first()->stay_id);

        Change::query()->delete();
        $charge->delete();
        $this->assertSame(['charge'], $this->rows()->pluck('kind')->all());
    }

    public function test_a_payment_with_its_allocation_writes_one_payment_for_the_stay(): void
    {
        $stay = $this->settled();

        $payment = Payment::create(['amount' => 50, 'paid_on' => now()->toDateString(), 'method' => 'cash']);
        PaymentAllocation::create(['payment_id' => $payment->id, 'stay_id' => $stay->id, 'amount' => 50]);

        $row = $this->rows()->sole();
        $this->assertSame('payment', $row->kind);
        $this->assertSame($stay->id, (int) $row->stay_id);
    }

    public function test_a_payment_shared_between_rooms_names_every_room(): void
    {
        $a = $this->settled([], '101');
        $b = $this->settled([], '102');

        $payment = Payment::create(['amount' => 100, 'paid_on' => now()->toDateString(), 'method' => 'cash']);
        PaymentAllocation::create(['payment_id' => $payment->id, 'stay_id' => $a->id, 'amount' => 60]);
        PaymentAllocation::create(['payment_id' => $payment->id, 'stay_id' => $b->id, 'amount' => 40]);

        $this->assertEqualsCanonicalizing([$a->id, $b->id], $this->rows()->pluck('stay_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_deleting_a_payment_writes_payment_for_the_rooms_it_was_on(): void
    {
        $stay = $this->settled();
        $payment = Payment::create(['amount' => 50, 'paid_on' => now()->toDateString(), 'method' => 'cash']);
        PaymentAllocation::create(['payment_id' => $payment->id, 'stay_id' => $stay->id, 'amount' => 50]);
        ChangeFeed::flush();
        Change::query()->delete();

        $payment->delete();   // its allocations go with it (the database removes them), as LedgerController::destroyPayment does

        $row = $this->rows()->first();
        $this->assertSame('payment', $row->kind);
        $this->assertSame($stay->id, (int) $row->stay_id);
    }

    public function test_a_refund_writes_refund(): void
    {
        $stay = $this->settled();

        $paid = Payment::create(['amount' => -20, 'paid_on' => now()->toDateString(), 'method' => 'cash']);
        ChangeFeed::flush();
        Change::query()->delete();

        \App\Models\Sheet\Refund::create(['stay_id' => $stay->id, 'payment_id' => $paid->id, 'amount' => 20, 'refunded_on' => now()->toDateString(), 'reason' => 'Overcharged']);

        $row = $this->rows()->sole();
        $this->assertSame('refund', $row->kind);
        $this->assertStringNotContainsString('Overcharged', $row->text);
    }

    public function test_a_facture_number_writes_facture(): void
    {
        $stay = $this->settled();

        Facture::create(['stay_id' => $stay->id, 'number' => '8458', 'issued_on' => now()->toDateString()]);

        $this->assertSame('facture', $this->rows()->sole()->kind);
    }

    public function test_adding_and_removing_a_companion_writes_people(): void
    {
        $stay = $this->settled();

        $p = StayPerson::create(['stay_id' => $stay->id, 'name' => 'Ana']);
        $this->assertSame(['people'], $this->rows()->pluck('kind')->all());

        Change::query()->delete();
        $p->delete();
        $this->assertSame(['people'], $this->rows()->pluck('kind')->all());
    }

    public function test_an_invoice_attached_to_a_stay_writes_invoice_for_that_stay(): void
    {
        $stay = $this->settled();
        $invoice = Invoice::create(['number' => 'INV-LV-' . uniqid(), 'type' => 'stay', 'issue_date' => now()->toDateString(), 'status' => 'draft', 'subtotal' => 10, 'tax' => 0, 'total' => 10, 'items' => []]);
        $invoice->stays()->attach($stay->id, ['amount' => 10]);

        $rows = $this->rows();
        $this->assertContains('invoice', $rows->pluck('kind')->all());
        $this->assertSame($stay->id, (int) $rows->firstWhere('kind', 'invoice')->stay_id);
        $this->assertCount(0, $rows->where('kind', 'other'));   // the attach is covered by the invoice's own entry
    }

    public function test_blocking_a_room_writes_room(): void
    {
        $room = $this->room('301');
        ChangeFeed::flush();
        Change::query()->delete();

        $room->update(['status' => 'blocked', 'block_reason' => 'Plumbing']);

        $row = $this->rows()->sole();
        $this->assertSame('room', $row->kind);
        $this->assertSame($room->id, (int) $row->room_id);
        $this->assertNull($row->stay_id);
    }

    public function test_renaming_a_label_writes_other(): void
    {
        $st = Status::create(['kind' => 'room', 'name' => 'VIP', 'color' => '#7C3AED', 'sort_order' => 20]);
        ChangeFeed::flush();
        Change::query()->delete();

        $st->update(['name' => 'VIP GUEST']);

        $this->assertSame(['other'], $this->rows()->pluck('kind')->all());
    }

    // ---- when the entry is written

    public function test_a_save_that_rolls_back_writes_nothing(): void
    {
        $stay = $this->settled();
        $before = ChangeFeed::version();

        try {
            DB::transaction(function () use ($stay) {
                Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => now()->toDateString()]);
                throw new \RuntimeException('refused');
            });
        } catch (\RuntimeException) {
        }

        $this->assertCount(0, $this->rows());
        $this->assertSame($before, ChangeFeed::version());
    }

    public function test_a_committed_transaction_writes_once_after_it_ends(): void
    {
        $stay = $this->settled();

        DB::transaction(function () use ($stay) {
            Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => now()->toDateString()]);
            $this->assertSame(0, Change::count(), 'nothing is visible to other tabs before the save is complete');
        });

        $this->assertSame(['charge'], Change::orderBy('id')->pluck('kind')->all());
    }

    public function test_a_rolled_back_savepoint_does_not_take_the_outer_save_with_it_or_leak(): void
    {
        $stay = $this->settled();

        DB::transaction(function () use ($stay) {
            Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => now()->toDateString()]);
            try {
                DB::transaction(function () use ($stay) {
                    Facture::create(['stay_id' => $stay->id, 'number' => 'X1', 'issued_on' => now()->toDateString()]);
                    throw new \RuntimeException('inner refused');
                });
            } catch (\RuntimeException) {
            }
        });

        $this->assertSame(['charge'], $this->rows()->pluck('kind')->all());
    }

    public function test_a_write_without_model_events_still_writes_other(): void
    {
        $stay = $this->settled();
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => now()->toDateString()]);
        ChangeFeed::flush();
        Change::query()->delete();

        DB::table('cs_charges')->where('stay_id', $stay->id)->update(['amount' => 9]);   // a bulk update raises no model event

        $row = $this->rows()->sole();
        $this->assertSame('other', $row->kind);
    }

    public function test_a_pivot_write_without_model_events_still_writes_other(): void
    {
        $room = $this->room('401');
        $tag = \App\Models\Sheet\Tag::create(['name' => 'Sea view', 'color' => '#0E7490']);
        ChangeFeed::flush();
        Change::query()->delete();

        $room->tags()->attach($tag->id);

        $this->assertSame(['other'], $this->rows()->pluck('kind')->all());
    }

    public function test_many_writes_in_one_go_make_one_entry_per_room_and_kind(): void
    {
        $stay = $this->settled();

        foreach ([5, 6, 7] as $n) {
            Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => $n, 'charged_on' => now()->toDateString()]);
        }

        $this->assertSame(['charge'], $this->rows()->pluck('kind')->all());
    }

    public function test_the_change_log_does_not_log_itself_in_the_history(): void
    {
        $stay = $this->settled();
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => now()->toDateString()]);
        ChangeFeed::flush();

        $this->assertNotNull(Change::first());
        $this->assertContains(Change::class, (new \ReflectionClassConstant(\App\Services\HistoryRecorder::class, 'IGNORED_MODELS'))->getValue());
    }

    public function test_the_kill_switch_records_nothing(): void
    {
        config(['sheet.live.enabled' => false]);
        $stay = $this->settled();

        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => now()->toDateString()]);
        DB::table('cs_charges')->where('stay_id', $stay->id)->update(['amount' => 9]);

        $this->assertFalse(ChangeFeed::enabled());
        $this->assertCount(0, $this->rows());
    }

    // ---- who and what

    public function test_the_actor_is_the_signed_in_user_otherwise_system(): void
    {
        $user = $this->admin();
        $this->actingAs($user);
        $stay = $this->settled();
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => now()->toDateString()]);
        $this->assertSame($user->name, $this->rows()->sole()->user_name);

        Change::query()->delete();
        auth()->logout();
        Charge::create(['stay_id' => $stay->id, 'kind' => 'laundry', 'amount' => 5, 'charged_on' => now()->toDateString()]);
        $this->assertSame('System', $this->rows()->sole()->user_name);
    }

    public function test_texts_never_carry_amounts_methods_or_reasons(): void
    {
        $stay = $this->settled();
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 123.45, 'charged_on' => now()->toDateString(), 'description' => 'secret dinner']);
        $payment = Payment::create(['amount' => 678.90, 'paid_on' => now()->toDateString(), 'method' => 'bank_transfer', 'notes' => 'secret note']);
        PaymentAllocation::create(['payment_id' => $payment->id, 'stay_id' => $stay->id, 'amount' => 678.90]);
        \App\Models\Sheet\Refund::create(['stay_id' => $stay->id, 'payment_id' => $payment->id, 'amount' => 11.22, 'refunded_on' => now()->toDateString(), 'reason' => 'secret reason']);

        foreach ($this->rows() as $row) {
            $this->assertDoesNotMatchRegularExpression('/\d+[.,]\d{2}/', $row->text);
            $this->assertStringNotContainsStringIgnoringCase('secret', $row->text);
            $this->assertStringNotContainsStringIgnoringCase('transfer', $row->text);
        }
    }

    public function test_housekeeping_removes_entries_older_than_two_days(): void
    {
        $stay = $this->settled();
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => now()->toDateString()]);
        ChangeFeed::flush();
        $old = Change::create(['kind' => 'other', 'text' => 'old', 'user_name' => 'x']);
        Change::whereKey($old->id)->update(['created_at' => now()->subDays(3)]);

        ChangeFeed::prune();

        $this->assertFalse(Change::whereKey($old->id)->exists());
        $this->assertSame(1, Change::count());
    }

    // ---- a merge ends a record, but the guest is still in the house: "merged into room N", not "removed"

    public function test_a_merge_writes_merge_with_the_surviving_stay(): void
    {
        Setting::set('sheet_inclusive_days', '1');
        $keep = $this->settled(['guest_name' => 'Armand Adon', 'arrival_date' => '2026-12-13', 'rate' => 82], '216');
        $ending = $this->settled(['guest_name' => 'Armand Adon', 'arrival_date' => '2026-12-13', 'rate' => 82], '222');

        app(StayMerge::class)->merge($ending, $keep, Carbon::parse('2026-12-14'), 'Moved in the Google Sheet', null, false, null);

        $rows = $this->rows();
        $mine = $rows->where('stay_id', $ending->id);
        $this->assertSame(['merge'], $mine->pluck('kind')->all(), 'one line for the record that ended, and it is not "removed"');
        $line = $mine->sole();
        $this->assertSame($keep->id, (int) $line->into_stay_id);
        $this->assertStringContainsString('216', $line->text, 'it says which room the guest is in now');
        $this->assertContains('edit', $rows->where('stay_id', $keep->id)->pluck('kind')->all(), 'the record that stays is told it changed, so an open panel on it refreshes');
        $this->assertSame(0, $rows->where('kind', 'removed')->count());
    }

    public function test_the_sheet_moves_join_writes_merge(): void
    {
        $stay = $this->settled(['guest_name' => 'Alpha Guest', 'arrival_date' => '2026-12-10'], '101');
        $second = $this->settled(['guest_name' => 'Alpha Guest', 'arrival_date' => '2026-12-10'], '102');
        $warning = SyncWarning::create(['stay_id' => $stay->id, 'kind' => 'removed_without_checkout', 'message' => 'Row of 101 removed', 'raised_at' => now()]);
        ChangeFeed::flush();
        Change::query()->delete();

        app(SheetMoves::class)->move($warning, $second->room, Carbon::parse('2026-12-14'), null, null, null);

        $rows = $this->rows();
        $line = $rows->where('stay_id', $second->id)->where('kind', 'merge')->sole();
        $this->assertSame($stay->id, (int) $line->into_stay_id);
        $this->assertStringContainsString('102', $line->text, 'the guest is in room 102 now: the room the record they were moved into was in');
        $this->assertNull(Stay::find($second->id));
        $this->assertCount(0, $rows->where('kind', 'removed'));
    }

    public function test_a_stay_that_is_simply_deleted_is_still_removed(): void
    {
        $stay = $this->settled();

        $stay->delete();

        $this->assertSame(['removed'], $this->rows()->pluck('kind')->all());
    }

    public function test_version_is_the_newest_id_or_zero(): void
    {
        $this->assertSame(0, ChangeFeed::version());

        $stay = $this->settled();
        Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => now()->toDateString()]);
        ChangeFeed::flush();

        $this->assertSame((int) Change::max('id'), ChangeFeed::version());
        $this->assertGreaterThan(0, ChangeFeed::version());
    }
}
