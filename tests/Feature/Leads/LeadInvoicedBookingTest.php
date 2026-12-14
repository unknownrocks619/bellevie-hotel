<?php

namespace Tests\Feature\Leads;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadItem;
use App\Models\Proforma;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\InvoicePdf;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** A lead invoiced straight from its proforma can still get its booking: a record, with the invoice attached and the stay checked out. */
class LeadInvoicedBookingTest extends TestCase
{
    use DatabaseTransactions;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->type = RoomType::create(['name' => 'Rec type', 'slug' => uniqid('rt-'), 'is_active' => true]);
        $this->app->instance(InvoicePdf::class, new class extends InvoicePdf {
            public function __construct() {}
            public function render(Invoice $invoice): string { return '%PDF-1.4 fake'; }
            protected function push(string $bytes, Invoice $invoice): array { return ['public_id' => 'test/' . uniqid(), 'bytes' => 10]; }
            public function fetchStored(Invoice $invoice): ?string { return null; }
        });
    }

    private function admin(): User
    {
        return User::create(['name' => 'Admin ' . uniqid(), 'email' => uniqid('ib') . '@example.test', 'password' => bcrypt('password'),
            'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);
    }

    private function room(float $price = 100): Room
    {
        return Room::create(['room_type_id' => $this->type->id, 'name' => 'Rec room ' . uniqid(), 'description' => 'x', 'slug' => uniqid('r-'),
            'room_number' => (string) random_int(1000, 99999), 'price_per_night' => $price, 'capacity' => 2, 'is_active' => true]);
    }

    /** A confirmed lead for one night with a room line, a proforma, and the invoice issued from it. */
    private function invoicedLead(Room $room): Lead
    {
        $lead = Lead::create(['contact_name' => 'Asha Rai', 'email' => 'asha@example.test', 'phone' => '9800000000', 'enquiry_type' => 'rooms',
            'source' => 'phone', 'status' => 'won', 'priority' => 'warm', 'closed_at' => now(),
            'check_in' => today()->addDays(3)->toDateString(), 'check_out' => today()->addDays(4)->toDateString(), 'adults' => 2]);
        LeadItem::create(['lead_id' => $lead->id, 'category' => 'room', 'room_id' => $room->id, 'description' => $room->name, 'quantity' => 1, 'duration' => 1,
            'nights' => 1, 'unit_price' => 100, 'sort_order' => 1]);
        Proforma::create([
            'lead_id' => $lead->id, 'requirement_version' => 1, 'issue_date' => today(),
            'items' => [['category' => 'room', 'description' => $room->name, 'quantity' => 1, 'duration' => 1, 'unit_price' => 100, 'amount' => 100]],
            'subtotal' => 100, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 16, 'tax' => 16,
            'tax_label' => 'VAT', 'total' => 116, 'tax_exempt' => false,
        ]);
        $this->actingAs($this->admin())->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHas('success');

        return $lead->fresh();
    }

    public function test_an_invoiced_lead_still_offers_the_booking(): void
    {
        $lead = $this->invoicedLead($this->room());

        $this->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('Create booking')->assertSee('leadWonAsk(', false)->assertSee('"invoice":"' . $lead->invoices()->value('number') . '"', false);
    }

    public function test_the_booking_is_a_record_with_the_invoice_attached_and_the_stay_checked_out(): void
    {
        $room = $this->room();
        $lead = $this->invoicedLead($room);
        $invoice = $lead->invoices()->first();
        BookingPayment::create(['lead_id' => $lead->id, 'amount' => 116, 'paid_at' => today(), 'method' => 'cash', 'reference' => uniqid('PV-')]);

        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'won', 'create_booking' => 1])->assertOk();

        $booking = $lead->fresh()->activeBookings()->first();
        $this->assertNotNull($booking);
        $this->assertSame('checked_out', $booking->status);
        $this->assertNotNull($booking->completed_at);
        $this->assertSame($room->id, $booking->room_id);
        $this->assertTrue($booking->people()->get()->every(fn ($p) => $p->stayState() === 'out'));

        // The lead's invoice covers the booking (and so locks it), still opened from the lead
        $this->assertTrue($booking->isInvoiced());
        $this->assertSame($invoice->id, $booking->lockingInvoice()->id);
        $this->assertEqualsWithDelta(116.0, $booking->amountDue(), 0.01);
        $this->assertNull($invoice->fresh()->booking_id);
        $this->assertSame(1, Invoice::where('lead_id', $lead->id)->count());

        // The payment moved to the booking and settles it
        $this->assertSame(0, $lead->payments()->count());
        $this->assertSame(1, $booking->payments()->count());
        $this->assertSame('paid', $booking->fresh()->payment_status);

        // The booking page shows the invoice and links back to the lead, not to a booking invoice that doesn't exist
        $this->get(route('admin.bookings.show', $booking))->assertOk()->assertSee($invoice->number)
            ->assertSee(route('admin.leads.invoices.show', [$lead, $invoice]), false)->assertDontSee(route('admin.bookings.invoice.show', $booking), false);
        $this->get(route('admin.leads.show', $lead))->assertOk()->assertSee($booking->booking_reference);
    }

    public function test_it_still_checks_that_the_room_is_free(): void
    {
        $room = $this->room();
        $lead = $this->invoicedLead($room);
        Booking::create([
            'room_id' => $room->id, 'guest_first_name' => 'Other', 'guest_last_name' => 'Guest', 'guest_email' => 'other@example.test',
            'check_in' => today()->addDays(3)->toDateString(), 'check_out' => today()->addDays(4)->toDateString(), 'nights' => 1, 'adults' => 1,
            'price_per_night' => 100, 'subtotal' => 100, 'tax_amount' => 0, 'total_amount' => 100, 'status' => 'confirmed', 'payment_status' => 'pending', 'source' => 'admin',
        ]);

        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'won', 'create_booking' => 1])->assertStatus(422);
        $this->assertSame(0, $lead->fresh()->activeBookings()->count());
    }

    public function test_deleting_the_lead_invoice_unlocks_the_booking(): void
    {
        $lead = $this->invoicedLead($this->room());
        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'won', 'create_booking' => 1])->assertOk();
        $booking = $lead->fresh()->activeBookings()->first();
        $this->assertTrue($booking->isInvoiced());

        $this->delete(route('admin.leads.invoices.destroy', [$lead, $lead->invoices()->first()]))->assertRedirect();

        $this->assertFalse($booking->fresh()->isInvoiced());
        $this->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('Generate invoice');
    }

    public function test_separate_bookings_split_the_invoice_between_them_and_payments_block_that(): void
    {
        $a = $this->room();
        $b = $this->room();
        $lead = $this->invoicedLead($a);
        LeadItem::create(['lead_id' => $lead->id, 'category' => 'room', 'room_id' => $b->id, 'description' => $b->name, 'quantity' => 1, 'duration' => 1,
            'nights' => 1, 'unit_price' => 100, 'sort_order' => 2]);
        $payment = BookingPayment::create(['lead_id' => $lead->id, 'amount' => 50, 'paid_at' => today(), 'method' => 'cash', 'reference' => uniqid('PV-')]);

        // A payment can't be split over two bookings
        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'won', 'create_booking' => 1])->assertStatus(422);
        $this->assertSame(0, $lead->fresh()->activeBookings()->count());

        $payment->delete();
        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'won', 'create_booking' => 1])->assertOk();
        $bookings = $lead->fresh()->activeBookings()->get();
        $this->assertCount(2, $bookings);
        $this->assertEqualsWithDelta(116.0, (float) \DB::table('invoice_booking')->where('invoice_id', $lead->invoices()->value('id'))->sum('amount'), 0.01);
    }
}
