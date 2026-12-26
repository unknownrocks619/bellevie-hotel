<?php

namespace Tests\Feature\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Status;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Undo check-out puts the guest back in the room today, so it is refused when someone else has taken the room since,
 * including a guest who arrived on the departure day itself (an ordinary same-day turnover).
 */
class UndoCheckOutTest extends TestCase
{
    use DatabaseTransactions;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-16 09:00:00');
        $b = Building::create(['name' => 'UC' . uniqid()]);
        $this->room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => '101']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function stay(string $name, string $arrival, string $planned, string $status, ?string $out = null): Stay
    {
        return Stay::create(['room_id' => $this->room->id, 'guest_name' => $name, 'arrival_date' => $arrival, 'planned_departure' => $planned,
            'rate' => 100, 'pax' => 1, 'status' => $status, 'checked_out_on' => $out]);
    }

    private function undo(Stay $stay)
    {
        $u = User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('uc') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);

        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->post(route('admin.sheet.stays.reopen', $stay));
    }

    public function test_it_is_refused_when_a_new_guest_moved_in_on_the_departure_day(): void
    {
        $old = $this->stay('Old Guest', '2026-12-14', '2026-12-16', 'checked_out', '2026-12-16');
        $this->stay('New Guest', '2026-12-16', '2026-12-18', 'in_house');

        $this->undo($old)->assertSessionHas('error', fn ($m) => str_contains($m, 'New Guest'));

        $this->assertSame('checked_out', $old->fresh()->status);
        $this->assertSame(1, Stay::where('room_id', $this->room->id)->where('status', 'in_house')->count());
    }

    public function test_the_rooms_status_menu_refuses_it_too(): void
    {
        $old = $this->stay('Old Guest', '2026-12-14', '2026-12-16', 'checked_out', '2026-12-16');
        $this->stay('New Guest', '2026-12-16', '2026-12-18', 'in_house');
        $u = User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('uc') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])
            ->postJson(route('admin.sheet.stays.status', $old), ['status_id' => Status::key('room', 'continue')->id])
            ->assertUnprocessable();

        $this->assertSame('checked_out', $old->fresh()->status);
    }

    public function test_it_is_refused_when_someone_stayed_in_the_room_after_the_guest_left(): void
    {
        $old = $this->stay('Old Guest', '2026-12-10', '2026-12-12', 'checked_out', '2026-12-12');
        $this->stay('Short Guest', '2026-12-13', '2026-12-14', 'checked_out', '2026-12-14');

        $this->undo($old)->assertSessionHas('error', fn ($m) => str_contains($m, 'Short Guest'));

        $this->assertSame('checked_out', $old->fresh()->status);
    }

    public function test_it_is_allowed_when_the_next_guest_has_not_arrived_yet_on_the_departure_day(): void
    {
        $old = $this->stay('Old Guest', '2026-12-14', '2026-12-16', 'checked_out', '2026-12-16');
        $this->stay('Next Guest', '2026-12-16', '2026-12-18', 'reserved');

        $this->undo($old)->assertSessionHas('success');

        $this->assertSame('in_house', $old->fresh()->status);
    }

    public function test_it_is_allowed_when_the_room_has_stayed_empty(): void
    {
        $old = $this->stay('Old Guest', '2026-12-10', '2026-12-12', 'checked_out', '2026-12-12');

        $this->undo($old)->assertSessionHas('success');

        $this->assertSame('in_house', $old->fresh()->status);
    }
}
