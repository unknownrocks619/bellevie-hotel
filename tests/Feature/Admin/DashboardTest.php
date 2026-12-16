<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\BookingAlert;
use App\Models\BookingPayment;
use App\Models\Lead;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Models\VisitorSession;
use App\Services\DashboardInsights;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The admin dashboard: figures from every part of the system, shown only to those who may see them. */
class DashboardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-14 10:00:00');
        Setting::set('currency_symbol', '$');
        Setting::set('sheet_inclusive_days', '1');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create(['name' => 'Dana ' . uniqid(), 'email' => uniqid('db') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'is_active' => true, 'permissions' => $permissions]);
    }

    private function dashboard(User $u, array $query = [])
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.dashboard', $query));
    }

    private function stay(array $attrs): Stay
    {
        $b = Building::where('name', 'Dash block')->first() ?? Building::create(['name' => 'Dash block', 'code' => 'DSH', 'is_active' => true]);
        $floor = $b->floors()->firstOrCreate(['number' => 1]);
        $room = $floor->rooms()->create(['building_id' => $b->id, 'number' => (string) random_int(1000, 9999)]);

        return Stay::create($attrs + ['room_id' => $room->id, 'rate' => 100, 'status' => 'in_house', 'arrival_date' => '2026-12-10', 'guest_name' => 'Guest ' . uniqid()]);
    }

    private function booking(array $attrs = []): Booking
    {
        $room = Room::query()->first() ?? Room::create([
            'room_type_id' => RoomType::create(['name' => 'T', 'slug' => uniqid('t-'), 'is_active' => true])->id, 'name' => 'R', 'description' => 'R', 'slug' => uniqid('r-'), 'room_number' => '901', 'price_per_night' => 100, 'is_active' => true,
        ]);

        return Booking::create($attrs + ['room_id' => $room->id, 'guest_first_name' => 'Web', 'guest_last_name' => 'Booker', 'guest_email' => 'w@example.test', 'check_in' => '2026-12-02', 'check_out' => '2026-12-04', 'nights' => 2, 'adults' => 1, 'children' => 0,
            'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 200, 'status' => 'checked_out', 'payment_status' => 'partial', 'source' => 'admin']);
    }

    private function insights(?User $u = null): DashboardInsights
    {
        return new DashboardInsights($u ?? $this->user());
    }

    public function test_super_admin_sees_every_block_and_the_figures_add_up(): void
    {
        $admin = $this->user();
        $start = $this->insights($admin);
        $before = $start->money($start->period('month'));

        // 10–14 Dec at 100 a day = 500, plus 40 restaurant, 150 paid → 390 owed.
        $s = $this->stay(['guest_name' => 'Stay Payer', 'planned_departure' => '2026-12-20']);
        $s->charges()->create(['kind' => 'resto', 'amount' => 40, 'charged_on' => '2026-12-12']);
        Payment::create(['amount' => 150, 'paid_on' => '2026-12-14', 'method' => 'cash', 'reference' => 'DB-1'])->allocations()->create(['stay_id' => $s->id, 'amount' => 150]);
        // Website booking of 200 with 50 paid → 150 owed.
        $b = $this->booking();
        BookingPayment::create(['booking_id' => $b->id, 'amount' => 50, 'paid_at' => '2026-12-05', 'method' => 'card', 'reference' => 'DB-2']);
        VisitorSession::create(['session_key' => uniqid(), 'visitor_key' => uniqid(), 'source' => 'organic', 'started_at' => now(), 'last_activity_at' => now(), 'page_views' => 1]);
        Lead::create(['contact_name' => 'New Enquiry', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm', 'estimated_value' => 900]);

        $i = $this->insights($admin);
        $money = $i->money($i->period('month'));
        $this->assertEquals(200, round($money['collected'] - $before['collected'], 2));
        $this->assertEquals(540, round($money['owed'] - $before['owed'], 2));   // 390 + 150
        $this->assertEquals(740, round($money['billed'] - $before['billed'], 2));   // 540 sheet + 200 booking
        $this->assertEquals($money['collected'], round($money['by_source']->sum('amount'), 2));
        $this->assertEquals($money['collected'], round(collect($money['days'])->sum(fn ($d) => $d['sheet'] + $d['web'] + $d['lead']), 2));

        $sales = $i->sales($i->period('month'));
        $this->assertGreaterThanOrEqual(1, $sales['traffic']['visitors']);
        $this->assertGreaterThanOrEqual(1, $sales['leads']['enquiries']);

        $this->dashboard($admin)->assertOk()
            ->assertSee('Needs attention')->assertSee('Occupancy by building')->assertSee('Still owed (all time)')
            ->assertSee('Enquiry pipeline')->assertSee('Waiting on someone')->assertSee('DSH');
    }

    public function test_what_is_owed_on_the_sheet_matches_the_daily_sheet_figures(): void
    {
        foreach (['1', '0'] as $inclusive) {
            Setting::set('sheet_inclusive_days', $inclusive);
            $stays = [
                $this->stay(['planned_departure' => '2026-12-16']),
                $this->stay(['status' => 'checked_out', 'arrival_date' => '2026-10-01', 'checked_out_on' => '2026-10-04', 'planned_departure' => '2026-10-04']),
                $this->stay(['arrival_date' => '2026-12-14']),
            ];
            $stays[0]->charges()->create(['kind' => 'laundry', 'amount' => 12.5, 'charged_on' => '2026-12-11']);
            $stays[0]->charges()->create(['kind' => 'other', 'amount' => 99, 'charged_on' => '2026-12-30']);   // dated later: not yet owed
            $i = $this->insights();
            $money = $i->money($i->period('month'));
            $expected = Stay::with(['charges', 'allocations.payment'])->whereIn('status', ['in_house', 'checked_out'])->get()
                ->sum(fn (Stay $s) => max(0, $s->figures(today())['due']));
            $bookings = Booking::whereIn('status', Booking::EARNING_STATUSES)->whereIn('payment_status', ['pending', 'partial'])->count();
            if ($bookings === 0) {
                $this->assertEquals(round($expected, 2), $money['owed'], "inclusive={$inclusive}");
            }
            foreach ($stays as $s) {
                $s->charges()->delete();
                $s->delete();
            }
        }
    }

    public function test_old_balances_are_aged_and_listed_first_for_attention(): void
    {
        $this->stay(['status' => 'checked_out', 'arrival_date' => '2026-09-01', 'checked_out_on' => '2026-09-03', 'planned_departure' => '2026-09-03', 'guest_name' => 'Long Gone']);   // 2 days = 200
        $i = $this->insights();
        $money = $i->money($i->period('month'));
        $this->assertGreaterThanOrEqual(200, $money['overdue']);
        $this->assertContains('Long Gone', $money['debtors']->pluck('name'));
        $this->assertNotNull($i->attention()->first(fn ($a) => str_contains($a['title'], 'older than 30 days')));
    }

    public function test_warnings_are_listed_worst_first(): void
    {
        $admin = $this->user();
        $this->stay(['planned_departure' => '2026-12-12']);   // should have left
        $this->stay(['status' => 'reserved', 'arrival_date' => '2026-12-13']);   // never arrived
        $b = $this->booking();
        BookingAlert::create(['booking_id' => $b->id, 'booking_reference' => $b->booking_reference, 'event' => 'amount', 'changes' => []]);

        $items = $this->insights($admin)->attention();
        $titles = $items->pluck('title')->implode('|');
        $this->assertStringContainsString('should have left', $titles);
        $this->assertStringContainsString('not checked in', $titles);
        $this->assertStringContainsString('amount', strtolower($titles));
        $rank = $items->pluck('level')->map(fn ($l) => ['crit' => 0, 'warn' => 1, 'info' => 2][$l])->values()->all();
        $sorted = $rank;
        sort($sorted);
        $this->assertSame($sorted, $rank);
        $this->dashboard($admin)->assertOk()->assertSee('should have left');
    }

    public function test_staff_with_only_the_dashboard_see_no_money_guests_or_leads(): void
    {
        $this->stay(['planned_departure' => '2026-12-12', 'guest_name' => 'Secret Person']);
        $u = $this->user('staff', ['dashboard.view']);
        $i = $this->insights($u);

        $this->assertNull($i->money($i->period('month')));
        $this->assertNull($i->sales($i->period('month')));
        $this->assertNull($i->rightNow());
        $this->assertNull($i->myDay());
        $this->assertNull($i->activity());
        $this->assertTrue($i->attention()->isEmpty());
        $this->assertTrue($i->waiting()->isEmpty());

        $this->dashboard($u)->assertOk()->assertSee('Nothing needs attention')->assertDontSee('Secret Person')
            ->assertDontSee('Collected')->assertDontSee('Occupancy by building')->assertDontSee('Enquiry pipeline')->assertDontSee('Latest activity');
    }

    public function test_front_desk_sees_their_work_but_not_money(): void
    {
        $this->stay(['planned_departure' => '2026-12-12']);
        $u = $this->user('staff', ['dashboard.view', 'sheet.view']);

        $i = $this->insights($u);
        $this->assertNull($i->money($i->period('month')));
        $this->assertNull($i->rightNow(), 'occupancy needs the daily sheet "rooms occupied" permission');
        $this->assertSame(['Guests to check in', 'Guests to check out'], $i->myDay()->pluck('label')->all());
        $html = $this->dashboard($u)->assertOk()->assertSee('My day')->assertSee('should have left')->assertDontSee('Still owed')->getContent();
        $this->assertStringNotContainsString('older than 30 days', $html);

        $u->update(['permissions' => ['dashboard.view', 'sheet.view', 'sheet.kpi_rooms']]);
        $this->assertNotNull($this->insights($u)->rightNow()['sheet']);
    }

    public function test_the_period_switch_changes_the_window(): void
    {
        $i = $this->insights();
        $this->assertSame('2026-12-01', $i->period(null)['from']->toDateString());
        $this->assertSame('2026-11-14', $i->period('month')['prevTo']->toDateString());
        $this->assertSame(['2026-12-08', '2026-12-07'], [$i->period('7')['from']->toDateString(), $i->period('7')['prevTo']->toDateString()]);
        $this->assertSame('2026-12-14', $i->period('today')['from']->toDateString());
        $this->assertSame('month', $i->period('nonsense')['key']);
        $this->assertCount(7, $i->money($i->period('today'))['days']);

        $admin = $this->user();
        foreach (['today', '7', '30', 'month'] as $p) {
            $this->dashboard($admin, ['period' => $p])->assertOk()->assertSee('Needs attention');
        }
    }
}
