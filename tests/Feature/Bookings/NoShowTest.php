<?php

namespace Tests\Feature\Bookings;

use App\Models\Booking;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** No-show dialog (reason + apology email), cancel permission, no-show reasons in Settings, revenue figure. */
class NoShowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        Setting::set('no_show_reasons', json_encode(['Guest did not arrive', 'Booked elsewhere']), 'bookings');
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid('ns') . '@example.test',
            'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function booking(array $attrs = []): Booking
    {
        $room = Room::query()->first() ?? Room::create([
            'room_type_id' => \App\Models\RoomType::create(['name' => 'Test type', 'slug' => uniqid('tt-'), 'is_active' => true])->id,
            'name' => 'Test room', 'description' => 'Test', 'slug' => uniqid('tr-'), 'room_number' => '901', 'price_per_night' => 100, 'is_active' => true,
        ]);
        return Booking::create($attrs + [
            'room_id' => $room->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Test', 'guest_email' => 'ana@example.test',
            'check_in' => today()->subDay(), 'check_out' => today()->addDay(), 'nights' => 2, 'adults' => 1, 'children' => 0,
            'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 200,
            'status' => 'confirmed', 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    public function test_no_show_with_reason_sends_and_records_the_apology(): void
    {
        $staff = $this->user('staff', ['bookings.view', 'bookings.edit']);
        $b = $this->booking();

        $this->actingAs($staff)->post(route('admin.bookings.no-show', $b), [
            'reason' => 'Booked elsewhere', 'send_email' => '1', 'subject' => 'We missed you', 'body' => 'Dear Ana, sorry we missed you.',
        ])->assertRedirect()->assertSessionHas('success');

        $b->refresh();
        $this->assertSame('no_show', $b->status);
        $this->assertSame('Booked elsewhere', $b->no_show_reason);
        $this->assertSame($staff->id, $b->no_show_by);
        $email = $b->emails()->first();
        $this->assertNotNull($email);
        $this->assertSame('no_show', $email->kind);
        $this->assertSame($staff->id, $email->user_id);
        $this->assertStringContainsString('sorry we missed you', $email->html);
        $this->assertStringContainsString('WE MISSED YOU', $email->html);
    }

    public function test_no_show_without_email_and_other_reason(): void
    {
        $b = $this->booking();
        $this->actingAs($this->user('super_admin'))->post(route('admin.bookings.no-show', $b), [
            'reason' => '__other', 'reason_other' => 'Flight cancelled', 'send_email' => '0',
        ])->assertSessionHas('success');

        $this->assertSame('Flight cancelled', $b->fresh()->no_show_reason);
        $this->assertSame(0, $b->emails()->count());
    }

    public function test_no_show_is_available_from_any_status_including_checked_out(): void
    {
        $b = $this->booking(['status' => 'checked_out', 'completed_at' => now()]);
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertSee('id="noShowModal"', false);
        $this->actingAs($admin)->post(route('admin.bookings.no-show', $b), ['reason' => 'Booked elsewhere', 'send_email' => '0'])->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame('no_show', $b->status);
        $this->assertNull($b->completed_at);
    }

    public function test_no_show_requires_a_listed_reason(): void
    {
        $b = $this->booking();
        $this->actingAs($this->user('super_admin'))->post(route('admin.bookings.no-show', $b), ['reason' => 'Made up', 'send_email' => '0'])
            ->assertSessionHasErrors('reason');
        $this->post(route('admin.bookings.no-show', $b), ['send_email' => '0'])->assertSessionHasErrors('reason');
        $this->assertSame('confirmed', $b->fresh()->status);
    }

    public function test_staff_must_pick_a_listed_reason_no_other(): void
    {
        $b = $this->booking();
        $staff = $this->user('staff', ['bookings.view', 'bookings.edit']);

        $this->actingAs($staff)->get(route('admin.bookings.show', $b))->assertOk()
            ->assertSee('Booked elsewhere')->assertDontSee('value="__other"', false)->assertDontSee('name="reason_other"', false);
        $this->actingAs($staff)->post(route('admin.bookings.no-show', $b), ['reason' => '__other', 'reason_other' => 'Typed', 'send_email' => '0'])
            ->assertSessionHasErrors('reason');
        $this->assertSame('confirmed', $b->fresh()->status);

        $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.show', $b))->assertSee('value="__other"', false);

        // No reasons set up at all: staff get "Other" so they are not stuck.
        Setting::set('no_show_reasons', '[]', 'bookings');
        \Illuminate\Support\Facades\Cache::flush();
        $this->actingAs($staff)->post(route('admin.bookings.no-show', $b), ['reason' => '__other', 'reason_other' => 'Typed', 'send_email' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Typed', $b->fresh()->no_show_reason);
    }

    public function test_status_route_no_longer_marks_no_show(): void
    {
        $b = $this->booking();
        $this->actingAs($this->user('super_admin'))->patch(route('admin.bookings.status', $b), ['status' => 'no_show'])->assertSessionHas('error');
        $this->assertSame('confirmed', $b->fresh()->status);
    }

    public function test_cancel_needs_the_cancel_permission(): void
    {
        $b = $this->booking();
        $this->actingAs($this->user('staff', ['bookings.view', 'bookings.edit']))
            ->patch(route('admin.bookings.status', $b), ['status' => 'cancelled'])->assertSessionHas('error');
        $this->assertSame('confirmed', $b->fresh()->status);

        $this->actingAs($this->user('staff', ['bookings.view', 'bookings.edit', 'bookings.cancel']))
            ->patch(route('admin.bookings.status', $b), ['status' => 'cancelled'])->assertSessionHas('success');
        $this->assertSame('cancelled', $b->fresh()->status);
        $this->assertNotNull($b->fresh()->cancelled_at);
    }

    public function test_booking_page_hides_cancel_for_staff_and_shows_dialog(): void
    {
        $b = $this->booking();
        $this->actingAs($this->user('staff', ['bookings.view', 'bookings.edit']))->get(route('admin.bookings.show', $b))
            ->assertOk()->assertDontSee('value="cancelled"', false)->assertSee('id="noShowModal"', false)
            ->assertSee('Booked elsewhere')->assertSee('Send an apology email to the guest');

        $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.show', $b))->assertSee('value="cancelled"', false);
    }

    public function test_preview_renders_the_apology(): void
    {
        $b = $this->booking();
        $this->actingAs($this->user('super_admin'))->post(route('admin.bookings.email-preview', $b), ['kind' => 'no_show', 'subject' => 'S', 'body' => 'Hello'])
            ->assertOk()->assertSee('WE MISSED YOU')->assertSee($b->booking_reference);
    }

    public function test_settings_save_no_show_reasons(): void
    {
        $this->actingAs($this->user('super_admin'))->post(route('admin.settings.update'), [
            'no_show_reasons_present' => '1', 'no_show_reasons' => [' Late arrival ', '', 'late arrival', 'Visa refused'],
        ])->assertSessionHas('success');
        Cache::flush();
        $this->assertSame(['Late arrival', 'Visa refused'], Booking::noShowReasons());
    }

    public function test_revenue_counts_confirmed_stays_only(): void
    {
        $base = (float) Booking::whereIn('status', Booking::EARNING_STATUSES)->whereBetween('check_in', [now()->startOfMonth(), now()->endOfMonth()])->sum('total_amount');
        $in = ['check_in' => now()->startOfMonth()->addDays(2), 'check_out' => now()->startOfMonth()->addDays(3)];
        $this->booking($in + ['status' => 'pending', 'total_amount' => 1000]);
        $this->booking($in + ['status' => 'cancelled', 'total_amount' => 1000]);
        $this->booking($in + ['status' => 'no_show', 'total_amount' => 1000]);
        $this->booking($in + ['status' => 'confirmed', 'total_amount' => 7]);

        $view = $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.index'));
        $this->assertEqualsWithDelta($base + 7, $view->viewData('stats')['revenue'], 0.001);
    }
}
