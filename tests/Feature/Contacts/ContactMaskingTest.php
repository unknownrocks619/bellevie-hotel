<?php

namespace Tests\Feature\Contacts;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Lead;
use App\Models\Room;
use App\Models\User;
use App\Support\Contact;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Emails and phone numbers are masked for staff without guests.see_contacts; search needs the full value. */
class ContactMaskingTest extends TestCase
{
    use DatabaseTransactions;

    private const EMAIL = 'fkebela.mask@pathtest.org';
    private const PHONE = '+243 970 001 234';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid('cm') . '@example.test',
            'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function lead(): Lead
    {
        return Lead::create([
            'contact_name' => 'Fanny Kebela', 'organization' => 'Path', 'email' => self::EMAIL, 'phone' => self::PHONE,
            'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm',
        ]);
    }

    private function booking(): Booking
    {
        $room = Room::query()->first() ?? Room::create([
            'room_type_id' => \App\Models\RoomType::create(['name' => 'Test type', 'slug' => uniqid('tt-'), 'is_active' => true])->id,
            'name' => 'Test room', 'description' => 'Test', 'slug' => uniqid('tr-'), 'room_number' => '901', 'price_per_night' => 100, 'is_active' => true,
        ]);
        return Booking::create([
            'room_id' => $room->id, 'guest_first_name' => 'Fanny', 'guest_last_name' => 'Kebela', 'guest_email' => self::EMAIL, 'guest_phone' => self::PHONE,
            'check_in' => today()->addDays(3), 'check_out' => today()->addDays(5), 'nights' => 2, 'adults' => 1, 'children' => 0,
            'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 200,
            'status' => 'confirmed', 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    public function test_masking_helpers(): void
    {
        $this->actingAs($this->user('staff'));
        $this->assertSame('f••••••••@pathtest.org', Contact::email(self::EMAIL));
        $this->assertSame('••••••• 234', Contact::phone(self::PHONE));
        $this->assertSame('Sent to f••••••••@pathtest.org on 2026-12-08, call ••••••• 234 · total 1,250.00',
            Contact::text('Sent to ' . self::EMAIL . ' on 2026-12-08, call ' . self::PHONE . ' · total 1,250.00'));

        $this->actingAs($this->user('staff', ['guests.see_contacts']));
        $this->assertSame(self::EMAIL, Contact::email(self::EMAIL));
        $this->actingAs($this->user('super_admin'));
        $this->assertSame(self::PHONE, Contact::phone(self::PHONE));
    }

    public function test_lead_list_and_page_are_masked_for_staff(): void
    {
        $lead = $this->lead();
        $staff = $this->user('staff', ['leads.view', 'leads.view_all', 'leads.edit']);

        $list = $this->actingAs($staff)->get(route('admin.leads.index', ['view' => 'list']))->assertOk();
        $list->assertDontSee(self::EMAIL)->assertDontSee('mailto:' . self::EMAIL, false);

        $page = $this->actingAs($staff)->get(route('admin.leads.show', $lead))->assertOk();
        $page->assertDontSee(self::EMAIL)->assertDontSee('970 001 234')->assertSee('f••••••••@pathtest.org');

        $boss = $this->user('super_admin');
        $this->actingAs($boss)->get(route('admin.leads.show', $lead))->assertOk()->assertSee(self::EMAIL);
    }

    public function test_search_finds_hidden_contacts_only_by_full_value(): void
    {
        $lead = $this->lead();
        $staff = $this->user('staff', ['leads.view', 'leads.view_all']);
        $ids = fn ($search) => $this->actingAs($staff)->get(route('admin.leads.index', ['view' => 'list', 'search' => $search]))->viewData('leads')->pluck('id');

        $this->assertTrue($ids(strtoupper(self::EMAIL))->contains($lead->id));
        $this->assertTrue($ids('970001234')->contains($lead->id));
        $this->assertTrue($ids('+243 970 001 234')->contains($lead->id));
        $this->assertFalse($ids('pathtest.org')->contains($lead->id));
        $this->assertFalse($ids('fkebela')->contains($lead->id));
        $this->assertFalse($ids('1234')->contains($lead->id));

        $seer = $this->user('staff', ['leads.view', 'leads.view_all', 'guests.see_contacts']);
        $this->assertTrue($this->actingAs($seer)->get(route('admin.leads.index', ['view' => 'list', 'search' => 'pathtest']))->viewData('leads')->pluck('id')->contains($lead->id));
    }

    public function test_bookings_list_page_calendar_and_export_are_masked(): void
    {
        $b = $this->booking();
        $staff = $this->user('staff', ['bookings.view', 'bookings.export']);

        $this->actingAs($staff)->get(route('admin.bookings.index'))->assertOk()->assertDontSee(self::EMAIL);
        $this->actingAs($staff)->get(route('admin.bookings.show', $b))->assertOk()
            ->assertDontSee(self::EMAIL)->assertDontSee('tel:', false)->assertSee('••••••• 234');
        $this->actingAs($staff)->get(route('admin.bookings.calendar', ['m' => $b->check_in->format('Y-m')]))->assertOk()
            ->assertDontSee(self::EMAIL)->assertDontSee('970 001 234');

        $csv = $this->actingAs($staff)->get(route('admin.bookings.export', ['search' => self::EMAIL]))->assertOk()->streamedContent();
        $this->assertStringContainsString($b->booking_reference, $csv);
        $this->assertStringNotContainsString(self::EMAIL, $csv);
        $this->assertStringContainsString('••••••• 234', $csv);
    }

    public function test_guest_pages_mask_and_blank_inputs_keep_the_stored_values(): void
    {
        $guest = Guest::create(['first_name' => 'Fanny', 'last_name' => 'Kebela', 'email' => self::EMAIL, 'phone' => self::PHONE, 'vip_status' => 'regular']);
        $staff = $this->user('staff', ['guests.view', 'guests.edit']);

        $this->actingAs($staff)->get(route('admin.guests.index'))->assertOk()->assertDontSee(self::EMAIL);
        $this->actingAs($staff)->get(route('admin.guests.show', $guest))->assertOk()->assertDontSee(self::EMAIL);
        $this->actingAs($staff)->get(route('admin.guests.edit', $guest))->assertOk()->assertDontSee(self::EMAIL)->assertDontSee('970 001 234');

        $this->actingAs($staff)->patch(route('admin.guests.update', $guest), [
            'first_name' => 'Fanny', 'last_name' => 'K.', 'email' => '', 'phone' => '', 'vip_status' => 'gold',
        ])->assertRedirect();
        $guest->refresh();
        $this->assertSame('K.', $guest->last_name);
        $this->assertSame(self::EMAIL, $guest->email);
        $this->assertSame(self::PHONE, $guest->phone);
    }

    public function test_lead_edit_keeps_hidden_contacts_when_left_blank(): void
    {
        $lead = $this->lead();
        $staff = $this->user('staff', ['leads.view', 'leads.view_all', 'leads.edit']);
        $this->actingAs($staff)->patch(route('admin.leads.quick-update', $lead), [
            '_section' => 'contact', 'contact_name' => 'Fanny K', 'email' => '', 'phone' => '',
        ], ['Accept' => 'application/json'])->assertOk();

        $lead->refresh();
        $this->assertSame('Fanny K', $lead->contact_name);
        $this->assertSame(self::EMAIL, $lead->email);
        $this->assertSame(self::PHONE, $lead->phone);
    }

    public function test_permission_is_listed(): void
    {
        $this->assertArrayHasKey('see_contacts', \App\Support\Permissions::EXTRAS['guests']);
    }
}
