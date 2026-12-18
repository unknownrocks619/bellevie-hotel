<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * A lead can ask for several things at once: `leads.enquiry_types` holds what is ticked (rooms, conference, event, restaurant,
 * other), and `leads.enquiry_type` stays as the single "main" value that older screens, reports and the website forms read.
 */
class LeadEnquiryTypesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function admin(): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('et') . '@example.test', 'password' => bcrypt('password'),
            'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['contact_name' => 'Asha Rai', 'email' => 'asha@example.test', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm'];
    }

    public function test_several_things_can_be_ticked_and_the_single_value_follows(): void
    {
        $this->actingAs($this->admin())->post(route('admin.leads.store'), $this->payload([
            'enquiry_types' => ['', 'rooms', 'other', 'conference'], 'check_in' => '2027-02-01', 'check_out' => '2027-02-03',
        ]))->assertSessionHasNoErrors();

        $lead = Lead::latest('id')->first();
        $this->assertEqualsCanonicalizing(['rooms', 'other', 'conference'], $lead->enquiry_types);
        $this->assertSame('rooms_conference', $lead->enquiry_type);
        $this->assertSame('Rooms + Conference / Meeting + Other', $lead->enquiryLabel());
        $this->assertTrue($lead->wantsRooms());
    }

    public function test_without_rooms_the_main_value_is_the_first_ticked_and_no_dates_are_needed(): void
    {
        $this->actingAs($this->admin())->post(route('admin.leads.store'), $this->payload(['enquiry_types' => ['other', 'event']]))->assertSessionHasNoErrors();

        $lead = Lead::latest('id')->first();
        $this->assertSame('event', $lead->enquiry_type);   // list order: Event / Banquet comes before Other
        $this->assertFalse($lead->wantsRooms());
        $this->assertFalse($lead->needsRoomBooking());
    }

    public function test_ticking_rooms_asks_for_stay_dates(): void
    {
        $this->actingAs($this->admin())->post(route('admin.leads.store'), $this->payload(['enquiry_types' => ['other', 'rooms']]))
            ->assertSessionHasErrors(['check_in', 'check_out']);
        $this->assertSame(0, Lead::where('email', 'asha@example.test')->where('enquiry_types', 'like', '%rooms%')->count());
    }

    public function test_at_least_one_thing_must_be_ticked_and_only_known_things(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload(['enquiry_types' => ['']]))->assertSessionHasErrors('enquiry_types');
        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload())->assertSessionHasErrors('enquiry_types');
        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload(['enquiry_types' => ['spa']]))->assertSessionHasErrors('enquiry_types.0');
    }

    public function test_a_single_enquiry_type_from_older_callers_still_works_and_rooms_conference_means_both(): void
    {
        $this->actingAs($this->admin())->post(route('admin.leads.store'), $this->payload([
            'enquiry_type' => 'rooms_conference', 'check_in' => '2027-02-01', 'check_out' => '2027-02-03',
        ]))->assertSessionHasNoErrors();

        $lead = Lead::latest('id')->first();
        $this->assertSame(['rooms', 'conference'], $lead->enquiry_types);
        $this->assertSame('rooms_conference', $lead->enquiry_type);
    }

    public function test_the_model_keeps_the_two_columns_in_step_on_every_save(): void
    {
        // Written the old way (website forms, seeders): the list is filled in.
        $lead = Lead::create($this->payload(['enquiry_type' => 'conference']));
        $this->assertSame(['conference'], $lead->fresh()->enquiry_types);

        $lead->update(['enquiry_type' => 'rooms_conference']);
        $this->assertSame(['rooms', 'conference'], $lead->fresh()->enquiry_types);

        // Written the new way: the single value is derived.
        $lead->update(['enquiry_types' => ['restaurant', 'other']]);
        $this->assertSame('restaurant', $lead->fresh()->enquiry_type);

        // A lead from before the list existed reads its single value.
        \DB::table('leads')->where('id', $lead->id)->update(['enquiry_types' => null, 'enquiry_type' => 'rooms_conference']);
        $old = $lead->fresh();
        $this->assertSame(['rooms', 'conference'], $old->enquiryKeys());
        $this->assertSame('Rooms + Conference / Meeting', $old->enquiryLabel());
        $this->assertTrue($old->wantsRooms());
    }

    public function test_editing_a_lead_changes_what_it_asks_for_and_logs_it(): void
    {
        $admin = $this->admin();
        $lead = Lead::create($this->payload(['enquiry_types' => ['conference']]));

        $this->actingAs($admin)->put(route('admin.leads.update', $lead), $this->payload([
            'enquiry_types' => ['conference', 'restaurant'],
        ]))->assertSessionHasNoErrors();

        $lead->refresh();
        $this->assertSame(['conference', 'restaurant'], $lead->enquiry_types);
        $this->assertSame('conference', $lead->enquiry_type);
        $this->assertStringContainsString('Enquiry for: Conference / Meeting → Conference / Meeting + Restaurant / Catering',
            (string) $lead->activities()->where('type', 'change')->value('body'));
    }

    public function test_the_enquiry_card_on_the_lead_page_saves_several_ticks_and_keeps_the_rest(): void
    {
        $lead = Lead::create($this->payload(['enquiry_types' => ['conference'], 'organization' => 'Keep Me Ltd']));

        $this->actingAs($this->admin())->patch(route('admin.leads.quick-update', $lead), [
            '_section' => 'enquiry', 'enquiry_types' => ['', 'conference', 'event'], 'source' => 'phone',
        ])->assertSessionHasNoErrors();

        $lead->refresh();
        $this->assertSame(['conference', 'event'], $lead->enquiry_types);
        $this->assertSame('Keep Me Ltd', $lead->organization);

        // Another card saved afterwards leaves it alone.
        $this->actingAs($this->admin())->patch(route('admin.leads.quick-update', $lead), ['_section' => 'pipeline', 'priority' => 'hot'])->assertSessionHasNoErrors();
        $this->assertSame(['conference', 'event'], $lead->fresh()->enquiry_types);

        // Unticking everything is refused.
        $this->actingAs($this->admin())->patch(route('admin.leads.quick-update', $lead), ['_section' => 'enquiry', 'enquiry_types' => [''], 'source' => 'phone'])
            ->assertSessionHasErrors('enquiry_types');
    }

    public function test_the_form_shows_tick_boxes_with_each_section_in_its_own_card(): void
    {
        $admin = $this->admin();
        $html = $this->actingAs($admin)->get(route('admin.leads.create'))->assertOk()->getContent();

        $this->assertSame(count(Lead::ENQUIRY_SERVICES), preg_match_all('/<input type="checkbox"[^>]*name="enquiry_types\[\]"/', $html));
        $this->assertStringNotContainsString('name="enquiry_type"', $html);
        $this->assertStringNotContainsString('Rooms + Conference</b>', $html);   // ticking both replaces it
        $this->assertStringContainsString('id="roomsBlock"', $html);
        $this->assertStringContainsString('id="stayBlock"', $html);   // check-in/out and guests, shown only with Rooms
        foreach (['contact', 'enquiry', 'conference', 'rates', 'payment', 'notes'] as $sec) {
            $this->assertMatchesRegularExpression('/<section class="lf-sec" id="sec-' . $sec . '">\s*<div class="lf-sec-h">/', $html, $sec);
        }

        $lead = Lead::create($this->payload(['enquiry_types' => ['conference', 'other']]));
        $edit = $this->actingAs($admin)->get(route('admin.leads.edit', $lead))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="enq_conference" value="conference" checked/', $edit);
        $this->assertMatchesRegularExpression('/id="enq_other" value="other" checked/', $edit);
        $this->assertDoesNotMatchRegularExpression('/id="enq_rooms" value="rooms" checked/', $edit);
    }

    public function test_room_pickers_show_the_room_name_and_rate_but_never_the_room_number(): void
    {
        $type = RoomType::create(['name' => 'Pick type', 'slug' => uniqid('rt-'), 'is_active' => true]);
        $room = Room::create(['room_type_id' => $type->id, 'name' => 'Picker room ' . uniqid(), 'description' => 'x', 'slug' => uniqid('r-'),
            'room_number' => '98765', 'price_per_night' => 150, 'capacity' => 2, 'is_active' => true]);
        $admin = $this->admin();
        $lead = Lead::create($this->payload(['enquiry_types' => ['rooms'], 'check_in' => '2027-02-01', 'check_out' => '2027-02-03']));

        // The new / edit form and the lead page's rate lines both list rooms.
        foreach ([route('admin.leads.create'), route('admin.leads.edit', $lead), route('admin.leads.show', $lead)] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->assertSee($room->name, false)->getContent();
            $this->assertStringNotContainsString('98765', $html, $url);
            $this->assertStringNotContainsString('#98765', $html, $url);
        }
    }

    public function test_lead_screens_show_everything_it_asks_for(): void
    {
        $admin = $this->admin();
        $lead = Lead::create($this->payload(['enquiry_types' => ['rooms', 'conference'], 'check_in' => '2027-02-01', 'check_out' => '2027-02-03']));

        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertSee('Rooms + Conference / Meeting', false);
        $this->actingAs($admin)->get(route('admin.leads.index'))->assertOk()->assertSee('Rooms + Conference / Meeting', false);
        $this->actingAs($admin)->get(route('admin.analytics.leads'))->assertOk();
    }
}
