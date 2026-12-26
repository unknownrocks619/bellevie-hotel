<?php

namespace Tests\Feature\Sheet;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\PushItem;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\StayMove;
use App\Models\Sheet\SyncLink;
use App\Models\Sheet\SyncWarning;
use App\Models\User;
use App\Support\Permissions;
use App\Services\Sheet\PushQueue;
use App\Services\Sheet\StayMerge;
use App\Services\Sheet\StayService;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Moving a guest onto a room that already holds the SAME guest (the sheet typed them into the new room while the old record stayed) is a
 * merge; somebody else's room is refused unless the person has permission sheet.move_keep (a super admin always) and ticks Force, and then
 * chooses which record survives; and the super admin's "Duplicate guests" list merges by clicking the final room. See App\Services\Sheet\StayMerge.
 */
class StayMergeTest extends TestCase
{
    use DatabaseTransactions;

    private Room $r216;
    private Room $r222;
    private Company $unfpa;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-14 10:00:00');
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $f = $b->floors()->create(['number' => 2]);
        $this->r216 = $f->rooms()->create(['building_id' => $b->id, 'number' => '216']);
        $this->r222 = $f->rooms()->create(['building_id' => $b->id, 'number' => '222']);
        $this->unfpa = Company::create(['name' => 'UNFPA', 'invoice_type' => 'individual', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        PushQueue::$paused = false;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('sm') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function staff(): User
    {
        return $this->admin('staff', ['sheet.view', 'sheet.move']);
    }

    /** Staff who may move AND have the opt-in extra that allows Force and the choice of record. */
    private function keeper(): User
    {
        return $this->admin('staff', ['sheet.view', 'sheet.move', 'sheet.move_keep']);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    /** Mr Armand Adon of UNFPA, 13/12 to 16/12, $82 a night. */
    private function armand(Room $room, array $more = []): Stay
    {
        return Stay::create($more + ['room_id' => $room->id, 'company_id' => $this->unfpa->id, 'guest_name' => 'Armand Adon', 'pax' => 1, 'arrival_date' => '2026-12-13',
            'planned_departure' => '2026-12-16', 'rate' => 82, 'status' => 'in_house']);
    }

    private function move(Stay $from, Room $to, array $more = [], ?User $by = null)
    {
        return $this->act($by ?? $this->admin())->from(route('admin.sheet.index'))->post(route('admin.sheet.stays.move', $from), $more + ['to_room_id' => $to->id, 'moved_on' => '2026-12-14', 'reason' => 'Moved in the Google Sheet']);
    }

    private function open(Room $room): int
    {
        return Stay::where('room_id', $room->id)->whereIn('status', ['reserved', 'in_house'])->count();
    }

    private function sheetCharge(Stay $s, string $kind, float $amount): Charge
    {
        return Charge::create(['stay_id' => $s->id, 'kind' => $kind, 'amount' => $amount, 'charged_on' => '2026-12-13', 'from_sheet' => true]);
    }

    private function sheetPaid(Stay $s, float $amount): Payment
    {
        $p = Payment::create(['amount' => $amount, 'paid_on' => '2026-12-13', 'method' => 'cash', 'from_sheet' => true, 'reference' => 'Google Sheet']);
        $p->allocations()->create(['stay_id' => $s->id, 'amount' => $amount]);

        return $p;
    }

    private function sum(Stay $s, string $kind): float
    {
        return (float) Charge::where('stay_id', $s->id)->where('kind', $kind)->sum('amount');
    }

    private function paid(Stay $s): float
    {
        return (float) PaymentAllocation::where('stay_id', $s->id)->sum('amount');
    }

    // ---- the reported case

    public function test_armand_in_216_and_222_moving_222_to_216_leaves_one_record_and_222_empty(): void
    {
        $in216 = $this->armand($this->r216);
        $in222 = $this->armand($this->r222, ['guest_initials' => 'Mr']);

        $this->move($in222, $this->r216)->assertRedirect(route('admin.sheet.index', ['open' => $in216->id]))->assertSessionHas('success')->assertSessionMissing('error');

        $this->assertNull(Stay::find($in222->id), 'the record that moved is the one that ends');
        $this->assertSame([$in216->id], Stay::where('company_id', $this->unfpa->id)->pluck('id')->all(), 'one record of the guest remains: the one in 216');
        $this->assertSame(0, $this->open($this->r222), '222 is empty');
        $this->assertTrue(app(StayService::class)->conflicts($this->r222, today(), null)->isEmpty(), '222 can be given to somebody else');
        $this->assertSame(1, $this->open($this->r216));
        $this->assertSame('in_house', $in216->fresh()->status);
        $this->assertEquals('2026-12-13', $in216->fresh()->arrival_date->toDateString(), 'the nights are counted once, from the one arrival');

        $m = StayMove::where('stay_id', $in216->id)->firstOrFail();
        $this->assertStringContainsString('Room 222', $m->from_label);
        $this->assertStringContainsString('Room 216', $m->to_label);
        $this->assertSame('Moved in the Google Sheet', $m->reason);
    }

    public function test_the_same_guest_in_the_room_is_a_merge_even_when_that_record_leaves_on_the_move_day(): void
    {
        $in216 = $this->armand($this->r216, ['planned_departure' => '2026-12-14']);   // leaves today: the room would count as free for somebody else
        $in222 = $this->armand($this->r222);

        $this->move($in222, $this->r216)->assertSessionHas('success');

        $this->assertNull(Stay::find($in222->id));
        $this->assertSame([$in216->id], Stay::where('room_id', $this->r216->id)->pluck('id')->all(), 'one record in 216, not two');
        $this->assertSame(0, $this->open($this->r222));
    }

    public function test_staff_with_the_move_permission_can_merge_the_same_guest(): void
    {
        $in216 = $this->armand($this->r216);
        $in222 = $this->armand($this->r222);

        $this->move($in222, $this->r216, [], $this->staff())->assertSessionHas('success');

        $this->assertNull(Stay::find($in222->id));
        $this->assertNotNull(Stay::find($in216->id));
    }

    public function test_a_free_room_is_still_a_plain_move_and_a_blocked_one_is_still_refused(): void
    {
        $in222 = $this->armand($this->r222);
        $b = $this->r222->building;
        $free = $b->floors()->first()->rooms()->create(['building_id' => $b->id, 'number' => '230']);

        $this->move($in222, $free)->assertSessionHas('success');
        $this->assertSame($free->id, $in222->fresh()->room_id, 'the same record, in the new room');
        $this->assertSame(1, Stay::where('company_id', $this->unfpa->id)->count());

        $this->r216->update(['status' => 'blocked']);
        $this->move($in222->fresh(), $this->r216)->assertSessionHas('error');
        $this->assertSame($free->id, $in222->fresh()->room_id);
    }

    // ---- not the same guest

    public function test_somebody_else_in_the_room_is_refused_for_staff_and_for_a_super_admin_who_does_not_force(): void
    {
        $other = $this->armand($this->r216, ['guest_name' => 'Chantal Dubois']);
        $mine = $this->armand($this->r222);

        $this->move($mine, $this->r216, [], $this->staff())->assertSessionHas('error');
        $this->move($mine, $this->r216)->assertSessionHas('error');
        $this->move($mine, $this->r216, ['force' => '0'])->assertSessionHas('error');

        $this->assertNotNull(Stay::find($mine->id));
        $this->assertNotNull(Stay::find($other->id));
        $this->assertSame($this->r222->id, $mine->fresh()->room_id);
    }

    public function test_the_name_alone_is_not_enough_the_company_and_the_arrival_date_must_match_too(): void
    {
        $in216 = $this->armand($this->r216, ['arrival_date' => '2026-12-12']);
        $mine = $this->armand($this->r222);
        $this->move($mine, $this->r216)->assertSessionHas('error');

        $in216->update(['arrival_date' => '2026-12-13', 'company_id' => null]);
        $this->move($mine, $this->r216)->assertSessionHas('error');
        $this->assertNotNull(Stay::find($mine->id));
    }

    public function test_staff_cannot_force_even_by_posting_the_flag_but_a_super_admin_can_and_the_moving_record_is_deleted(): void
    {
        $other = $this->armand($this->r216, ['guest_name' => 'Chantal Dubois']);
        $mine = $this->armand($this->r222);
        Charge::create(['stay_id' => $mine->id, 'kind' => 'laundry', 'amount' => 20, 'charged_on' => '2026-12-13']);

        $this->move($mine, $this->r216, ['force' => '1'], $this->staff())->assertSessionHas('error');
        $this->assertNotNull(Stay::find($mine->id));

        $this->move($mine, $this->r216, ['force' => '1'])->assertRedirect(route('admin.sheet.index', ['open' => $other->id]))->assertSessionHas('success');

        $this->assertNull(Stay::find($mine->id), 'X is deleted');
        $this->assertNotNull(Stay::find($other->id), 'whoever was in 216 remains');
        $this->assertSame(0, $this->open($this->r222), '222 is empty');
        $this->assertSame('Chantal Dubois', $other->fresh()->guest_name, 'the survivor is not renamed');
        $this->assertSame(20.0, $this->sum($other, 'laundry'), 'the deleted record\'s money is carried over, not lost');
    }

    public function test_a_record_on_an_invoice_cannot_be_merged_away(): void
    {
        $in216 = $this->armand($this->r216);
        $in222 = $this->armand($this->r222);
        $i = Invoice::create(['type' => 'stay', 'issue_date' => '2026-12-12', 'items' => [], 'subtotal' => 320, 'total' => 320, 'discount' => 0, 'service_charge' => 0, 'service_charge_rate' => 0, 'tax' => 0, 'tax_rate' => 0]);
        $i->stays()->attach($in222->id, ['amount' => 320, 'days' => 3, 'room_amount' => 300, 'charges' => json_encode(['resto' => 20])]);

        $this->move($in222, $this->r216)->assertSessionHas('error');
        $this->assertNotNull(Stay::find($in222->id));
        $this->assertNotNull(Stay::find($in216->id));
    }

    // ---- nothing lost, nothing counted twice

    public function test_a_merge_carries_charges_payments_factures_people_and_notes_and_counts_nothing_twice(): void
    {
        $in216 = $this->armand($this->r216, ['notes' => 'Likes a quiet room', 'status' => 'reserved']);
        $in222 = $this->armand($this->r222, ['notes' => 'Late arrival', 'pax' => 2, 'guest_email' => 'armand@example.test', 'special_requests' => 'Extra pillow']);
        Charge::create(['stay_id' => $in216->id, 'kind' => 'resto', 'amount' => 5, 'charged_on' => '2026-12-13', 'description' => 'Dinner']);
        Charge::create(['stay_id' => $in222->id, 'kind' => 'laundry', 'amount' => 20, 'charged_on' => '2026-12-13']);
        $pay = Payment::create(['amount' => 100, 'paid_on' => '2026-12-13', 'method' => 'cash']);
        $pay->allocations()->create(['stay_id' => $in222->id, 'amount' => 60]);
        $pay->allocations()->create(['stay_id' => $in216->id, 'amount' => 40]);
        $in222->factures()->create(['number' => '77']);
        $in222->factures()->create(['number' => '88']);
        $in216->factures()->create(['number' => '88']);
        $in222->people()->create(['name' => 'Beta Person', 'initials' => 'Mrs']);
        $in222->people()->create(['name' => 'Armand Adon']);   // the guest again: not a second person
        $in216->people()->create(['name' => 'Gamma Person']);

        $this->move($in222, $this->r216)->assertSessionHas('success');
        $s = $in216->fresh();

        $this->assertSame(5.0, $this->sum($s, 'resto'));
        $this->assertSame(20.0, $this->sum($s, 'laundry'));
        $this->assertSame(0, Charge::where('stay_id', $in222->id)->count());
        $this->assertSame(100.0, $this->paid($s), 'the shared payment is one amount: 60 + 40, not 100 twice');
        $this->assertSame(1, PaymentAllocation::where('stay_id', $s->id)->where('payment_id', $pay->id)->count());
        $this->assertSame(['77', '88'], $s->factures()->orderBy('number')->pluck('number')->all(), 'facture 88 was on both: kept once');
        $this->assertEqualsCanonicalizing(['Beta Person', 'Gamma Person'], $s->people()->pluck('name')->all());
        $this->assertSame(3, $s->pax, 'the guest and two other people: pax is never below the people on the stay');
        $this->assertStringContainsString('Likes a quiet room', $s->notes);
        $this->assertStringContainsString('From room 222: Late arrival', $s->notes);
        $this->assertSame('armand@example.test', $s->guest_email, 'contact details the surviving record lacked');
        $this->assertSame('Extra pillow', $s->special_requests);
        $this->assertSame('in_house', $s->status, 'the guest had arrived in the old room');
    }

    public function test_the_same_sheet_money_on_both_records_is_counted_once(): void
    {
        $in216 = $this->armand($this->r216);
        $in222 = $this->armand($this->r222);
        foreach ([$in216, $in222] as $s) {
            $this->sheetCharge($s, 'resto', 40);
            $this->sheetCharge($s, 'other', 10);
            $this->sheetPaid($s, 100);
        }

        $this->move($in222, $this->r216)->assertSessionHas('success')->assertSessionMissing('error');
        $s = $in216->fresh();

        $this->assertSame(40.0, $this->sum($s, 'resto'));
        $this->assertSame(10.0, $this->sum($s, 'other'));
        $this->assertSame(100.0, $this->paid($s), 'the sheet moved the same money with the guest');
        $this->assertSame(1, Payment::where('from_sheet', true)->count(), 'the second copy of the payment is gone');
        $this->assertTrue(Charge::where('stay_id', $s->id)->where('from_sheet', true)->exists(), 'still the sheet\'s line, so the next sync keeps it');
    }

    public function test_different_sheet_amounts_ask_whether_it_is_the_same_money(): void
    {
        $in216 = $this->armand($this->r216);
        $in222 = $this->armand($this->r222);
        $this->sheetCharge($in216, 'resto', 40);
        $this->sheetCharge($in222, 'resto', 30);

        $this->move($in222, $this->r216)->assertSessionHas('error');
        $this->assertNotNull(Stay::find($in222->id), 'nothing happened');
        $this->assertSame(40.0, $this->sum($in216, 'resto'));

        $this->move($in222, $this->r216, ['amounts' => 'bogus'])->assertSessionHasErrors('amounts');

        $this->move($in222, $this->r216, ['amounts' => 'carried'])->assertSessionHas('success');
        $this->assertSame(40.0, $this->sum($in216, 'resto'), 'carried over: the new room\'s amount is the money');
    }

    public function test_extra_sheet_amounts_are_added_and_no_longer_owned_by_the_sheet(): void
    {
        $in216 = $this->armand($this->r216);
        $in222 = $this->armand($this->r222);
        $this->sheetCharge($in216, 'resto', 40);
        $this->sheetCharge($in222, 'resto', 30);
        $this->sheetPaid($in216, 100);
        $this->sheetPaid($in222, 50);

        $this->move($in222, $this->r216, ['amounts' => 'added'])->assertSessionHas('success');
        $s = $in216->fresh();

        $this->assertSame(70.0, $this->sum($s, 'resto'));
        $this->assertSame(150.0, $this->paid($s));
        $this->assertSame(1, Charge::where('stay_id', $s->id)->where('from_sheet', true)->count(), 'only the row\'s own line is the sheet\'s');
        $this->assertSame(1, Payment::where('from_sheet', true)->count(), 'the old room\'s payment is now an ordinary one: the next sync must not remove it');
    }

    public function test_sheet_money_is_kept_when_the_surviving_row_shows_none(): void
    {
        $in216 = $this->armand($this->r216);
        $in222 = $this->armand($this->r222);
        $this->sheetCharge($in222, 'resto', 30);
        $this->sheetPaid($in222, 50);

        $this->move($in222, $this->r216)->assertSessionHas('success');
        $s = $in216->fresh();

        $this->assertSame(30.0, $this->sum($s, 'resto'));
        $this->assertSame(50.0, $this->paid($s));
        $this->assertSame(0, Charge::where('stay_id', $s->id)->where('from_sheet', true)->count());
        $this->assertSame(0, Payment::where('from_sheet', true)->count());
    }

    // ---- sync links, warnings and the push

    public function test_the_ending_record_leaves_no_sync_link_no_warning_and_nothing_waiting_for_the_sheet(): void
    {
        $in216 = $this->armand($this->r216);
        $in222 = $this->armand($this->r222);
        Setting::set('sheet_push_mode', 'on', 'sheet');   // the push is on: a deleted guest would normally queue "clear the sheet's row"
        $link216 = SyncLink::create(['kind' => 'stay', 'key' => 's|bv|216|2026-12-13', 'stay_id' => $in216->id, 'room_id' => $this->r216->id, 'last_seen_at' => now(), 'last_state' => ['guest' => 'Armand Adon']]);
        SyncLink::create(['kind' => 'stay', 'key' => 's|bv|222|2026-12-13', 'stay_id' => $in222->id, 'room_id' => $this->r222->id, 'last_seen_at' => now(), 'gone_at' => now(), 'last_state' => ['guest' => 'Armand Adon']]);
        SyncWarning::create(['stay_id' => $in222->id, 'kind' => 'removed_without_checkout', 'message' => 'Row removed', 'raised_at' => now()]);
        PushItem::create(['stay_id' => $in222->id, 'field' => 'rate', 'new_value' => '90', 'queued_at' => now()]);

        $this->move($in222, $this->r216)->assertSessionHas('success');

        $this->assertSame(0, SyncLink::where('stay_id', $in222->id)->count());
        $this->assertSame(0, SyncWarning::where('stay_id', $in222->id)->count(), 'no stray warning');
        $this->assertSame(0, PushItem::where('stay_id', $in222->id)->count());
        $this->assertSame(0, PushItem::pending()->where('field', 'remove')->count(), 'deleting the record does not ask the sheet to clear its row');
        $this->assertSame(0, PushItem::count(), 'nothing at all is waiting to be written to the sheet');
        $this->assertNotNull($link216->fresh(), 'the record that stays keeps feeding from its own row');
        $this->assertFalse(PushQueue::$paused, 'the push is only paused for the merge itself');
    }

    // ---- History

    public function test_the_history_says_what_was_merged(): void
    {
        $in216 = $this->armand($this->r216);
        $in222 = $this->armand($this->r222);

        $this->move($in222, $this->r216)->assertSessionHas('success');

        $log = ActivityLog::where('route', 'admin.sheet.stays.move')->latest('id')->firstOrFail();
        $this->assertStringContainsString('Merged the record of Armand Adon in room 222 into the one in room 216', $log->description);
        $this->assertStringContainsString('Room 222 is free', $log->description);
    }

    public function test_a_forced_move_is_recorded_as_forced(): void
    {
        $this->armand($this->r216, ['guest_name' => 'Chantal Dubois']);
        $mine = $this->armand($this->r222);

        $this->move($mine, $this->r216, ['force' => '1'])->assertSessionHas('success');

        $log = ActivityLog::where('route', 'admin.sheet.stays.move')->latest('id')->firstOrFail();
        $this->assertStringContainsString('Forced a move', $log->description);
        $this->assertStringContainsString('Armand Adon', $log->description);
        $this->assertStringContainsString('Chantal Dubois', $log->description);
    }

    // ---- the move form

    public function test_the_panel_offers_force_to_a_super_admin_only(): void
    {
        $this->armand($this->r216, ['guest_name' => 'Chantal Dubois']);
        $this->armand($this->r216->building->floors()->first()->rooms()->create(['building_id' => $this->r216->building_id, 'number' => '218']));
        $mine = $this->armand($this->r222);
        $tree = fn (User $u) => $this->act($u)->get(route('admin.sheet.stays.show', $mine))->assertOk();

        $staff = $tree($this->staff());
        $staff->assertSee('Chantal Dubois')->assertSee('same guest, will be merged')->assertDontSee('&quot;kind&quot;:&quot;force&quot;', false)->assertSee('&quot;kind&quot;:&quot;same&quot;', false);

        $admin = $tree($this->admin());
        $admin->assertSee('&quot;kind&quot;:&quot;force&quot;', false)->assertSee('&quot;kind&quot;:&quot;same&quot;', false);
    }

    // ---- the super admin's list of duplicate guests

    public function test_the_duplicate_guest_list_is_for_the_super_admin_and_names_the_rooms(): void
    {
        $this->armand($this->r216);
        $this->armand($this->r222);
        $this->armand($this->r216->building->floors()->first()->rooms()->create(['building_id' => $this->r216->building_id, 'number' => '230']), ['guest_name' => 'Chantal Dubois']);
        $url = route('admin.sheet.index', ['building' => 'all']);

        $this->act($this->admin())->get($url)->assertOk()->assertSee('1 guest is in more than one room')->assertSee('Armand Adon')->assertSee('· 216')->assertSee('· 222');
        $this->act($this->staff())->get($url)->assertOk()->assertDontSee('in more than one room');
    }

    public function test_each_room_button_says_what_that_record_has_paid_and_still_owes(): void
    {
        $a = $this->armand($this->r216);
        $this->armand($this->r222);
        $this->sheetPaid($a, 250);   // a payment and no extras must not read as a bare "$0.00"

        $html = $this->act($this->admin())->get(route('admin.sheet.index', ['building' => 'all']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/· 216\s*<span class="cs-muted">· paid \S*250\.00 · due \S*\d[\d,]*\.\d\d<\/span>/', $html);
        $this->assertMatchesRegularExpression('/· 222\s*<span class="cs-muted">· paid \S*0\.00 · due \S*\d[\d,]*\.\d\d<\/span>/', $html);
    }

    public function test_clicking_a_room_makes_it_final_and_empties_the_others(): void
    {
        $a = $this->armand($this->r216);
        $b = $this->armand($this->r222);
        $c = $this->armand($this->r216->building->floors()->first()->rooms()->create(['building_id' => $this->r216->building_id, 'number' => '230']));
        Charge::create(['stay_id' => $b->id, 'kind' => 'laundry', 'amount' => 15, 'charged_on' => '2026-12-13']);
        Charge::create(['stay_id' => $c->id, 'kind' => 'other', 'amount' => 7, 'charged_on' => '2026-12-13']);

        $this->act($this->admin())->from(route('admin.sheet.index'))->post(route('admin.sheet.duplicates.merge'), ['keep' => $b->id])->assertRedirect()->assertSessionHas('success');

        $this->assertNull(Stay::find($a->id));
        $this->assertNull(Stay::find($c->id));
        $this->assertNotNull(Stay::find($b->id), 'the clicked room is the final one');
        $this->assertSame(0, $this->open($this->r216));
        $this->assertSame(15.0, $this->sum($b, 'laundry'));
        $this->assertSame(7.0, $this->sum($b, 'other'), 'the money of both emptied rooms is carried over');
        $this->assertSame(2, StayMove::where('stay_id', $b->id)->count(), 'one move per emptied room');
        $log = ActivityLog::where('route', 'admin.sheet.duplicates.merge')->latest('id')->firstOrFail();
        $this->assertStringContainsString('Kept room 222 as the final record of Armand Adon', $log->description);
    }

    public function test_the_duplicate_merge_is_super_admin_only_and_never_touches_a_different_guest(): void
    {
        $a = $this->armand($this->r216);
        $b = $this->armand($this->r222);
        $other = $this->armand($this->r216->building->floors()->first()->rooms()->create(['building_id' => $this->r216->building_id, 'number' => '230']), ['guest_name' => 'Chantal Dubois']);

        $this->act($this->staff())->post(route('admin.sheet.duplicates.merge'), ['keep' => $a->id])->assertForbidden();
        $this->assertNotNull(Stay::find($b->id));

        $this->act($this->admin())->post(route('admin.sheet.duplicates.merge'), ['keep' => $other->id])->assertSessionHas('error');
        $this->assertNotNull(Stay::find($a->id));
        $this->assertNotNull(Stay::find($b->id));
        $this->assertNotNull(Stay::find($other->id));
    }

    public function test_the_duplicate_merge_asks_when_the_rooms_show_different_amounts_and_is_all_or_nothing(): void
    {
        $a = $this->armand($this->r216);
        $b = $this->armand($this->r222);
        $this->sheetCharge($a, 'resto', 40);
        $this->sheetCharge($b, 'resto', 30);
        $url = route('admin.sheet.index', ['building' => 'all']);

        $this->act($this->admin())->get($url)->assertSee('Amounts differ');
        $this->act($this->admin())->post(route('admin.sheet.duplicates.merge'), ['keep' => $a->id])->assertSessionHas('error');
        $this->assertNotNull(Stay::find($b->id));
        $this->assertSame(30.0, $this->sum($b, 'resto'));

        $this->act($this->admin())->post(route('admin.sheet.duplicates.merge'), ['keep' => $a->id, 'amounts' => 'carried'])->assertSessionHas('success');
        $this->assertNull(Stay::find($b->id));
        $this->assertSame(40.0, $this->sum($a, 'resto'));
    }

    // ---- a super admin's Force: which record's details survive

    /** The reported case: the same name and company in two rooms, but the arrival dates differ, so it is not "the same guest". */
    private function twoDates(): array
    {
        $mover = $this->armand($this->r222, ['arrival_date' => '2026-12-13', 'rate' => 120]);
        $target = $this->armand($this->r216, ['arrival_date' => '2026-12-14', 'rate' => 82]);

        return [$mover, $target];
    }

    public function test_the_refusal_says_what_was_compared_and_what_differed(): void
    {
        [$mover, $target] = $this->twoDates();

        $this->move($mover, $this->r216, [], $this->staff());
        $msg = session('error');
        $this->assertStringContainsString('same name and company, but the arrival dates differ (13/12 vs 14/12)', $msg);
        $this->assertStringContainsString('A merge needs the name, company and arrival date to match', $msg);
        $this->assertStringNotContainsString('Force', $msg, 'staff are not told about a super admin\'s option');

        $this->move($mover, $this->r216);
        $this->assertStringContainsString('Tick Force and choose which of the two records to keep', session('error'));

        $target->update(['arrival_date' => '2026-12-13', 'company_id' => Company::create(['name' => 'OTHER CO', 'invoice_type' => 'individual', 'is_active' => true])->id]);
        $this->move($mover, $this->r216, [], $this->staff());
        $this->assertStringContainsString('same name and arrival date, but the companies differ (UNFPA vs OTHER CO)', session('error'));
    }

    public function test_force_can_keep_the_moving_record_which_takes_the_room_while_the_one_there_ends(): void
    {
        [$mover, $target] = $this->twoDates();

        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'mover'])->assertRedirect(route('admin.sheet.index', ['open' => $mover->id]))->assertSessionHas('success')->assertSessionMissing('error');

        $this->assertNull(Stay::find($target->id), 'the record that was in 216 is the one that ends');
        $kept = $mover->fresh();
        $this->assertSame($this->r216->id, $kept->room_id, 'the kept record is now in 216');
        $this->assertEquals('2026-12-13', $kept->arrival_date->toDateString(), 'with its own arrival date');
        $this->assertSame(120.0, (float) $kept->rate, 'and its own rate');
        $this->assertSame(0, $this->open($this->r222), '222 is free');
        $this->assertSame(1, $this->open($this->r216));
        $m = StayMove::where('stay_id', $kept->id)->firstOrFail();
        $this->assertStringContainsString('Room 222', $m->from_label);
        $this->assertStringContainsString('Room 216', $m->to_label);

        $log = ActivityLog::where('route', 'admin.sheet.stays.move')->latest('id')->firstOrFail();
        $this->assertStringContainsString('Forced a move: kept the record of Armand Adon (arrived 13/12, 120.00 a night) and put it in room 216', $log->description);
        $this->assertStringContainsString('deleting the one there (arrived 14/12, 82.00 a night). Room 222 is free.', $log->description);
        $this->assertStringContainsString('Not the same guest: the arrival dates differ.', $log->description);
        $this->assertLessThanOrEqual(250, mb_strlen($log->description), 'History keeps 250 characters');
    }

    public function test_force_keeping_the_rooms_record_is_unchanged_and_is_the_default(): void
    {
        [$mover, $target] = $this->twoDates();
        $this->move($mover, $this->r216, ['force' => '1'])->assertSessionHas('success');
        $this->assertNull(Stay::find($mover->id));
        $this->assertSame([$target->id], Stay::where('company_id', $this->unfpa->id)->pluck('id')->all());
        $this->assertEquals('2026-12-14', $target->fresh()->arrival_date->toDateString());
        $this->assertSame(82.0, (float) $target->fresh()->rate);
        $this->assertSame(0, $this->open($this->r222));
    }

    public function test_force_keeping_the_rooms_record_said_out_loud_is_the_same(): void
    {
        [$mover, $target] = $this->twoDates();
        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'target'])->assertSessionHas('success');
        $this->assertNull(Stay::find($mover->id));
        $this->assertNotNull(Stay::find($target->id));
        $this->assertSame($this->r216->id, $target->fresh()->room_id);
    }

    public function test_the_choice_belongs_to_a_super_admin_staff_cannot_force_or_pick_and_a_same_guest_merge_ignores_it(): void
    {
        [$mover, $target] = $this->twoDates();
        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'mover'], $this->staff())->assertSessionHas('error');
        $this->assertNotNull(Stay::find($mover->id));
        $this->assertNotNull(Stay::find($target->id));
        $this->assertSame($this->r222->id, $mover->fresh()->room_id);

        $this->move($mover, $this->r216, ['keep' => 'sideways'])->assertSessionHasErrors('keep');

        // the same guest (name, company and arrival date): the record in the room stays, whoever asks and whatever they post
        $target->update(['arrival_date' => '2026-12-13']);
        $this->move($mover, $this->r216, ['keep' => 'mover'], $this->staff())->assertSessionHas('success');
        $this->assertNull(Stay::find($mover->id), 'staff: the room\'s record survives');
        $this->assertNotNull(Stay::find($target->id));

        $mover2 = $this->armand($this->r222);
        $this->move($mover2, $this->r216, ['force' => '1', 'keep' => 'mover'])->assertSessionHas('success');
        $this->assertNull(Stay::find($mover2->id), 'even a super admin: a same-guest merge has no choice');
        $this->assertSame($this->r216->id, Stay::find($target->id)->room_id);
    }

    public function test_money_is_carried_both_ways_and_the_target_rooms_sheet_row_is_the_sheets_money(): void
    {
        [$mover, $target] = $this->twoDates();
        Charge::create(['stay_id' => $mover->id, 'kind' => 'laundry', 'amount' => 20, 'charged_on' => '2026-12-13']);
        Charge::create(['stay_id' => $target->id, 'kind' => 'other', 'amount' => 6, 'charged_on' => '2026-12-14']);
        $p = Payment::create(['amount' => 100, 'paid_on' => '2026-12-13', 'method' => 'cash']);
        $p->allocations()->create(['stay_id' => $mover->id, 'amount' => 100]);
        $target->factures()->create(['number' => '66', 'from_sheet' => true]);
        $mover->factures()->create(['number' => '55', 'from_sheet' => true]);
        $mover->factures()->create(['number' => '66', 'from_sheet' => true]);
        $mover->update(['notes' => 'Mover note', 'pax' => 2]);
        $target->update(['notes' => 'Room note']);
        $target->people()->create(['name' => 'Beta Person']);
        $mLine = $this->sheetCharge($mover, 'resto', 40);
        $tLine = $this->sheetCharge($target, 'resto', 40);
        $mPay = $this->sheetPaid($mover, 50);
        $tPay = $this->sheetPaid($target, 50);

        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'mover'])->assertSessionHas('success');
        $s = $mover->fresh();

        $this->assertSame(20.0, $this->sum($s, 'laundry'));
        $this->assertSame(6.0, $this->sum($s, 'other'));
        $this->assertSame(40.0, $this->sum($s, 'resto'), 'the same sheet money counted once');
        $this->assertNull(Charge::find($mLine->id), 'the leaving row\'s copy is dropped');
        $this->assertSame($s->id, Charge::find($tLine->id)->stay_id, 'the target row\'s line (the row that goes on) is the one kept');
        $this->assertTrue((bool) Charge::find($tLine->id)->from_sheet);
        $this->assertSame(150.0, $this->paid($s), '100 + 50 once');
        $this->assertSame(1, Payment::where('from_sheet', true)->count());
        $this->assertNull(PaymentAllocation::find($mPay->allocations()->first()?->id), 'the leaving row\'s payment copy is gone');
        $this->assertSame(['55', '66'], $s->factures()->pluck('number')->sort()->values()->all(), '66 was on both: one');
        $this->assertTrue((bool) $s->factures()->where('number', '66')->first()->from_sheet, 'the continuing row\'s facture stays the sheet\'s');
        $this->assertFalse((bool) $s->factures()->where('number', '55')->first()->from_sheet, 'the leaving row\'s other facture is kept, no longer the sheet\'s');
        $this->assertSame(['Beta Person'], $s->people()->pluck('name')->all());
        $this->assertStringContainsString('Mover note', $s->notes);
        $this->assertStringContainsString('From room 216: Room note', $s->notes);
        $this->assertSame(2, $s->pax, 'one guest and one other person');
    }

    public function test_the_other_way_round_the_dropped_rows_facture_is_disowned_too(): void
    {
        [$mover, $target] = $this->twoDates();
        $target->factures()->create(['number' => '66', 'from_sheet' => true]);
        $mover->factures()->create(['number' => '55', 'from_sheet' => true]);

        $this->move($mover, $this->r216, ['force' => '1'])->assertSessionHas('success');

        $this->assertTrue((bool) $target->factures()->where('number', '66')->first()->from_sheet);
        $this->assertFalse((bool) $target->factures()->where('number', '55')->first()->from_sheet, 'carried over, but the next sheet change must not remove it');
    }

    public function test_sheet_money_of_the_leaving_row_is_kept_when_the_target_row_shows_none_and_different_amounts_need_the_choice(): void
    {
        [$mover, $target] = $this->twoDates();
        $line = $this->sheetCharge($mover, 'resto', 30);
        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'mover'])->assertSessionHas('success');
        $this->assertSame(30.0, $this->sum($mover, 'resto'));
        $this->assertFalse((bool) $line->fresh()->from_sheet, 'the row that goes on shows no resto: this one is no longer the sheet\'s');

        // different amounts on both rows: the same choice as for a same-guest merge, and it is the target room's amount that is the money
        $mover2 = $this->armand($this->r222, ['arrival_date' => '2026-12-13']);
        $target2 = $this->armand($this->r216->building->floors()->first()->rooms()->create(['building_id' => $this->r216->building_id, 'number' => '240']), ['arrival_date' => '2026-12-14']);
        $this->sheetCharge($mover2, 'resto', 30);
        $this->sheetCharge($target2, 'resto', 40);
        $room240 = $target2->room;
        $this->move($mover2, $room240, ['force' => '1', 'keep' => 'mover'])->assertSessionHas('error');
        $this->assertNotNull(Stay::find($target2->id), 'nothing happened');
        $this->move($mover2, $room240, ['force' => '1', 'keep' => 'mover', 'amounts' => 'carried'])->assertSessionHas('success');
        $this->assertSame(40.0, $this->sum($mover2, 'resto'));
    }

    public function test_keeping_the_moving_record_takes_over_the_target_rooms_sheet_link_warning_and_leaves_nothing_queued(): void
    {
        [$mover, $target] = $this->twoDates();
        Setting::set('sheet_push_mode', 'on', 'sheet');
        $baseline = ['guest' => 'Armand Adon', 'company' => 'UNFPA', 'pax' => 1, 'rate' => 82.0, 'status' => 'in_house', 'resto' => 0.0, 'laundry' => 0.0, 'other' => 0.0, 'paid' => 0.0, 'factures' => [], 'word' => 'CONTINUE'];
        SyncLink::create(['kind' => 'stay', 'key' => 's|bv|222|2026-12-13', 'stay_id' => $mover->id, 'room_id' => $this->r222->id, 'last_seen_at' => now(), 'gone_at' => now(), 'row_hash' => 'h222', 'last_state' => ['rate' => 120.0]]);
        SyncLink::create(['kind' => 'stay', 'key' => 's|bv|216|2026-12-14', 'stay_id' => $target->id, 'room_id' => $this->r216->id, 'last_seen_at' => now(), 'row_hash' => 'h216', 'last_state' => $baseline]);
        SyncWarning::create(['stay_id' => $mover->id, 'kind' => 'removed_without_checkout', 'message' => 'Row of 222 removed', 'raised_at' => now()]);
        SyncWarning::create(['stay_id' => $target->id, 'kind' => 'removed_without_checkout', 'message' => 'Row of 216 removed', 'raised_at' => now()]);
        PushItem::create(['stay_id' => $mover->id, 'field' => 'rate', 'new_value' => '120', 'queued_at' => now()]);
        PushItem::create(['stay_id' => $target->id, 'field' => 'rate', 'new_value' => '90', 'queued_at' => now()]);

        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'mover'])->assertSessionHas('success');

        $links = SyncLink::where('kind', 'stay')->get();
        $this->assertCount(1, $links, 'the row of the room it left is no longer anybody\'s');
        $link = $links->first();
        $this->assertSame($mover->id, $link->stay_id, 'the survivor feeds from the target room\'s row now');
        $this->assertSame('s|bv|216|2026-12-14', $link->key, 'same key...');
        $this->assertSame('h216', $link->row_hash, '...same hash, so the next pull skips an unchanged row...');
        $this->assertEquals($baseline, $link->last_state, '...and the baseline is what that row showed: the survivor\'s own dates and rate are not "changes"');
        $this->assertSame($this->r216->id, $link->room_id);
        $this->assertSame([$mover->id], SyncWarning::pluck('stay_id')->all(), 'one warning: the target row\'s, now on the survivor');
        $this->assertSame('Row of 216 removed', SyncWarning::first()->message);
        $this->assertSame(0, PushItem::count(), 'neither record\'s waiting edits are sent to the other room\'s row');
        $this->assertFalse(PushQueue::$paused);
    }

    public function test_a_record_on_an_invoice_cannot_be_the_one_that_ends_whichever_is_chosen(): void
    {
        [$mover, $target] = $this->twoDates();
        $i = Invoice::create(['type' => 'stay', 'issue_date' => '2026-12-12', 'items' => [], 'subtotal' => 320, 'total' => 320, 'discount' => 0, 'service_charge' => 0, 'service_charge_rate' => 0, 'tax' => 0, 'tax_rate' => 0]);
        $i->stays()->attach($mover->id, ['amount' => 320, 'days' => 3, 'room_amount' => 300, 'charges' => json_encode(['resto' => 20])]);

        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'target'])->assertSessionHas('error');
        $this->assertNotNull(Stay::find($mover->id));
        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'mover'])->assertSessionHas('success');
        $this->assertNull(Stay::find($target->id));
        $this->assertSame($this->r216->id, $mover->fresh()->room_id, 'the invoiced record may be the one that stays');

        [$mover2, $target2] = [$this->armand($this->r222, ['arrival_date' => '2026-12-13']), $this->armand($this->r216->building->floors()->first()->rooms()->create(['building_id' => $this->r216->building_id, 'number' => '250']), ['arrival_date' => '2026-12-14'])];
        $j = Invoice::create(['type' => 'stay', 'issue_date' => '2026-12-12', 'items' => [], 'subtotal' => 100, 'total' => 100, 'discount' => 0, 'service_charge' => 0, 'service_charge_rate' => 0, 'tax' => 0, 'tax_rate' => 0]);
        $j->stays()->attach($target2->id, ['amount' => 100, 'days' => 1, 'room_amount' => 100, 'charges' => json_encode([])]);
        $this->move($mover2, $target2->room, ['force' => '1', 'keep' => 'mover'])->assertSessionHas('error');
        $this->assertNotNull(Stay::find($target2->id));
        $this->move($mover2, $target2->room, ['force' => '1', 'keep' => 'target'])->assertSessionHas('success');
        $this->assertNull(Stay::find($mover2->id));
    }

    public function test_the_panel_hands_a_super_admin_what_is_needed_to_choose_and_the_page_has_the_choice(): void
    {
        [$mover, $target] = $this->twoDates();
        $this->sheetPaid($target, 50);
        $show = fn (User $u) => $this->act($u)->get(route('admin.sheet.stays.show', $mover))->assertOk();

        $admin = $show($this->admin());
        $admin->assertSee('&quot;why&quot;:&quot;same name and company, but the arrival dates differ (13\\/12 vs 14\\/12)&quot;', false)
            ->assertSee('&quot;mover&quot;:{&quot;name&quot;:&quot;Armand Adon&quot;,&quot;room&quot;:&quot;222&quot;,&quot;arrival&quot;:&quot;13\\/12\\/2026&quot;,&quot;rate&quot;:120', false)
            ->assertSee('&quot;target&quot;:{&quot;name&quot;:&quot;Armand Adon&quot;,&quot;room&quot;:&quot;216&quot;,&quot;arrival&quot;:&quot;14\\/12\\/2026&quot;,&quot;rate&quot;:82', false)
            ->assertSee('&quot;paid&quot;:50', false);
        $show($this->staff())->assertDontSee('&quot;why&quot;', false)->assertDontSee('&quot;target&quot;:{', false);

        $this->act($this->admin())->get(route('admin.sheet.index', ['building' => 'all']))->assertOk()->assertSee('data-force-keep', false)->assertSee('Which record\\\'s details do you want to keep?', false);
    }

    // ---- the permission: sheet.move_keep (opt-in; a super admin always has it)

    public function test_the_permission_is_an_opt_in_extra_nobody_has_unless_ticked_and_the_staff_form_saves_it(): void
    {
        $this->assertArrayHasKey('move_keep', Permissions::EXTRAS['sheet']);
        $this->assertContains('sheet.move_keep', Permissions::all());
        $this->assertStringContainsString('cannot be undone', Permissions::EXTRAS['sheet']['move_keep']['hint']);
        $this->assertStringContainsString('DELETED', Permissions::EXTRAS['sheet']['move_keep']['hint']);

        $everythingElse = array_values(array_diff(array_filter(Permissions::all(), fn ($p) => str_starts_with($p, 'sheet.')), ['sheet.move_keep']));
        $existing = $this->admin('staff', $everythingElse);
        $this->assertTrue($existing->hasPermission('sheet', 'move'));
        $this->assertFalse($existing->hasPermission('sheet', 'move_keep'), 'staff who can move and have every other sheet permission do not get it');
        $this->assertFalse($this->staff()->hasPermission('sheet', 'move_keep'));
        $this->assertTrue($this->keeper()->hasPermission('sheet', 'move_keep'));
        $this->assertTrue($this->admin()->hasPermission('sheet', 'move_keep'), 'a super admin always has it');

        $boss = $this->admin();
        $this->act($boss)->get(route('admin.staff.create'))->assertOk()->assertSee('Choose which record to keep when moving onto an occupied room');
        $this->act($boss)->post(route('admin.staff.store'), ['name' => 'Rita K', 'login_type' => 'email', 'email' => uniqid('rk') . '@example.test', 'role' => 'staff', 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x', 'is_active' => '1', 'permissions' => ['sheet.move', 'sheet.move_keep']])->assertSessionHasNoErrors();
        $saved = User::where('name', 'Rita K')->latest('id')->firstOrFail();
        $this->assertTrue($saved->hasPermission('sheet', 'move_keep'));
        $this->act($boss)->post(route('admin.staff.store'), ['name' => 'Rita L', 'login_type' => 'email', 'email' => uniqid('rl') . '@example.test', 'role' => 'staff', 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x', 'is_active' => '1', 'permissions' => ['sheet.move']])->assertSessionHasNoErrors();
        $this->assertFalse(User::where('name', 'Rita L')->latest('id')->firstOrFail()->hasPermission('sheet', 'move_keep'));
    }

    public function test_staff_with_the_extra_can_force_and_choose_either_record(): void
    {
        [$mover, $target] = $this->twoDates();
        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'mover'], $this->keeper())->assertSessionHas('success')->assertSessionMissing('error');
        $this->assertNull(Stay::find($target->id));
        $this->assertSame($this->r216->id, $mover->fresh()->room_id);
        $this->assertEquals('2026-12-13', $mover->fresh()->arrival_date->toDateString());
        $this->assertSame(0, $this->open($this->r222));
        $log = ActivityLog::where('route', 'admin.sheet.stays.move')->latest('id')->firstOrFail();
        $this->assertStringContainsString('Forced a move: kept the record of Armand Adon', $log->description);

        [$mover2, $target2] = $this->twoDates();
        $this->move($mover2, $this->r216, ['force' => '1'], $this->keeper())->assertSessionHas('success');   // no choice posted: the room's record, as for a super admin
        $this->assertNull(Stay::find($mover2->id));
        $this->assertNotNull(Stay::find($target2->id));
    }

    public function test_staff_without_the_extra_cannot_force_or_choose_even_with_a_tampered_post(): void
    {
        [$mover, $target] = $this->twoDates();
        foreach ([['force' => '1'], ['force' => '1', 'keep' => 'mover'], ['force' => '1', 'keep' => 'target'], ['keep' => 'mover'], ['force' => 1, 'keep' => 'mover']] as $post) {
            $this->move($mover, $this->r216, $post, $this->staff())->assertSessionHas('error');
            $this->assertNotNull(Stay::find($mover->id), json_encode($post));
            $this->assertNotNull(Stay::find($target->id), json_encode($post));
            $this->assertSame($this->r222->id, $mover->fresh()->room_id);
            $this->assertSame($this->r216->id, $target->fresh()->room_id);
        }
        $this->assertSame(0, StayMove::count());

        // a person who may only choose (no sheet.move) is stopped at the door
        $onlyKeep = $this->admin('staff', ['sheet.view', 'sheet.move_keep']);
        $this->move($mover, $this->r216, ['force' => '1', 'keep' => 'mover'], $onlyKeep)->assertForbidden();
        $this->assertNotNull(Stay::find($target->id));
    }

    public function test_the_refusal_only_offers_force_to_somebody_who_may_use_it(): void
    {
        [$mover] = $this->twoDates();

        $this->move($mover, $this->r216, [], $this->staff());
        $plain = session('error');
        $this->assertStringContainsString('A merge needs the name, company and arrival date to match.', $plain);
        $this->assertStringContainsString('Ask a super admin, or a colleague who may choose which record to keep', $plain);
        $this->assertStringNotContainsString('Force', $plain);
        $this->assertStringNotContainsString('Tick', $plain);

        foreach ([$this->keeper(), $this->admin()] as $who) {
            $this->move($mover, $this->r216, [], $who);
            $this->assertStringContainsString('Tick Force and choose which of the two records to keep', session('error'));
            $this->assertStringNotContainsString('Ask a super admin', session('error'));
        }
    }

    public function test_the_move_panel_offers_force_and_the_facts_to_a_holder_and_not_to_anyone_else(): void
    {
        [$mover, $target] = $this->twoDates();
        $tree = fn (User $u) => collect(app(StayMerge::class)->tree($mover, $u->hasPermission('sheet', 'move_keep'))['tree'])->flatMap(fn ($b) => $b['floors'])->flatMap(fn ($f) => $f['rooms'])->firstWhere('number', '216');
        $this->assertSame('force', $tree($this->keeper())['state']);
        $this->assertSame('force', $tree($this->admin())['state']);
        $this->assertSame('taken', $tree($this->staff())['state']);

        $show = fn (User $u) => $this->act($u)->get(route('admin.sheet.stays.show', $mover))->assertOk();
        $show($this->keeper())->assertSee('&quot;why&quot;:&quot;same name and company, but the arrival dates differ', false)->assertSee('&quot;mover&quot;:{', false)->assertSee('&quot;target&quot;:{', false);
        $show($this->staff())->assertDontSee('&quot;why&quot;', false)->assertDontSee('&quot;mover&quot;', false)->assertDontSee('&quot;target&quot;:{', false);
    }

    public function test_the_extra_does_not_open_the_duplicate_guests_list_which_stays_super_admin_only(): void
    {
        $a = $this->armand($this->r216);
        $this->armand($this->r222);
        $this->act($this->keeper())->post(route('admin.sheet.duplicates.merge'), ['keep' => $a->id])->assertForbidden();
        $this->assertSame(2, Stay::where('company_id', $this->unfpa->id)->count());
        $this->act($this->keeper())->get(route('admin.sheet.index', ['building' => 'all']))->assertOk()->assertDontSee('in more than one room');
        $this->assertTrue(Permissions::isSuperAdminOnly('admin.sheet.duplicates.merge'));
    }

    /** Only Google Sheet amounts are recognised as the same money: what staff typed is added up, so the screen must not promise otherwise. */
    public function test_the_merge_screens_say_that_money_typed_by_staff_is_added_up(): void
    {
        $this->armand($this->r216);
        $this->armand($this->r222);

        $this->act($this->admin())->get(route('admin.sheet.index', ['building' => 'all']))->assertOk()
            ->assertSee('1 guest is in more than one room')
            ->assertDontSee('nothing is counted twice')
            ->assertSee('added up, even when it is the same money on both records', false);
    }
}
