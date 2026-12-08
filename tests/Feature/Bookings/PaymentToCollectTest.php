<?php

namespace Tests\Feature\Bookings;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Bookings list "Payment to collect": confirmed / in-house bookings not marked Paid, refunded left out. */
class PaymentToCollectTest extends TestCase
{
    use DatabaseTransactions;

    private function booking(array $attrs): Booking
    {
        $room = Room::query()->first() ?? Room::create([
            'room_type_id' => \App\Models\RoomType::create(['name' => 'Test type', 'slug' => uniqid('tt-'), 'is_active' => true])->id,
            'name' => 'Test room', 'description' => 'Test', 'slug' => uniqid('tr-'), 'room_number' => '902', 'price_per_night' => 100, 'is_active' => true,
        ]);
        return Booking::create($attrs + [
            'room_id' => $room->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Test', 'guest_email' => 'ana@example.test',
            'check_in' => today()->addDays(30), 'check_out' => today()->addDays(32), 'nights' => 2, 'adults' => 1, 'children' => 0,
            'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 200,
            'status' => 'confirmed', 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    private function toCollect(): float
    {
        Cache::flush();
        $admin = User::create([
            'name' => 'Admin ' . uniqid(), 'email' => uniqid('pc') . '@example.test', 'password' => bcrypt('password'),
            'role' => 'super_admin', 'permissions' => [], 'is_active' => true,
        ]);
        $stats = null;
        $this->actingAs($admin)->get(route('admin.bookings.index'))->assertOk()
            ->assertViewHas('stats', function ($s) use (&$stats) { $stats = $s; return true; });
        return (float) $stats['unpaid'];
    }

    public function test_unpaid_and_partial_count_but_refunded_paid_and_pending_bookings_do_not(): void
    {
        $before = $this->toCollect();

        $this->booking(['payment_status' => 'pending', 'total_amount' => 300]);   // Unpaid → counts
        $this->booking(['payment_status' => 'partial', 'total_amount' => 200]);   // Partial → counts
        $this->booking(['payment_status' => 'refunded', 'total_amount' => 999]);  // Refunded → not counted
        $this->booking(['payment_status' => 'paid', 'total_amount' => 777]);      // Paid → not counted
        $this->booking(['status' => 'pending', 'total_amount' => 555]);           // pending booking → not counted

        $this->assertEqualsWithDelta($before + 500, $this->toCollect(), 0.001);
    }
}
