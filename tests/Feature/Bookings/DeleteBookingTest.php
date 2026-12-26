<?php

namespace Tests\Feature\Bookings;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Deleting a booking would take its payments with it, so it is refused while any is recorded. */
class DeleteBookingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create(['name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid('db') . '@example.test', 'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true]);
    }

    private function booking(): Booking
    {
        $type = RoomType::create(['name' => 'Delete type', 'slug' => uniqid('dt-'), 'is_active' => true]);
        $room = Room::create(['room_type_id' => $type->id, 'name' => 'Room ' . uniqid(), 'description' => 'x', 'slug' => uniqid('r-'),
            'room_number' => (string) random_int(1000, 99999), 'price_per_night' => 100, 'is_active' => true]);

        return Booking::create([
            'room_id' => $room->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Test', 'guest_email' => uniqid('g') . '@example.test',
            'check_in' => '2027-03-10', 'check_out' => '2027-03-13', 'nights' => 3, 'adults' => 1, 'children' => 0, 'price_per_night' => 100,
            'subtotal' => 300, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 300,
            'status' => 'confirmed', 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    private function pay(Booking $booking, float $amount): BookingPayment
    {
        return $booking->payments()->create(['amount' => $amount, 'paid_at' => today(), 'method' => 'cash', 'reference' => 'V-' . uniqid()]);
    }

    public function test_a_booking_with_a_payment_cannot_be_deleted_by_anyone(): void
    {
        $booking = $this->booking();
        $payment = $this->pay($booking, 150);

        foreach ([$this->user('staff', ['bookings.view', 'bookings.delete']), $this->user('super_admin')] as $user) {
            $this->actingAs($user)->delete(route('admin.bookings.destroy', $booking))->assertSessionHasErrors('payments');
        }

        $message = session('errors')->first('payments');
        $this->assertStringContainsString('150.00', $message);
        $this->assertStringContainsString('Remove the payments first, or cancel the booking', $message);
        $this->assertNotNull($booking->fresh());
        $this->assertNotNull($payment->fresh());
    }

    public function test_it_can_be_deleted_once_its_payments_are_removed(): void
    {
        $booking = $this->booking();
        $payment = $this->pay($booking, 150);
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->delete(route('admin.bookings.payments.destroy', [$booking, $payment]))->assertSessionHas('success');
        $this->actingAs($admin)->delete(route('admin.bookings.destroy', $booking))->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertNull($booking->fresh());
    }

    public function test_no_other_code_can_delete_it_either(): void
    {
        $booking = $this->booking();
        $payment = $this->pay($booking, 40);

        try {
            $booking->delete();
            $this->fail('the delete went through');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payments', $e->errors());
        }

        $this->assertNotNull($payment->fresh());
    }
}
