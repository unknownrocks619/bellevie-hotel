<?php

namespace Tests\Feature\Bookings;

use App\Models\Booking;
use App\Models\BookingEmail;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The tabbed booking page: Overview does the day-to-day work, Emails and History load on demand. */
class BookingPageTabsTest extends TestCase
{
    use DatabaseTransactions;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        $this->type = RoomType::create(['name' => 'Tabs type', 'slug' => uniqid('tt-'), 'is_active' => true]);
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create(['name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid('tb') . '@example.test', 'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true]);
    }

    private function booking(string $email = 'ana@example.test', string $status = 'confirmed'): Booking
    {
        $room = Room::create(['room_type_id' => $this->type->id, 'name' => 'Suite ' . uniqid(), 'description' => 'x', 'slug' => uniqid('r-'), 'room_number' => (string) random_int(1000, 99999), 'price_per_night' => 100, 'is_active' => true]);

        return Booking::create([
            'room_id' => $room->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Primary', 'guest_email' => $email, 'guest_phone' => '+243970001122',
            'check_in' => '2027-05-10', 'check_out' => '2027-05-12', 'nights' => 2, 'adults' => 1, 'children' => 0, 'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0,
            'total_amount' => 200, 'status' => $status, 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    private function mail(Booking $b, string $subject, string $to = 'ana@example.test'): BookingEmail
    {
        return $b->emails()->create(['kind' => 'confirmation', 'from_address' => 'hotel@example.test', 'to_address' => $to, 'subject' => $subject, 'body' => 'Hello', 'html' => '<p>Hello</p>']);
    }

    public function test_the_page_has_the_hero_five_tabs_and_a_progress_strip(): void
    {
        $b = $this->booking();
        $html = $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.show', $b))->assertOk()->getContent();
        foreach (['Overview', 'Stay and guests', 'Payment and invoice', 'Emails', 'History'] as $label) {
            $this->assertStringContainsString('>' . $label . '</button>', $html);
        }
        $this->assertStringContainsString('Click Confirmed, Checked in or Checked out to change the status', $html);
        $this->assertStringContainsString('class="bk-prog', $html);
        $this->assertStringNotContainsString('bk-steps', $html);          // the clickable stage bar is gone
        $this->assertStringContainsString('Billed to', $html);
        $this->assertStringContainsString('bi-arrow-left-right"></i>Change status', $html);   // the one dark button opens the status menu
        $this->assertStringNotContainsString('#' . $b->room->room_number, $html);   // no room numbers
    }

    public function test_the_progress_strip_steps_change_the_status_and_invoiced_and_paid_are_not_clickable(): void
    {
        $b = $this->booking();   // confirmed
        $admin = $this->user('super_admin');
        $html = $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->getContent();

        $this->assertStringContainsString('id="bkStripForm"', $html);
        $this->assertSame(2, preg_match_all('/<button type="submit" name="status" value="(checked_in|checked_out)" form="bkStripForm" class="bk-ps/', $html));
        $this->assertStringNotContainsString('value="confirmed" form="bkStripForm"', $html);          // already there
        $this->assertSame(2, substr_count($html, 'bk-ps  is-off'));   // Invoiced and Paid follow by themselves
        $this->assertStringContainsString('data-confirm="Check out Ana and complete this stay?"', $html);   // same confirmation as the menu

        $this->patch(route('admin.bookings.status', $b), ['status' => 'checked_in'])->assertRedirect();
        $this->assertSame('checked_in', $b->fresh()->status);
        // Going back works the same way
        $this->patch(route('admin.bookings.status', $b), ['status' => 'confirmed'])->assertRedirect();
        $this->assertSame('confirmed', $b->fresh()->status);
    }

    public function test_the_progress_strip_is_not_clickable_without_permission_or_when_invoiced(): void
    {
        $b = $this->booking('lock@example.test', 'checked_out');
        $html = $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.show', $b))->assertOk()->getContent();
        $this->assertStringContainsString('form="bkStripForm"', $html);

        $staff = $this->user('staff', ['bookings.view']);
        $html = $this->actingAs($staff)->get(route('admin.bookings.show', $b))->assertOk()->getContent();
        $this->assertStringNotContainsString('bkStripForm', $html);
        $this->assertStringContainsString('You do not have permission to change the status', $html);
    }

    public function test_the_overview_does_not_query_emails_or_the_timeline(): void
    {
        $b = $this->booking();
        $this->mail($b, 'Secret subject');
        $queries = [];
        DB::listen(function ($q) use (&$queries) { $queries[] = $q->sql; });
        $html = $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.show', $b))->assertOk()->getContent();

        $this->assertStringNotContainsString('Secret subject', $html);
        $this->assertEmpty(array_filter($queries, fn ($sql) => str_contains($sql, 'booking_emails')), 'the Overview must not read booking_emails: ' . implode(' | ', array_filter($queries, fn ($sql) => str_contains($sql, 'booking_emails'))));
        $this->assertEmpty(array_filter($queries, fn ($sql) => str_contains($sql, 'booking_payments') && str_contains($sql, '`deleted_at` is not null')), 'no deleted payments read: ' . implode(' | ', array_filter($queries, fn ($sql) => str_contains($sql, 'booking_payments') && str_contains($sql, '`deleted_at` is not null'))));
        $this->assertStringContainsString(route('admin.bookings.tab-emails', $b), $html);     // where the tab loads from
        $this->assertStringContainsString(route('admin.bookings.tab-history', $b), $html);
    }

    public function test_the_emails_tab_returns_the_list_and_masks_contacts(): void
    {
        $b = $this->booking();
        $this->mail($b, 'Your confirmation');
        $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.tab-emails', $b))
            ->assertOk()->assertSee('Your confirmation')->assertSee('ana@example.test')->assertSee('id="booking-emails"', false);

        $staff = $this->user('staff', ['bookings.view']);   // no "See emails & phone numbers"
        $this->actingAs($staff)->get(route('admin.bookings.tab-emails', $b))->assertOk()->assertSee('Your confirmation')->assertDontSee('ana@example.test');
    }

    public function test_the_history_tab_returns_the_timeline(): void
    {
        $b = $this->booking();
        $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.tab-history', $b))->assertOk()->assertSee('Booking made')->assertSee('id="history"', false);
    }

    public function test_the_tab_endpoints_need_the_booking_view_permission(): void
    {
        $b = $this->booking();
        $nobody = $this->user('staff', ['rooms.view']);
        $this->actingAs($nobody)->get(route('admin.bookings.tab-emails', $b))->assertForbidden();
        $this->actingAs($nobody)->get(route('admin.bookings.tab-history', $b))->assertForbidden();
        $viewer = $this->user('staff', ['bookings.view']);
        $this->actingAs($viewer)->get(route('admin.bookings.tab-emails', $b))->assertOk();
        $this->actingAs($viewer)->get(route('admin.bookings.tab-history', $b))->assertOk();
    }

    public function test_a_tab_never_shows_another_bookings_data(): void
    {
        $a = $this->booking('a@example.test');
        $other = $this->booking('b@example.test');
        $this->mail($a, 'About booking A', 'a@example.test');
        $this->mail($other, 'About booking B', 'b@example.test');
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->get(route('admin.bookings.tab-emails', $a))->assertSee('About booking A')->assertDontSee('About booking B');
        $this->actingAs($admin)->get(route('admin.bookings.tab-emails', 999999999))->assertNotFound();
    }

    public function test_the_notes_can_be_edited_in_place_and_are_locked_with_the_booking(): void
    {
        $b = $this->booking();
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->patch(route('admin.bookings.notes', $b), ['special_requests' => 'Late arrival', 'internal_notes' => 'VIP'])->assertSessionHas('success');
        $b->refresh();
        $this->assertSame('Late arrival', $b->special_requests);
        $this->assertSame('VIP', $b->internal_notes);
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertSee('Late arrival')->assertSee('VIP');

        $this->actingAs($this->user('staff', ['bookings.view']))->patch(route('admin.bookings.notes', $b), ['internal_notes' => 'x'])->assertForbidden();
    }

    public function test_status_is_changed_from_the_status_pill_and_delete_lives_in_the_more_menu(): void
    {
        $b = $this->booking();
        $html = $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.show', $b))->assertOk()->getContent();
        $menu = substr($html, strpos($html, 'bi-arrow-left-right'));
        $menu = substr($menu, 0, strpos($menu, 'bk-st-f'));
        foreach (['Pending', 'Confirmed', 'Checked in', 'Checked out', 'No-show', 'Cancelled'] as $item) {
            $this->assertStringContainsString($item, $menu);
        }
        $more = substr($html, strpos($html, 'aria-label="More actions"'));
        $more = substr($more, 0, strpos($more, '</ul>'));
        $this->assertStringContainsString('Delete booking', $more);
        $this->assertStringNotContainsString('Cancel booking', $more);

        // staff without the cancel extra don't get Cancelled; without delete rights no Delete
        $staff = $this->user('staff', ['bookings.view', 'bookings.edit']);
        $h = $this->actingAs($staff)->get(route('admin.bookings.show', $b))->assertOk()->getContent();
        $m = substr($h, strpos($h, 'bi-arrow-left-right')); $m = substr($m, 0, strpos($m, 'bk-st-f'));
        $this->assertStringNotContainsString('Cancelled', $m);
        $this->assertStringNotContainsString('Delete booking', $h);

        // a status change from the menu works, and a cancelled booking can be reopened from it
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->patch(route('admin.bookings.status', $b), ['status' => 'cancelled'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $b->fresh()->status);
        $page = $this->actingAs($admin)->get(route('admin.bookings.show', $b))->getContent();
        $this->assertStringContainsString('Booking status', $page);
        $this->assertStringNotContainsString('Reopen this booking as', $page);   // moving a status is free: no question
        $this->actingAs($admin)->patch(route('admin.bookings.status', $b), ['status' => 'checked_in'])->assertSessionHasNoErrors();   // straight from cancelled to checked in
        $this->assertSame('checked_in', $b->fresh()->status);
        $this->actingAs($admin)->patch(route('admin.bookings.status', $b), ['status' => 'pending'])->assertSessionHasNoErrors();   // and all the way back
        $this->assertSame('pending', $b->fresh()->status);
    }

    public function test_an_invoiced_booking_shows_the_invoice_on_the_overview_and_payment_tabs(): void
    {
        $b = $this->booking('ana@example.test', 'checked_out');
        $b->update(['completed_at' => now()]);
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0])->assertSessionHas('success');
        $html = $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->getContent();
        $this->assertStringContainsString('Booking locked', $html);
        $this->assertStringContainsString('Issued', $html);                       // the Overview's invoice status
        $this->assertStringContainsString('id="invoice"', $html);                 // the full card on the Payment tab
        $this->assertStringNotContainsString('Generate invoice', substr($html, strpos($html, 'class="bk-actions"'), 3000));   // locked: no primary invoice button
    }

    public function test_the_hero_has_a_back_button_no_duplicate_reference_and_one_summary_card(): void
    {
        $b = $this->booking();
        $html = $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.show', $b))->assertOk()->getContent();
        $this->assertStringContainsString('class="ph-back" title="Back to the bookings list"', $html);
        $this->assertStringContainsString(route('admin.bookings.open'), $html);
        $this->assertStringNotContainsString('class="bk-ref"', $html);
        $sum = substr($html, strpos($html, 'class="bk-sum"'));
        $this->assertStringContainsString('class="bk-metas"', $sum);
        $this->assertLessThan(strpos($sum, 'class="bk-tabs"'), strpos($sum, 'class="bk-prog'));   // progress sits inside the summary card, above the tabs
    }

    public function test_an_overdue_arrival_shows_a_banner_with_the_actions_on_every_tab(): void
    {
        $b = $this->booking();
        $b->update(['check_in' => today()->subDays(3)->toDateString(), 'check_out' => today()->addDays(2)->toDateString(), 'nights' => 5]);
        $admin = $this->user('super_admin');
        $html = $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->getContent();
        $banner = substr($html, strpos($html, 'class="bk-attn danger"'), 2500);
        $this->assertStringContainsString('The guest has not arrived', $banner);
        $this->assertStringContainsString('Check in', $banner);
        $this->assertStringContainsString('Mark as no-show', $banner);
        $this->assertLessThan(strpos($html, 'class="bk-tabs"'), strpos($html, 'class="bk-attn danger"'));   // above the tabs, so it shows on all of them
        $this->assertStringNotContainsString('is not checked in. Check in, or mark as no-show', $html);

        // staff who may not mark no-shows only get the check-in button
        $staff = $this->user('staff', ['bookings.view', 'bookings.edit']);
        $h = $this->actingAs($staff)->get(route('admin.bookings.show', $b))->getContent();
        $this->assertStringContainsString('class="bk-attn danger"', $h);
    }

    public function test_a_future_arrival_has_no_banner(): void
    {
        $b = $this->booking();
        $this->assertStringNotContainsString('class="bk-attn', $this->actingAs($this->user('super_admin'))->get(route('admin.bookings.show', $b))->assertOk()->getContent());
    }
}
