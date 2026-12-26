<?php

namespace Tests\Feature\Bookings;

use App\Models\Booking;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\BookingPeople;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** A cancelled or no-show booking lets its rooms go, so it may only come back while they are still free. */
class RestoreBookingTest extends TestCase
{
    use DatabaseTransactions;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        $this->type = RoomType::create(['name' => 'Restore type', 'slug' => uniqid('rt-'), 'is_active' => true]);
    }

    private function admin(): User
    {
        return User::create(['name' => 'Boss ' . uniqid(), 'email' => uniqid('rb') . '@example.test', 'password' => bcrypt('password'), 'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);
    }

    private function room(): Room
    {
        return Room::create(['room_type_id' => $this->type->id, 'name' => 'Room ' . uniqid(), 'description' => 'x', 'slug' => uniqid('r-'),
            'room_number' => (string) random_int(1000, 99999), 'price_per_night' => 100, 'is_active' => true]);
    }

    private function booking(Room $room, string $status, string $in = '2027-03-10', string $out = '2027-03-13'): Booking
    {
        return Booking::create([
            'room_id' => $room->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Test', 'guest_email' => uniqid('g') . '@example.test',
            'check_in' => $in, 'check_out' => $out, 'nights' => 3, 'adults' => 1, 'children' => 0, 'price_per_night' => 100,
            'subtotal' => 300, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 300,
            'status' => $status, 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    private function changeStatus(Booking $booking, string $status)
    {
        return $this->actingAs($this->admin())->patch(route('admin.bookings.status', $booking), ['status' => $status]);
    }

    public function test_a_cancelled_booking_cannot_come_back_onto_a_room_booked_since(): void
    {
        $room = $this->room();
        $old = $this->booking($room, 'cancelled');
        $new = $this->booking($room, 'confirmed', '2027-03-12', '2027-03-15');   // one night in common

        foreach (['pending', 'confirmed', 'checked_in', 'checked_out'] as $status) {
            $this->changeStatus($old, $status)->assertSessionHasErrors('status');
            $this->assertSame('cancelled', $old->fresh()->status, "restored as {$status}");
        }
        $this->assertStringContainsString($new->booking_reference, session('errors')->first('status'));
        $this->assertStringContainsString('Change the room or dates of this booking first', session('errors')->first('status'));
    }

    public function test_a_no_show_cannot_come_back_onto_a_room_booked_since_and_keeps_its_reason(): void
    {
        $room = $this->room();
        $old = $this->booking($room, 'no_show');
        $old->update(['no_show_reason' => 'Booked elsewhere', 'no_show_at' => now()]);
        $this->booking($room, 'pending');

        $this->changeStatus($old, 'confirmed')->assertSessionHasErrors('status');

        $this->assertSame('no_show', $old->fresh()->status);
        $this->assertSame('Booked elsewhere', $old->fresh()->no_show_reason);
    }

    public function test_every_person_on_the_booking_must_still_have_their_room(): void
    {
        $mine = $this->room();
        $second = $this->room();
        $old = $this->booking($mine, 'confirmed');
        app(BookingPeople::class)->add($old, ['first_name' => 'Ben', 'room_id' => $second->id, 'check_in' => '2027-03-11', 'check_out' => '2027-03-14']);
        $old->fresh()->update(['status' => 'cancelled']);
        $this->booking($second, 'confirmed', '2027-03-13', '2027-03-16');   // only Ben's last night

        $this->changeStatus($old, 'confirmed')->assertSessionHasErrors('status');
        $this->assertSame('cancelled', $old->fresh()->status);
    }

    public function test_it_comes_back_when_the_room_is_still_free(): void
    {
        $room = $this->room();
        $old = $this->booking($room, 'no_show');
        $old->update(['no_show_reason' => 'Booked elsewhere', 'no_show_at' => now()]);
        $this->booking($room, 'confirmed', '2027-03-13', '2027-03-15');   // arrives the day this one leaves
        $this->booking($room, 'cancelled');                               // does not hold the room

        $this->changeStatus($old, 'confirmed')->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('confirmed', $old->fresh()->status);
        $this->assertNull($old->fresh()->no_show_reason);
    }

    public function test_it_comes_back_after_being_moved_to_a_free_room(): void
    {
        $room = $this->room();
        $free = $this->room();
        $old = $this->booking($room, 'cancelled');
        $this->booking($room, 'confirmed');

        app(BookingPeople::class)->changeRoom($old, $old->primaryPerson(), $free->id);
        $this->changeStatus($old, 'confirmed')->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $old->fresh()->status);
    }
}
