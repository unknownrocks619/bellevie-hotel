<?php

namespace Tests\Feature\Bookings;

use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** What the public booking form saves: a room price that already includes the tax is the total. */
class WebsiteBookingTaxTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        Setting::set('tax_rate', '16');
        Setting::set('recaptcha_enabled', '0');
    }

    private function room(bool $includesTax): Room
    {
        $type = RoomType::create(['name' => 'Tax type ' . uniqid(), 'slug' => uniqid('tx-'), 'is_active' => true]);

        return Room::create([
            'room_type_id' => $type->id, 'name' => 'Room ' . uniqid(), 'description' => 'x', 'slug' => uniqid('r-'),
            'room_number' => (string) random_int(1000, 99999), 'price_per_night' => 100, 'is_active' => true,
            'price_includes_vat' => $includesTax,
        ]);
    }

    private function bookOnWebsite(Room $room): Booking
    {
        // email:dns needs a domain with real mail records; nothing is sent (Mail::fake).
        $this->post(route('booking.store'), [
            'room_id' => $room->id, 'check_in' => today()->addDays(30)->toDateString(), 'check_out' => today()->addDays(33)->toDateString(),
            'adults' => 1, 'children' => 0, 'guest_first_name' => 'Asha', 'guest_last_name' => 'Rai',
            'guest_email' => 'bellevie.test.' . uniqid() . '@gmail.com',
        ])->assertSessionHasNoErrors();

        return Booking::where('room_id', $room->id)->firstOrFail();
    }

    public function test_a_room_price_that_includes_tax_is_not_taxed_again(): void
    {
        $booking = $this->bookOnWebsite($this->room(includesTax: true));

        $this->assertEquals(300, (float) $booking->subtotal);
        $this->assertEquals(0, (float) $booking->tax_amount);
        $this->assertEquals(300, (float) $booking->total_amount);

        // The invoice takes the tax out of the price instead of adding it on top.
        $draft = Invoice::draftFor($booking);
        $this->assertTrue($draft['lines'][0]['vat_inclusive']);
        $this->assertEquals(16, $draft['tax_rate']);
    }

    public function test_tax_is_still_added_for_a_room_price_without_tax(): void
    {
        $booking = $this->bookOnWebsite($this->room(includesTax: false));

        $this->assertEquals(300, (float) $booking->subtotal);
        $this->assertEquals(48, (float) $booking->tax_amount);
        $this->assertEquals(348, (float) $booking->total_amount);
    }
}
