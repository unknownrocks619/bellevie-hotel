<?php

namespace Tests\Feature\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\PaymentProofs;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Daily Sheet → Quick Pay: next to New check-in. It opens the one "Record payment" dialog with a floor-map style room picker on top that
 * lists only the rooms that still owe something; picking a room shows the guest and points the dialog at that stay. No permission of its
 * own: it is the guest payment permission (sheet.payments), because it only records guest payments.
 */
class QuickPayTest extends TestCase
{
    use DatabaseTransactions;

    private Building $b1;
    private Building $b2;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-16 17:30:00');
        // proofs go to private Cloudinary storage: never from tests
        $this->app->instance(PaymentProofs::class, new class extends PaymentProofs {
            public function __construct() {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => 10]; }
            public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string { return 'https://api.cloudinary.test/proof/' . $publicId; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
        $this->b1 = Building::create(['name' => 'Building One', 'sort_order' => 1]);
        $this->b2 = Building::create(['name' => 'Building Two', 'sort_order' => 2]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(array $perms = [], string $role = 'staff'): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('qp') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(Building $b, string $n, int $floor = 1): Room
    {
        return $b->floors()->firstOrCreate(['number' => $floor])->rooms()->create(['building_id' => $b->id, 'number' => $n]);
    }

    /** In house since 10/12, 100 a night: 7 days to 16/12 = 700 billed, 700 due unless paid. */
    private function owing(Room $room, string $name, array $over = []): Stay
    {
        return Stay::create($over + ['room_id' => $room->id, 'guest_name' => $name, 'arrival_date' => '2026-12-10', 'planned_departure' => '2026-12-20', 'rate' => 100, 'pax' => 1, 'status' => 'in_house']);
    }

    private function pay(Stay $s, float $amount): void
    {
        Payment::create(['amount' => $amount, 'paid_on' => '2026-12-12', 'method' => 'cash'])->allocations()->create(['stay_id' => $s->id, 'amount' => $amount]);
    }

    private function list(User $u, string $q = '')
    {
        return $this->act($u)->getJson(route('admin.sheet.quickpay.list') . $q);
    }

    // ---------------------------------------------------------------- permission and button

    public function test_it_needs_the_guest_payment_permission_and_adds_no_permission_of_its_own(): void
    {
        $this->owing($this->room($this->b1, '101'), 'Owes Money');
        $without = $this->user(['sheet.view', 'sheet.create']);
        $with = $this->user(['sheet.view', 'sheet.payments']);

        $this->list($without)->assertForbidden();
        $this->list($with)->assertOk();
        $this->list($this->user([], 'super_admin'))->assertOk();
        $this->assertSame(['sheet', 'payments'], \App\Support\Permissions::forRoute('admin.sheet.quickpay.list'));
        $this->assertArrayNotHasKey('quickpay', \App\Support\Permissions::EXTRAS['sheet']);
    }

    public function test_the_button_is_next_to_new_check_in_before_hand_over_and_only_for_those_who_may_record_payments(): void
    {
        $this->owing($this->room($this->b1, '101'), 'Owes Money');
        $btn = 'class="cs-btn" data-quickpay-open';

        $html = $this->act($this->user(['sheet.view', 'sheet.create', 'sheet.payments', 'sheet.handover']))->get(route('admin.sheet.index'))->assertOk()->assertSee($btn, false)->getContent();
        $this->assertLessThan(strpos($html, $btn), strpos($html, 'data-new-stay-any'), 'after New check-in');
        $this->assertLessThan(strpos($html, 'class="cs-btn" data-handover-open'), strpos($html, $btn), 'before Hand over');
        $this->assertStringContainsString('id="qpPick"', $html, 'the room picker is part of the payment dialog');

        $this->act($this->user(['sheet.view', 'sheet.create']))->get(route('admin.sheet.index'))->assertOk()->assertDontSee('data-quickpay-open', false)->assertDontSee('qpPick', false);
        // today only: the dialog records a payment today
        $this->act($this->user([], 'super_admin'))->get(route('admin.sheet.index', ['date' => '2026-12-14']))->assertOk()->assertDontSee($btn, false);
    }

    // ---------------------------------------------------------------- what is listed

    public function test_only_rooms_that_owe_something_are_listed(): void
    {
        $owes = $this->owing($this->room($this->b1, '101'), 'Owes Money');
        $part = $this->owing($this->room($this->b1, '102'), 'Owes Some');
        $this->pay($part, 300);
        $paid = $this->owing($this->room($this->b1, '103'), 'Paid Up');
        $this->pay($paid, 700);
        $ahead = $this->owing($this->room($this->b1, '104'), 'Paid Ahead');
        $this->pay($ahead, 900);
        $this->owing($this->room($this->b1, '105'), 'Cancelled', ['status' => 'cancelled']);
        $this->owing($this->room($this->b1, '106'), 'Left This Morning', ['status' => 'checked_out', 'checked_out_on' => '2026-12-16']);
        $this->owing($this->room($this->b1, '107'), 'Booked For Later', ['status' => 'reserved', 'arrival_date' => '2026-12-20']);
        $this->room($this->b1, '108');   // empty

        $rooms = collect($this->list($this->user([], 'super_admin'))->assertOk()->json('floors'))->flatMap(fn ($f) => $f['rooms']);

        $this->assertSame(['101', '102'], $rooms->pluck('number')->all(), 'paid up, paid ahead, cancelled, left, booked for later and empty rooms are not listed');
        $due = $rooms->mapWithKeys(fn ($r) => [$r['number'] => $r['stays'][0]['due']])->all();
        $this->assertEquals(['101' => 700, '102' => 400], $due);
    }

    public function test_guests_arriving_today_who_are_not_checked_in_owe_the_first_day_like_on_the_floor_map(): void
    {
        $this->owing($this->room($this->b1, '101'), 'Arrives Today', ['status' => 'reserved', 'arrival_date' => '2026-12-16']);

        $stay = $this->list($this->user([], 'super_admin'))->json('floors.0.rooms.0.stays.0');

        $this->assertSame('Arrives Today', $stay['guest']);
        $this->assertEquals(100, $stay['due']);
    }

    public function test_floors_are_grouped_by_building_and_floor_with_rooms_in_number_order(): void
    {
        $this->owing($this->room($this->b2, '3'), 'Two Three');
        $this->owing($this->room($this->b1, '316', 3), 'One Three Sixteen');
        $this->owing($this->room($this->b1, '25', 1), 'One Twenty Five');
        $this->owing($this->room($this->b1, '4', 1), 'One Four');
        $this->room($this->b1, '99', 2);   // a floor with nothing owed: not listed

        $json = $this->list($this->user([], 'super_admin'))->assertOk()->json();

        $this->assertSame(['Building One Floor 1', 'Building One Floor 3', 'Building Two Floor 1'], array_column($json['floors'], 'label'));
        $this->assertSame(['4', '25'], array_column($json['floors'][0]['rooms'], 'number'));
        $this->assertSame([$this->b1->id, $this->b1->id, $this->b2->id], array_column($json['floors'], 'building_id'));
        $this->assertSame([['id' => $this->b1->id, 'name' => 'Building One'], ['id' => $this->b2->id, 'name' => 'Building Two']], $json['buildings']);
    }

    public function test_an_inactive_building_is_left_out(): void
    {
        $old = Building::create(['name' => 'Old Wing', 'is_active' => false]);
        $this->owing($this->room($old, '1'), 'Hidden');

        $this->assertSame([], $this->list($this->user([], 'super_admin'))->json('floors'));
    }

    public function test_every_listed_guest_carries_what_the_payment_dialog_needs(): void
    {
        $s = $this->owing($this->room($this->b1, '101'), 'Owes Money', ['guest_initials' => 'Mr', 'pax' => 2, 'arrival_date' => '2026-12-10']);
        $this->pay($s, 200);

        $g = $this->list($this->user([], 'super_admin'))->json('floors.0.rooms.0.stays.0');

        $this->assertSame($s->id, $g['id']);
        $this->assertSame('Mr Owes Money', $g['name']);
        $this->assertSame('Individual', $g['company']);
        $this->assertSame('10/12/2026', $g['from']);
        $this->assertSame(2, $g['pax']);
        $this->assertEquals([700, 200, 500], [$g['total'], $g['paid'], $g['due']]);
        $this->assertSame(route('admin.sheet.payments.store', $s), $g['pay']['action']);
        $this->assertSame('Owes Money · room 101', $g['pay']['ref']);
        $this->assertEquals(500, $g['pay']['balance']);
        $this->assertSame($s->id, $g['pay']['stay']);
        $this->assertSame([], $g['pay']['invoices']);
    }

    public function test_two_guests_owing_in_the_same_room_are_both_offered(): void
    {
        $room = $this->room($this->b1, '101');
        $this->owing($room, 'Leaving', ['planned_departure' => '2026-12-16']);
        $this->owing($room, 'Arriving', ['status' => 'reserved', 'arrival_date' => '2026-12-16']);

        $room = $this->list($this->user([], 'super_admin'))->json('floors.0.rooms');

        $this->assertCount(1, $room, 'one cell for the room');
        $this->assertSame(['Leaving', 'Arriving'], array_column($room[0]['stays'], 'guest'));
    }

    public function test_amounts_on_the_cells_follow_the_floor_map_permission(): void
    {
        $this->owing($this->room($this->b1, '101'), 'Owes Money');

        $this->assertFalse($this->list($this->user(['sheet.view', 'sheet.payments']))->json('amounts'));
        $this->assertTrue($this->list($this->user(['sheet.view', 'sheet.payments', 'sheet.map_amounts']))->json('amounts'));
        $this->assertTrue($this->list($this->user([], 'super_admin'))->json('amounts'));
    }

    public function test_nobody_owing_gives_an_empty_list(): void
    {
        $this->owing($this->room($this->b1, '101'), 'Paid Up', ['rate' => 0]);

        $this->assertSame([], $this->list($this->user([], 'super_admin'))->assertOk()->json('floors'));
    }

    public function test_the_payment_itself_is_the_normal_guest_payment(): void
    {
        $s = $this->owing($this->room($this->b1, '101'), 'Owes Money');
        $u = $this->user(['sheet.view', 'sheet.payments']);

        $this->act($u)->post(route('admin.sheet.payments.store', $s), ['method' => 'other', 'amount' => 700, 'paid_at' => '2026-12-16', 'details' => ['reference' => 'R-1', 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg'), '_stay' => $s->id])->assertSessionHasNoErrors();

        $this->assertSame([], $this->list($u)->json('floors'), 'once paid, the room leaves the list');
    }
}
