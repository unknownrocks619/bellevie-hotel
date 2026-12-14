<?php

namespace Tests\Feature\Bookings;

use App\Models\Booking;
use App\Models\BookingAlert;
use App\Models\BookingPerson;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Several people on one booking: own room and dates, one primary contact, one invoice for the booking. */
class BookingPeopleTest extends TestCase
{
    use DatabaseTransactions;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        $this->type = RoomType::create(['name' => 'People type', 'slug' => uniqid('pt-'), 'is_active' => true]);
    }

    private function admin(): User
    {
        return User::create(['name' => 'Boss ' . uniqid(), 'email' => uniqid('bp') . '@example.test', 'password' => bcrypt('password'), 'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);
    }

    private function room(float $price = 100, string $number = null): Room
    {
        return Room::create(['room_type_id' => $this->type->id, 'name' => 'Room ' . uniqid(), 'description' => 'x', 'slug' => uniqid('r-'),
            'room_number' => $number ?? (string) random_int(1000, 99999), 'price_per_night' => $price, 'is_active' => true]);
    }

    private function booking(Room $room, array $attrs = []): Booking
    {
        return Booking::create($attrs + [
            'room_id' => $room->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Primary', 'guest_email' => 'ana@example.test', 'guest_phone' => '+100',
            'check_in' => '2027-03-10', 'check_out' => '2027-03-13', 'nights' => 3, 'adults' => 1, 'children' => 0,
            'price_per_night' => $room->price_per_night, 'subtotal' => 3 * $room->price_per_night, 'tax_amount' => 0, 'discount_amount' => 0,
            'total_amount' => 3 * $room->price_per_night, 'status' => 'confirmed', 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    public function test_every_booking_has_a_primary_person_copied_from_its_columns(): void
    {
        $b = $this->booking($this->room(100));
        $this->assertCount(1, $b->people);
        $p = $b->people->first();
        $this->assertTrue($p->is_primary);
        $this->assertSame('Ana', $p->first_name);
        $this->assertSame(3, (int) $p->nights);
        $this->assertSame('300.00', (string) $p->subtotal);
    }

    public function test_booking_page_renders_for_one_and_for_several_people(): void
    {
        $admin = $this->admin();
        $b = $this->booking($this->room(100));
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertDontSee('Edit dates')->assertSee('data-date-tile', false);

        $r2 = $this->room(150);
        $this->actingAs($admin)->post(route('admin.bookings.people.store', $b), [
            'first_name' => 'Ben', 'last_name' => 'Second', 'email' => 'ben@example.test', 'room_id' => $r2->id, 'check_in' => '2027-03-11', 'check_out' => '2027-03-14',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertSee('Ben Second')->assertSee('Primary');
    }

    private function staff(array $permissions): User
    {
        return User::create(['name' => 'Staff ' . uniqid(), 'email' => uniqid('st') . '@example.test', 'password' => bcrypt('password'),
            'role' => 'staff', 'permissions' => $permissions, 'is_active' => true]);
    }

    /** Ana (primary, room 1, 10–13 Mar) + Ben (room 2, 11–15 Mar). */
    private function group(): array
    {
        $r1 = $this->room(100);
        $r2 = $this->room(150);
        $b = $this->booking($r1);
        $ben = app(\App\Services\BookingPeople::class)->add($b, [
            'first_name' => 'Ben', 'last_name' => 'Second', 'email' => 'ben@example.test', 'phone' => '+200',
            'room_id' => $r2->id, 'check_in' => '2027-03-11', 'check_out' => '2027-03-15',
        ]);

        return [$b->fresh(), $b->primaryPerson(), $ben, $r1, $r2];
    }

    public function test_adding_a_person_rewrites_the_booking_summary(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();

        $this->assertCount(2, $b->people);
        $this->assertSame('2027-03-10', $b->check_in->toDateString());   // earliest check-in
        $this->assertSame('2027-03-15', $b->check_out->toDateString());  // latest check-out
        $this->assertSame(7, (int) $b->nights);                          // 3 + 4
        $this->assertSame('900.00', (string) $b->subtotal);              // 3 x 100 + 4 x 150
        $this->assertSame('900.00', (string) $b->total_amount);
        $this->assertSame('Ana', $b->guest_first_name);                  // the primary contact
        $this->assertSame($r1->id, $b->room_id);
        $this->assertSame(2, (int) $b->adults);
    }

    public function test_create_form_makes_one_booking_with_several_people(): void
    {
        $r1 = $this->room(100);
        $r2 = $this->room(120);
        $this->actingAs($this->admin())->post(route('admin.bookings.store'), [
            'room_id' => $r1->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Lead', 'guest_email' => 'ana.lead@example.test', 'guest_phone' => '+1',
            'check_in' => '2027-04-01', 'check_out' => '2027-04-03', 'adults' => 1, 'status' => 'confirmed',
            'people' => [['first_name' => 'Bo', 'last_name' => 'Other', 'email' => 'bo@example.test', 'room_id' => $r2->id, 'check_in' => '2027-04-02', 'check_out' => '2027-04-06']],
        ])->assertSessionHasNoErrors();

        $b = Booking::where('guest_email', 'ana.lead@example.test')->firstOrFail();
        $this->assertCount(2, $b->people);
        $this->assertTrue($b->people->first()->is_primary);
        $this->assertSame('680.00', (string) $b->total_amount);   // 2 x 100 + 4 x 120
        $this->assertSame(0, BookingAlert::where('booking_id', $b->id)->count()); // creating isn't an amount change
        $this->assertNotNull($b->people->last()->guest_id);       // CRM guest linked by email
    }

    public function test_an_incomplete_extra_person_is_rejected(): void
    {
        $r1 = $this->room(100);
        $this->actingAs($this->admin())->post(route('admin.bookings.store'), [
            'room_id' => $r1->id, 'guest_first_name' => 'A', 'guest_last_name' => 'B', 'guest_email' => 'a.b@example.test', 'guest_phone' => '+1',
            'check_in' => '2027-04-01', 'check_out' => '2027-04-03', 'adults' => 1, 'status' => 'confirmed',
            'people' => [['first_name' => 'Cy', 'check_in' => '2027-04-02', 'check_out' => '2027-04-01']],
        ])->assertSessionHasErrors(['people.0.room_id', 'people.0.check_out']);
        $this->assertSame(0, Booking::where('guest_email', 'a.b@example.test')->count());
    }

    public function test_a_room_held_by_another_booking_cannot_be_given_to_a_person(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $other = $this->booking($r2, ['guest_email' => 'other@example.test', 'check_in' => '2027-03-20', 'check_out' => '2027-03-22', 'nights' => 2, 'subtotal' => 300, 'total_amount' => 300]);

        // Ben may move to the days after Ana's room is free, but not onto the other booking's nights.
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.dates', [$b, $ben]), ['check_in' => '2027-03-19', 'check_out' => '2027-03-21'])
            ->assertSessionHasErrors('check_in');
        $this->assertSame('2027-03-11', $ben->fresh()->check_in->toDateString());

        // Another person trying the same room on those nights is refused too.
        $this->actingAs($this->admin())->post(route('admin.bookings.people.store', $b), [
            'first_name' => 'Cy', 'room_id' => $r2->id, 'check_in' => '2027-03-21', 'check_out' => '2027-03-23',
        ])->assertSessionHasErrors('check_in');
        $this->assertCount(2, $b->fresh()->people);
    }

    public function test_people_of_one_booking_may_share_a_room(): void
    {
        [$b, $ana, $ben, $r1] = $this->group();
        $this->actingAs($this->admin())->post(route('admin.bookings.people.store', $b), [
            'first_name' => 'Cy', 'room_id' => $r1->id, 'check_in' => '2027-03-10', 'check_out' => '2027-03-13', 'price_per_night' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertCount(3, $b->fresh()->people);
        $this->assertSame('900.00', (string) $b->fresh()->total_amount); // the sharer pays nothing extra
    }

    public function test_changing_a_persons_dates_recalculates_and_tells_the_super_admin(): void
    {
        [$b, $ana, $ben] = $this->group();

        $this->actingAs($this->admin())->patch(route('admin.bookings.people.dates', [$b, $ben]), ['check_in' => '2027-03-11', 'check_out' => '2027-03-17'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $b->refresh();
        $this->assertSame(6, (int) $ben->fresh()->nights);
        $this->assertSame('2027-03-17', $b->check_out->toDateString());
        $this->assertSame('1200.00', (string) $b->total_amount);   // 300 + 6 x 150
        $alert = BookingAlert::where('booking_id', $b->id)->latest('id')->first();
        $this->assertNotNull($alert);
        $this->assertArrayHasKey('Stay — Ben Second', $alert->changes);
        $this->assertArrayHasKey('Total', $alert->changes);
    }

    public function test_dates_need_the_dates_permission_and_a_valid_range(): void
    {
        [$b, $ana, $ben] = $this->group();

        $this->actingAs($this->staff(['bookings.view', 'bookings.edit']))
            ->patch(route('admin.bookings.people.dates', [$b, $ben]), ['check_in' => '2027-03-11', 'check_out' => '2027-03-12'])->assertForbidden();
        $this->actingAs($this->staff(['bookings.view', 'bookings.dates']))
            ->patch(route('admin.bookings.people.dates', [$b, $ben]), ['check_in' => '2027-03-11', 'check_out' => '2027-03-12'])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) $ben->fresh()->nights);

        $this->actingAs($this->admin())->patch(route('admin.bookings.people.dates', [$b, $ben]), ['check_in' => '2027-03-11', 'check_out' => '2027-03-10'])
            ->assertSessionHasErrors('check_out');   // check-out can't be before the (unchanged) check-in
    }

    public function test_moving_check_in_past_check_out_keeps_the_length_of_the_stay(): void
    {
        [$b, $ana, $ben] = $this->group();
        $ben->update(['check_in' => '2027-03-10', 'check_out' => '2027-03-15']);   // 5 nights
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.dates', [$b, $ben]), ['check_in' => '2027-04-20', 'check_out' => '2027-03-15'])->assertSessionHasNoErrors();
        $ben->refresh();
        $this->assertSame('2027-04-20', $ben->check_in->toDateString());
        $this->assertSame('2027-04-25', $ben->check_out->toDateString());
        $this->assertSame(5, (int) $ben->nights);
    }

    public function test_moving_a_stay_without_changing_the_amount_raises_no_alert_but_a_new_length_does(): void
    {
        [$b, $ana, $ben] = $this->group();
        $ben->update(['check_in' => '2027-03-10', 'check_out' => '2027-03-15']);
        $b->refresh()->syncFromPeople();   // bring the booking's totals in line with the 5-night stay first
        BookingAlert::where('booking_id', $b->id)->delete();
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.dates', [$b, $ben]), ['check_in' => '2027-05-01', 'check_out' => '2027-05-06'])->assertSessionHasNoErrors();   // same 5 nights
        $this->assertSame(0, BookingAlert::where('booking_id', $b->id)->count());
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.dates', [$b, $ben->fresh()]), ['check_in' => '2027-05-01', 'check_out' => '2027-05-09'])->assertSessionHasNoErrors();   // 8 nights
        $this->assertSame(1, BookingAlert::where('booking_id', $b->id)->count());
    }

    public function test_a_person_of_another_booking_cannot_be_reached_through_this_one(): void
    {
        [$b, $ana, $ben] = $this->group();
        $other = $this->booking($this->room(80), ['guest_email' => 'x@example.test']);
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.dates', [$other, $ben]), ['check_in' => '2027-05-01', 'check_out' => '2027-05-03'])->assertNotFound();
    }

    public function test_changing_a_persons_room_checks_availability_reprices_and_alerts(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $r3 = $this->room(200);
        $busy = $this->room(90);
        $this->booking($busy, ['guest_email' => 'busy@example.test', 'check_in' => '2027-03-12', 'check_out' => '2027-03-14', 'nights' => 2, 'subtotal' => 180, 'total_amount' => 180]);

        $this->actingAs($this->admin())->patch(route('admin.bookings.people.room', [$b, $ben]), ['room_id' => $busy->id])->assertSessionHasErrors('room_id');
        $this->assertSame($r2->id, $ben->fresh()->room_id);

        $this->actingAs($this->admin())->patch(route('admin.bookings.people.room', [$b, $ben]), ['room_id' => $r3->id])->assertSessionHasNoErrors()->assertSessionHas('success');
        $ben->refresh();
        $this->assertSame($r3->id, $ben->room_id);
        $this->assertSame('200.00', (string) $ben->price_per_night);      // the new room's price
        $this->assertSame('800.00', (string) $ben->subtotal);             // 4 nights
        $this->assertSame('1100.00', (string) $b->fresh()->total_amount); // 300 + 800
        $alert = BookingAlert::where('booking_id', $b->id)->latest('id')->first();
        $this->assertArrayHasKey('Room — Ben Second', $alert->changes);

        // A typed rate wins over the room's list price.
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.room', [$b, $ben]), ['room_id' => $r2->id, 'price_per_night' => 140]);
        $this->assertSame('140.00', (string) $ben->fresh()->price_per_night);
    }

    public function test_changing_a_room_needs_its_own_permission(): void
    {
        [$b, $ana, $ben] = $this->group();
        $r3 = $this->room(200);
        $this->actingAs($this->staff(['bookings.view', 'bookings.edit', 'bookings.dates']))->patch(route('admin.bookings.people.room', [$b, $ben]), ['room_id' => $r3->id])->assertForbidden();
        $this->actingAs($this->staff(['bookings.view', 'bookings.room']))->patch(route('admin.bookings.people.room', [$b, $ben]), ['room_id' => $r3->id])->assertSessionHasNoErrors();
        $this->assertSame($r3->id, $ben->fresh()->room_id);
    }

    public function test_make_primary_moves_the_booking_contact_and_removal_rules(): void
    {
        [$b, $ana, $ben] = $this->group();
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('admin.bookings.people.destroy', [$b, $ana]))->assertSessionHasErrors('person'); // the primary can't go
        $this->actingAs($admin)->patch(route('admin.bookings.people.primary', [$b, $ben]))->assertSessionHas('success');
        $b->refresh();
        $this->assertSame('Ben', $b->guest_first_name);
        $this->assertSame('ben@example.test', $b->guest_email);
        $this->assertSame($ben->room_id, $b->room_id);
        $this->assertTrue($ben->fresh()->is_primary);
        $this->assertFalse($ana->fresh()->is_primary);

        $this->actingAs($admin)->delete(route('admin.bookings.people.destroy', [$b, $ana]))->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertCount(1, $b->people);
        $this->assertSame('600.00', (string) $b->total_amount);
        $this->actingAs($admin)->delete(route('admin.bookings.people.destroy', [$b, $ben]))->assertSessionHasErrors('person'); // last one
    }

    public function test_a_person_without_an_email_cannot_become_primary(): void
    {
        [$b, $ana, $ben] = $this->group();
        $cy = app(\App\Services\BookingPeople::class)->add($b, ['first_name' => 'Cy', 'room_id' => $this->room(50)->id, 'check_in' => '2027-03-10', 'check_out' => '2027-03-11']);
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.primary', [$b, $cy]))->assertSessionHas('error');
        $this->assertTrue($ana->fresh()->is_primary);
    }

    public function test_editing_the_primary_contact_updates_the_booking_columns(): void
    {
        [$b, $ana] = $this->group();
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.update', [$b, $ana]), ['first_name' => 'Anna', 'last_name' => 'Lead', 'email' => 'anna@example.test', 'phone' => '+9', 'adults' => 2, 'children' => 1])
            ->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame('Anna', $b->guest_first_name);
        $this->assertSame('anna@example.test', $b->guest_email);
        $this->assertSame(3, (int) $b->adults);   // Anna's 2 + Ben's 1
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.update', [$b, $ana]), ['first_name' => 'Anna', 'email' => ''])->assertSessionHasErrors('email'); // the primary needs one
    }

    public function test_one_invoice_covers_every_person_and_locks_the_booking(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $admin = $this->admin();
        $b->update(['status' => 'checked_out']);

        $draft = \App\Models\Invoice::draftFor($b->fresh());
        $this->assertCount(2, $draft['lines']);
        $this->assertSame([3.0, 4.0], array_column($draft['lines'], 'duration'));

        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0])->assertSessionHas('success');
        $this->assertSame(1, \App\Models\Invoice::where('booking_id', $b->id)->count());
        $inv = \App\Models\Invoice::where('booking_id', $b->id)->first();
        $this->assertCount(2, $inv->items);
        $this->assertSame('900.00', (string) $inv->total);
        $this->assertCount(2, $inv->booking_snapshot['people']);

        $this->actingAs($admin)->get(route('admin.bookings.invoice.show', $b))->assertOk()->assertSee('Ben Second')->assertSee($r2->name)->assertSee('in total');

        // Invoiced: nothing about the people can change.
        $this->actingAs($admin)->patch(route('admin.bookings.people.dates', [$b, $ben]), ['check_in' => '2027-03-11', 'check_out' => '2027-03-12'])->assertSessionHasErrors('invoice');
        $this->actingAs($admin)->patch(route('admin.bookings.people.room', [$b, $ben]), ['room_id' => $r1->id])->assertSessionHasErrors('invoice');
        $this->actingAs($admin)->post(route('admin.bookings.people.store', $b), ['first_name' => 'Di', 'room_id' => $r1->id, 'check_in' => '2027-06-01', 'check_out' => '2027-06-02'])->assertSessionHasErrors('invoice');
        $this->actingAs($admin)->patch(route('admin.bookings.people.primary', [$b, $ben]))->assertSessionHasErrors('invoice');
        $this->actingAs($admin)->delete(route('admin.bookings.people.destroy', [$b, $ben]))->assertSessionHasErrors('invoice');
        $this->assertCount(2, $b->fresh()->people);
    }

    public function test_the_invoice_pdf_renders_with_one_line_per_person(): void
    {
        [$b] = $this->group();
        $b->update(['status' => 'checked_out']);
        $this->actingAs($this->admin())->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0]);
        $inv = \App\Models\Invoice::where('booking_id', $b->id)->firstOrFail();
        $pdf = (new \App\Services\InvoicePdf())->render($inv);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(1500, strlen($pdf));
    }

    public function test_the_invoice_is_made_out_to_the_company_when_there_is_one(): void
    {
        [$b] = $this->group();
        $co = \App\Models\Company::create(['name' => 'Acme Mining', 'legal_name' => 'Acme Mining SARL', 'tax_number' => 'A123', 'invoice_type' => 'individual', 'is_active' => true]);
        $b->update(['status' => 'checked_out', 'company_id' => $co->id]);
        $this->actingAs($this->admin())->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0]);
        $this->actingAs($this->admin())->get(route('admin.bookings.invoice.show', $b))->assertOk()->assertSee('Acme Mining SARL')->assertSee('Attn: Ana Primary');
    }

    public function test_a_collated_invoice_line_covers_the_whole_booking(): void
    {
        [$b] = $this->group();
        $co = \App\Models\Company::create(['name' => 'Beta Co', 'invoice_type' => 'collate', 'collate_day' => 5, 'is_active' => true]);
        $b->update(['status' => 'checked_out', 'company_id' => $co->id]);
        $p = app(\App\Services\CollatedInvoice::class)->preview($co, \Illuminate\Support\Carbon::parse('2027-03-01'), \Illuminate\Support\Carbon::parse('2027-03-31'), 'A');
        $this->assertCount(1, $p['lines']);
        $this->assertSame(990.0, $p['totals']['total']); // 900 + the default 10% tax
        $this->assertSame(7.0, $p['lines'][0]['duration']);
    }

    public function test_calendar_list_and_booking_pages_render_with_several_people(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.bookings.calendar', ['m' => '2027-03']))->assertOk()->assertSee('Ben Second')->assertSee('Ana Primary');
        $this->actingAs($admin)->get(route('admin.bookings.calendar', ['m' => '2027-03', 'mode' => 'month']))->assertOk()->assertSee('Ben Second');
        $this->actingAs($admin)->get(route('admin.bookings.index'))->assertOk()->assertSee($b->booking_reference);
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertSee('Ben Second')->assertSee('Make primary')->assertSee('Add person');
        $this->actingAs($admin)->get(route('admin.bookings.create'))->assertOk()->assertSee('Other people on this booking');
    }

    public function test_list_search_and_room_filter_find_the_other_people(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.bookings.index', ['search' => 'Second']))->assertOk()->assertSee($b->booking_reference);
        $this->actingAs($admin)->get(route('admin.bookings.index', ['room' => $r2->id]))->assertOk()->assertSee($b->booking_reference);
    }

    public function test_csv_lists_every_room(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $csv = $this->actingAs($this->admin())->get(route('admin.bookings.export'))->streamedContent();
        $this->assertStringContainsString($r1->name . ', ' . $r2->name, $csv);
    }

    public function test_old_single_booking_routes_still_work_for_one_person_and_refuse_several(): void
    {
        $admin = $this->admin();
        $b = $this->booking($this->room(100));
        $this->actingAs($admin)->patch(route('admin.bookings.dates', $b), ['check_in' => '2027-03-10', 'check_out' => '2027-03-14'])->assertSessionHas('success');
        $b->refresh();
        $this->assertSame(4, (int) $b->nights);
        $this->assertSame(4, (int) $b->people->first()->nights);
        $this->assertSame('400.00', (string) $b->total_amount);
        $this->actingAs($admin)->patch(route('admin.bookings.price', $b), ['price_per_night' => 50])->assertSessionHas('success');
        $this->assertSame('200.00', (string) $b->fresh()->total_amount);
        $this->assertSame('50.00', (string) $b->people->first()->fresh()->price_per_night);

        [$g] = $this->group();
        $this->actingAs($admin)->patch(route('admin.bookings.dates', $g), ['check_in' => '2027-03-10', 'check_out' => '2027-03-14'])->assertSessionHas('error');
        $this->actingAs($admin)->patch(route('admin.bookings.price', $g), ['price_per_night' => 50])->assertSessionHas('error');
    }

    public function test_columns_set_directly_on_a_single_person_booking_reach_the_person(): void
    {
        $b = $this->booking($this->room(100));
        $r2 = $this->room(70);
        $b->update(['room_id' => $r2->id, 'guest_first_name' => 'Zed', 'check_out' => '2027-03-12', 'nights' => 2, 'subtotal' => 140, 'total_amount' => 140]);
        $p = $b->people()->first();
        $this->assertSame($r2->id, $p->room_id);
        $this->assertSame('Zed', $p->first_name);
        $this->assertSame(2, (int) $p->nights);
    }

    public function test_availability_helpers_see_every_persons_room(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $this->assertFalse($r2->isAvailable('2027-03-12', '2027-03-13'));
        $this->assertTrue($r2->isAvailable('2027-03-20', '2027-03-22'));
        $this->assertSame([$b->id], Booking::overlapping('2027-03-12', '2027-03-13', [$r2->id])->pluck('id')->all());
        $this->assertSame([], Booking::overlapping('2027-03-10', '2027-03-11', [$r2->id])->pluck('id')->all()); // Ben arrives on the 11th
    }

    public function test_email_room_name_lists_every_room(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $data = \App\Models\EmailTemplate::dataForBooking($b->fresh());
        $this->assertSame($r1->name . ', ' . $r2->name, $data['room_name']);
    }

    public function test_amount_alerts_name_the_people_changes(): void
    {
        [$b, $ana, $ben] = $this->group();
        $this->actingAs($this->admin())->patch(route('admin.bookings.people.price', [$b, $ben]), ['price_per_night' => 100])->assertSessionHasNoErrors();
        $alert = BookingAlert::where('booking_id', $b->id)->latest('id')->first();
        $this->assertArrayHasKey('Rate — Ben Second', $alert->changes);
    }

    public function test_a_lead_booking_cannot_take_a_room_a_person_holds(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $clash = \App\Models\BookingPerson::clashing('2027-03-12', '2027-03-13', [$r2->id])->with('booking')->get();
        $this->assertCount(1, $clash);
        $this->assertSame($b->booking_reference, $clash->first()->booking->booking_reference);
        $this->assertCount(0, \App\Models\BookingPerson::clashing('2027-03-12', '2027-03-13', [$r2->id], $b->id)->get()); // its own booking is ignored
    }

    // ---- Check-in / check-out per person or all at once ----

    public function test_checking_in_one_person_makes_the_booking_checked_in(): void
    {
        [$b, $ana, $ben] = $this->group();
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.bookings.people.check-in', [$b, $ben]))->assertSessionHas('success');
        $this->assertSame('checked_in', $b->fresh()->status);
        $this->assertSame('in', $ben->fresh()->stayState());
        $this->assertSame($admin->id, $ben->fresh()->checked_in_by);
        $this->assertSame('waiting', $ana->fresh()->stayState());   // Ana is still not arrived

        $this->actingAs($admin)->patch(route('admin.bookings.people.check-in', [$b, $ben]))->assertSessionHasErrors('person'); // twice
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertSee('Not arrived')->assertSee('In house')->assertSee('1 of 2');
    }

    public function test_the_stay_completes_only_when_everyone_is_checked_out(): void
    {
        [$b, $ana, $ben] = $this->group();
        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.bookings.check-in-all', $b))->assertSessionHas('success');
        $this->assertSame('checked_in', $b->fresh()->status);
        $this->assertSame(2, $b->people()->whereNotNull('checked_in_at')->count());

        $this->actingAs($admin)->patch(route('admin.bookings.people.check-out', [$b, $ana]))->assertSessionHas('success')->assertSessionMissing('open_complete_modal');
        $b->refresh();
        $this->assertSame('checked_in', $b->status);          // Ben is still in house
        $this->assertNull($b->completed_at);

        $this->actingAs($admin)->patch(route('admin.bookings.people.check-out', [$b, $ben]))->assertSessionHas('open_complete_modal');
        $b->refresh();
        $this->assertSame('checked_out', $b->status);
        $this->assertNotNull($b->completed_at);
        $this->assertSame(1, (int) \App\Models\Guest::where('email', $ben->email)->value('total_stays'));   // guest stats recounted (Ben is a CRM guest too)
    }

    public function test_check_out_all_closes_the_stay_and_checks_in_people_who_never_arrived(): void
    {
        [$b, $ana, $ben] = $this->group();
        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.bookings.people.check-in', [$b, $ana]));
        $this->actingAs($admin)->patch(route('admin.bookings.check-out-all', $b))->assertSessionHas('open_complete_modal');
        $b->refresh();
        $this->assertSame('checked_out', $b->status);
        $this->assertSame(2, $b->people()->whereNotNull('checked_out_at')->count());
        $this->assertNotNull($ben->fresh()->checked_in_at);
        $this->actingAs($admin)->patch(route('admin.bookings.check-out-all', $b))->assertSessionHasErrors('person');
    }

    public function test_a_person_must_be_checked_in_before_checking_out_and_the_booking_must_be_confirmed(): void
    {
        [$b, $ana, $ben] = $this->group();
        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.bookings.people.check-out', [$b, $ben]))->assertSessionHasErrors('person');
        $b->update(['status' => 'pending']);
        $this->actingAs($admin)->patch(route('admin.bookings.people.check-in', [$b, $ben]))->assertSessionHasErrors('person');
        $b->update(['status' => 'cancelled']);
        $this->actingAs($admin)->patch(route('admin.bookings.check-in-all', $b))->assertSessionHasErrors('person');
    }

    public function test_the_status_bar_still_moves_everyone_and_back(): void
    {
        [$b, $ana, $ben] = $this->group();
        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.bookings.status', $b), ['status' => 'checked_in']);
        $this->assertSame(2, $b->people()->whereNotNull('checked_in_at')->count());

        $this->actingAs($admin)->patch(route('admin.bookings.status', $b), ['status' => 'checked_out']);
        $this->assertSame(2, $b->people()->whereNotNull('checked_out_at')->count());
        $this->assertNotNull($b->fresh()->completed_at);

        $this->actingAs($admin)->patch(route('admin.bookings.status', $b), ['status' => 'checked_in']);   // reopened: still in house
        $this->assertSame(0, $b->people()->whereNotNull('checked_out_at')->count());
        $this->assertNull($b->fresh()->completed_at);

        $this->actingAs($admin)->patch(route('admin.bookings.status', $b), ['status' => 'confirmed']);   // moved back
        $this->assertSame(0, $b->people()->whereNotNull('checked_in_at')->count());
    }

    public function test_check_in_needs_the_booking_edit_permission_and_stops_when_invoiced(): void
    {
        [$b, $ana, $ben] = $this->group();
        $this->actingAs($this->staff(['bookings.view']))->patch(route('admin.bookings.people.check-in', [$b, $ben]))->assertForbidden();
        $this->actingAs($this->staff(['bookings.view', 'bookings.edit']))->patch(route('admin.bookings.people.check-in', [$b, $ben]))->assertSessionHasNoErrors();

        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.bookings.check-out-all', $b));
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0])->assertSessionHas('success');
        $this->actingAs($admin)->patch(route('admin.bookings.people.check-in', [$b, $ana]))->assertSessionHasErrors('invoice');
    }

    public function test_an_invoice_needs_the_whole_booking_checked_out(): void
    {
        [$b, $ana, $ben] = $this->group();
        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.bookings.check-in-all', $b));
        $this->actingAs($admin)->patch(route('admin.bookings.people.check-out', [$b, $ana]));
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0])->assertSessionHas('error');
        $this->assertSame(0, \App\Models\Invoice::where('booking_id', $b->id)->count());
    }

    public function test_a_booking_created_as_checked_in_has_everyone_in_house(): void
    {
        $r1 = $this->room(100);
        $r2 = $this->room(100);
        $this->actingAs($this->admin())->post(route('admin.bookings.store'), [
            'room_id' => $r1->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Walk', 'guest_email' => 'walk@example.test', 'guest_phone' => '+1',
            'check_in' => '2027-04-01', 'check_out' => '2027-04-03', 'adults' => 1, 'status' => 'checked_in',
            'people' => [['first_name' => 'Bo', 'room_id' => $r2->id, 'check_in' => '2027-04-01', 'check_out' => '2027-04-03']],
        ])->assertSessionHasNoErrors();
        $b = Booking::where('guest_email', 'walk@example.test')->firstOrFail();
        $this->assertSame(2, $b->people()->whereNotNull('checked_in_at')->count());
    }

    // ---- Inline stay editor (pencil on the Payment card) ----

    public function test_the_inline_editor_saves_room_dates_and_rate_together(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $r3 = $this->room(200);
        $admin = $this->admin();
        \App\Models\BookingAlert::query()->delete();

        $this->actingAs($admin)->patchJson(route('admin.bookings.people.stay', [$b, $ben]), [
            'room_id' => $r3->id, 'check_in' => '2027-03-11', 'check_out' => '2027-03-13', 'price_per_night' => 175,
        ])->assertOk()->assertJson(['ok' => true]);

        $ben->refresh();
        $this->assertSame($r3->id, $ben->room_id);
        $this->assertSame('2027-03-13', $ben->check_out->toDateString());
        $this->assertSame(2, (int) $ben->nights);
        $this->assertSame('350.00', (string) $ben->subtotal);              // 2 x 175, the typed rate wins over the room's 200
        $this->assertSame('650.00', (string) $b->fresh()->subtotal);        // Ana 3 x 100 + Ben 350
        $this->assertSame(1, \App\Models\BookingAlert::where('booking_id', $b->id)->count());   // one alert for the whole change
    }

    public function test_the_inline_editor_refuses_a_room_that_is_taken_and_shows_the_error_as_json(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $other = $this->booking($r2, ['guest_email' => 'other@example.test', 'guest_first_name' => 'Other', 'check_in' => '2027-04-01', 'check_out' => '2027-04-05', 'nights' => 4, 'subtotal' => 600, 'total_amount' => 600]);
        $this->actingAs($this->admin())->patchJson(route('admin.bookings.people.stay', [$b, $ben]), [
            'room_id' => $r2->id, 'check_in' => '2027-04-02', 'check_out' => '2027-04-04', 'price_per_night' => 150,
        ])->assertStatus(422)->assertJsonValidationErrors('check_in');
        $this->assertSame('2027-03-15', $ben->fresh()->check_out->toDateString());   // nothing changed
    }

    public function test_the_inline_editor_checks_each_permission_and_the_invoice_lock(): void
    {
        [$b, $ana, $ben, $r1, $r2] = $this->group();
        $r3 = $this->room(200);
        $payload = ['room_id' => $ben->room_id, 'check_in' => '2027-03-11', 'check_out' => '2027-03-15', 'price_per_night' => 150];

        $viewer = $this->staff(['bookings.view']);
        $this->actingAs($viewer)->patchJson(route('admin.bookings.people.stay', [$b, $ben]), $payload)->assertOk();   // nothing changed
        $this->actingAs($viewer)->patchJson(route('admin.bookings.people.stay', [$b, $ben]), ['price_per_night' => 99] + $payload)->assertStatus(422)->assertJsonValidationErrors('price_per_night');
        $this->actingAs($viewer)->patchJson(route('admin.bookings.people.stay', [$b, $ben]), ['check_out' => '2027-03-14'] + $payload)->assertStatus(422)->assertJsonValidationErrors('check_in');
        $this->actingAs($viewer)->patchJson(route('admin.bookings.people.stay', [$b, $ben]), ['room_id' => $r3->id] + $payload)->assertStatus(422)->assertJsonValidationErrors('room_id');

        $dates = $this->staff(['bookings.view', 'bookings.dates']);
        $this->actingAs($dates)->patchJson(route('admin.bookings.people.stay', [$b, $ben]), ['check_out' => '2027-03-14'] + $payload)->assertOk();
        $this->assertSame('2027-03-14', $ben->fresh()->check_out->toDateString());

        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.bookings.check-out-all', $b));
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0])->assertSessionHas('success');
        $this->actingAs($admin)->patchJson(route('admin.bookings.people.stay', [$b, $ben]), ['price_per_night' => 1] + $payload)->assertStatus(422)->assertJsonValidationErrors('invoice');
    }

    public function test_a_single_person_booking_edits_its_stay_inline_too_and_the_page_shows_a_pencil(): void
    {
        $r1 = $this->room(100);
        $b = $this->booking($r1);
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertSee('data-stay-edit', false)->assertSee('bk-pencil', false)->assertDontSee('Change price');
        $this->actingAs($admin)->patchJson(route('admin.bookings.people.stay', [$b, $b->primaryPerson()]), [
            'room_id' => $r1->id, 'check_in' => '2027-03-10', 'check_out' => '2027-03-12', 'price_per_night' => 120,
        ])->assertOk();
        $b->refresh();
        $this->assertSame('240.00', (string) $b->subtotal);
        $this->assertSame(2, (int) $b->nights);
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertDontSee('editRateModal', false)->assertDontSee('changeRoomModal', false);
    }

    // ---- Email to one person, and a super admin's own Cc ----

    public function test_the_guest_card_has_an_email_icon_for_each_person_with_an_address(): void
    {
        [$b, $ana, $ben] = $this->group();
        $cy = app(\App\Services\BookingPeople::class)->add($b, ['first_name' => 'Cy', 'last_name' => 'NoMail', 'room_id' => $this->room(90)->id, 'check_in' => '2027-03-11', 'check_out' => '2027-03-12']);
        $html = $this->actingAs($this->admin())->get(route('admin.bookings.show', $b))->assertOk()->getContent();
        $this->assertStringContainsString('aria-label="Email Ben Second"', $html);
        $this->assertStringContainsString('aria-label="Email Ana Primary"', $html);
        $this->assertStringNotContainsString('aria-label="Email Cy NoMail"', $html);   // no address, no icon

        $viewer = $this->staff(['bookings.view']);
        $this->actingAs($viewer)->get(route('admin.bookings.show', $b))->assertOk()->assertDontSee('data-person-email="', false);
    }

    public function test_the_composer_is_addressed_to_the_chosen_person_and_greets_them(): void
    {
        [$b, $ana, $ben] = $this->group();
        \App\Models\EmailTemplate::updateOrCreate(['key' => 'booking_confirmation'], ['name' => 'Booking confirmation', 'subject' => 'Confirmed [booking_reference]', 'body' => 'Dear [first_name], welcome.']);
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.bookings.email-composer', [$b, 'person' => $ben->id]))
            ->assertOk()->assertSee('ben@example.test')->assertSee('name="person_id" value="' . $ben->id . '"', false)->assertSee('Dear Ben, welcome.', false);
        $this->actingAs($admin)->get(route('admin.bookings.email-composer', $b))->assertOk()->assertSee('ana@example.test')->assertDontSee('name="person_id"', false);

        $other = $this->booking($this->room(80), ['guest_email' => 'z@example.test']);
        $this->actingAs($admin)->get(route('admin.bookings.email-composer', [$b, 'person' => $other->primaryPerson()->id]))->assertNotFound();   // not on this booking
        $this->actingAs($this->staff(['bookings.view']))->get(route('admin.bookings.email-composer', [$b, 'person' => $ben->id]))->assertForbidden();
    }

    public function test_an_email_to_a_person_goes_to_their_stored_address_and_is_recorded(): void
    {
        [$b, $ana, $ben] = $this->group();
        $staff = $this->staff(['bookings.view', 'bookings.edit']);   // can't see contact details
        $this->actingAs($staff)->post(route('admin.bookings.send-confirmation-email', $b), [
            'subject' => 'Hello Ben', 'body' => 'Dear Ben', 'person_id' => $ben->id, 'to' => 'evil@example.test',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        Mail::assertSent(\App\Mail\BookingConfirmationMail::class, fn ($m) => $m->hasTo('ben@example.test') && !$m->hasTo('evil@example.test') && !$m->hasTo('ana@example.test'));
        $row = $b->emails()->latest('id')->first();
        $this->assertSame('ben@example.test', $row->to_address);
        $this->assertSame($staff->id, $row->user_id);

        $noMail = $b->people()->create(['first_name' => 'Cy', 'last_name' => 'X', 'room_id' => $this->room(70)->id, 'check_in' => '2027-03-11', 'check_out' => '2027-03-12', 'adults' => 1, 'children' => 0, 'price_per_night' => 70]);
        $this->actingAs($staff)->post(route('admin.bookings.send-confirmation-email', $b), ['subject' => 's', 'body' => 'b', 'person_id' => $noMail->id])->assertSessionHasErrors('person');
    }

    public function test_only_a_super_admin_can_change_the_cc_in_the_composer(): void
    {
        [$b, $ana, $ben] = $this->group();
        \App\Models\Setting::set('mail_cc_all', 'system@example.test');
        $admin = $this->admin();

        // the composer: editable (prefilled with the system Cc) for a super admin, read-only for staff
        $this->actingAs($admin)->get(route('admin.bookings.email-composer', $b))->assertSee('name="cc"', false)->assertSee('system@example.test');
        $staff = $this->staff(['bookings.view', 'bookings.edit']);
        $this->actingAs($staff)->get(route('admin.bookings.email-composer', $b))->assertDontSee('name="cc"', false);

        // super admin: their own list replaces the system one
        $this->actingAs($admin)->post(route('admin.bookings.send-confirmation-email', $b), ['subject' => 's', 'body' => 'b', 'person_id' => $ben->id, 'cc' => 'one@example.test; two@example.test, not-an-email'])->assertSessionHasNoErrors();
        $row = $b->emails()->latest('id')->first();
        $this->assertSame('one@example.test, two@example.test', $row->cc);
        Mail::assertSent(\App\Mail\BookingConfirmationMail::class, fn ($m) => $m->hasCc('one@example.test') && $m->hasCc('two@example.test') && !$m->hasCc('system@example.test'));

        // blank = no Cc at all, even though the system has one
        $this->actingAs($admin)->post(route('admin.bookings.send-confirmation-email', $b), ['subject' => 's2', 'body' => 'b', 'cc' => ''])->assertSessionHasNoErrors();
        $this->assertNull($b->emails()->latest('id')->first()->cc);

        // staff can't: a posted cc is ignored and the system Cc is used
        $this->actingAs($staff)->post(route('admin.bookings.send-confirmation-email', $b), ['subject' => 's3', 'body' => 'b', 'cc' => 'sneaky@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('system@example.test', $b->emails()->latest('id')->first()->cc);
    }
}
