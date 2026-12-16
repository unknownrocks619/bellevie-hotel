<?php

namespace Tests\Feature\Sheet;

use App\Models\Guest;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Several people in one room on the Daily Sheet: the main guest plus named others. */
class SheetStayPeopleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-14 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('sp') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(?User $u = null)
    {
        $u ??= $this->admin();

        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(string $number = '101'): Room
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);

        return $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => $number]);
    }

    private function stay(array $a = []): Stay
    {
        return Stay::create($a + ['room_id' => $this->room()->id, 'guest_name' => 'Saolona Pingali', 'arrival_date' => '2026-12-12', 'rate' => 120, 'pax' => 1, 'status' => 'in_house']);
    }

    private function checkIn(Room $room, array $more = []): Stay
    {
        $this->act()->from(route('admin.sheet.index'))->post(route('admin.sheet.stays.store', $room), $more + [
            'guest_name' => 'Saolona Pingali', 'pax' => 1, 'arrival_date' => '2026-12-14', 'rate' => 120, 'arrived' => 1,
        ])->assertSessionHasNoErrors();

        return Stay::where('room_id', $room->id)->firstOrFail();
    }

    private function add(Stay $stay, array $person, ?User $u = null)
    {
        return $this->act($u)->post(route('admin.sheet.stays.people.store', $stay), $person);
    }

    private function panel(Stay $stay, ?User $u = null): string
    {
        return $this->act($u)->get(route('admin.sheet.stays.show', $stay))->assertOk()->getContent();
    }

    public function test_check_in_takes_several_people_in_one_room(): void
    {
        $stay = $this->checkIn($this->room(), ['people' => [
            ['initials' => '', 'name' => 'mr. jean KABILA', 'email' => 'jean@example.test', 'phone' => '+243 900 111 222'],
            ['initials' => 'Mrs', 'name' => 'ana paul', 'email' => '', 'phone' => ''],
            ['initials' => '', 'name' => '', 'email' => '', 'phone' => ''],   // an untouched row is ignored
        ]]);

        $this->assertSame(3, $stay->pax);   // the number follows the names even though "1" was left in the box
        $this->assertSame(['Mr Jean Kabila', 'Mrs Ana Paul'], $stay->people->map->displayName()->all());
        $this->assertSame('jean@example.test', $stay->people[0]->email);
        $this->assertSame(Guest::where('email', 'jean@example.test')->value('id'), $stay->people[0]->guest_id);   // saved in the guest list too
        $this->assertNotNull($stay->people[1]->guest_id);
    }

    public function test_a_row_with_contact_details_but_no_name_is_refused(): void
    {
        $room = $this->room();
        $this->act()->from(route('admin.sheet.index'))->post(route('admin.sheet.stays.store', $room), [
            'guest_name' => 'Saolona Pingali', 'pax' => 1, 'arrival_date' => '2026-12-14', 'rate' => 120,
            'people' => [['name' => '', 'phone' => '+243 900 111 222']],
        ])->assertSessionHasErrorsIn('stay', 'people.0.name');
        $this->assertSame(0, Stay::where('room_id', $room->id)->count());
    }

    public function test_the_panel_names_everyone_and_shows_who_is_still_unnamed(): void
    {
        $stay = $this->stay(['pax' => 2]);   // e.g. from the sheet: it only gives a number
        $html = $this->panel($stay);
        $this->assertStringContainsString('1 person not named yet', $html);
        $this->assertStringContainsString(route('admin.sheet.stays.people.store', $stay), $html);

        $this->add($stay, ['name' => 'jean kabila'])->assertSessionHasNoErrors();
        $stay->refresh();
        $this->assertSame(2, $stay->pax);   // fills the open place
        $html = $this->panel($stay);
        $this->assertStringContainsString('Jean Kabila', $html);
        $this->assertStringNotContainsString('not named yet', $html);

        $this->add($stay, ['name' => 'Ana Paul']);
        $this->assertSame(3, $stay->refresh()->pax);   // no open place: one more
    }

    public function test_a_person_can_be_changed_and_removed(): void
    {
        $stay = $this->stay();
        $this->add($stay, ['name' => 'Jean Kabila', 'phone' => '+243 900 111 222']);
        $person = $stay->people()->firstOrFail();

        $this->act()->put(route('admin.sheet.stays.people.update', [$stay, $person]), ['name' => 'Jean K. Mukendi', 'phone' => '+243 900 333 444'])->assertSessionHasNoErrors();
        $this->assertSame('+243 900 333 444', $person->refresh()->phone);
        $this->assertStringContainsString('Mukendi', $person->name);

        $this->act()->delete(route('admin.sheet.stays.people.destroy', [$stay, $person]));
        $this->assertSame(0, $stay->people()->count());
        $this->assertSame(1, $stay->refresh()->pax);

        // a person of another stay cannot be touched through this one
        $other = $this->stay(['guest_name' => 'Other Guest']);
        $this->add($other, ['name' => 'Not Yours']);
        $this->act()->delete(route('admin.sheet.stays.people.destroy', [$stay, $other->people()->firstOrFail()]))->assertNotFound();
    }

    public function test_guest_number_cannot_go_below_the_named_people(): void
    {
        $stay = $this->stay();
        $this->add($stay, ['name' => 'Jean Kabila']);

        $this->act()->put(route('admin.sheet.stays.update', $stay), ['guest_name' => 'Saolona Pingali', 'pax' => 1, 'arrival_date' => '2026-12-12', 'rate' => 120])
            ->assertSessionHas('error');
        $this->assertSame(2, $stay->refresh()->pax);
    }

    public function test_the_ledger_names_them_and_search_finds_them(): void
    {
        $stay = $this->stay(['pax' => 3]);
        $this->add($stay, ['name' => 'Jean Kabila']);
        $building = $stay->room->building_id;

        $html = $this->act()->get(route('admin.sheet.index', ['building' => $building]))->assertOk()->getContent();
        $this->assertStringContainsString('<div class="sx-with">with Jean Kabila', $html);   // small lines are hidden in compact rows, this one must not be
        $this->assertStringContainsString('+1 not named', $html);

        $found = $this->act()->get(route('admin.sheet.index', ['building' => $building, 'q' => 'kabila']))->getContent();
        $this->assertStringContainsString('data-stay="' . $stay->id . '"', $found);
        $none = $this->act()->get(route('admin.sheet.index', ['building' => $building, 'q' => 'nobody']))->getContent();
        $this->assertStringNotContainsString('data-stay="' . $stay->id . '"', $none);

        $history = $this->act()->get(route('admin.sheet.rooms.history', $stay->room))->getContent();
        $this->assertStringContainsString('Jean Kabila', $history);
    }

    public function test_contacts_are_hidden_from_staff_who_may_not_see_them_and_viewers_cannot_add(): void
    {
        $stay = $this->stay();
        $this->add($stay, ['name' => 'Jean Kabila', 'email' => 'jean@example.test', 'phone' => '+243 900 111 222']);

        $viewer = $this->admin('staff', ['sheet.view']);
        $html = $this->panel($stay, $viewer);
        $this->assertStringContainsString('Jean Kabila', $html);
        $this->assertStringNotContainsString('jean@example.test', $html);
        $this->assertStringNotContainsString('900 111 222', $html);
        $this->assertStringNotContainsString(route('admin.sheet.stays.people.store', $stay), $html);
        $this->add($stay, ['name' => 'Sneaky'], $viewer)->assertForbidden();

        // an editor who cannot see contacts keeps them when saving a blank field
        $editor = $this->admin('staff', ['sheet.view', 'sheet.edit']);
        $person = $stay->people()->firstOrFail();
        $this->act($editor)->put(route('admin.sheet.stays.people.update', [$stay, $person]), ['name' => 'Jean Kabila', 'email' => '', 'phone' => '']);
        $this->assertSame('jean@example.test', $person->refresh()->email);
        $this->assertSame('+243 900 111 222', $person->phone);
    }

    private function listedGuest(): Guest
    {
        return Guest::create(['initials' => 'Mrs', 'first_name' => 'Marie', 'last_name' => 'Kasongo', 'email' => 'marie@example.test', 'phone' => '+243 812 345 678', 'source' => 'frontend']);
    }

    private function copyOf($person): array
    {
        return [$person->guest_id, $person->initials, $person->name, $person->email, $person->phone];
    }

    public function test_an_added_person_can_be_the_guest_who_already_exists(): void
    {
        $g = $this->listedGuest();
        $want = [$g->id, 'Mrs', 'Marie Kasongo', 'marie@example.test', '+243 812 345 678'];
        $stay = $this->stay();
        $before = Guest::count();

        // chosen by staff who cannot see contacts: the email and phone are still copied
        $editor = $this->admin('staff', ['sheet.view', 'sheet.edit']);
        $this->add($stay, ['guest_id' => $g->id, 'name' => 'typed something'], $editor)->assertSessionHasNoErrors();
        $this->assertSame($want, $this->copyOf($stay->people()->firstOrFail()));

        // the same choice while editing a person who was typed by hand
        $this->add($stay, ['name' => 'Hand Typed']);
        $person = $stay->people()->orderByDesc('id')->firstOrFail();
        $this->act()->put(route('admin.sheet.stays.people.update', [$stay, $person]), ['guest_id' => $g->id, 'name' => 'Hand Typed']);
        $this->assertSame($want, $this->copyOf($person->refresh()));

        $this->assertSame($before + 1, Guest::count());   // only "Hand Typed" was new, nobody was copied in the guest list
    }

    public function test_a_person_added_at_check_in_can_be_the_guest_who_already_exists(): void
    {
        $g = $this->listedGuest();
        $stay = $this->checkIn($this->room(), ['people' => [['guest_id' => $g->id, 'name' => 'Marie', 'email' => '', 'phone' => '']]]);

        $this->assertSame([$g->id, 'Mrs', 'Marie Kasongo', 'marie@example.test', '+243 812 345 678'], $this->copyOf($stay->people()->firstOrFail()));
    }

    public function test_every_person_form_asks_whether_the_guest_already_exists(): void
    {
        $stay = $this->stay();
        $this->add($stay, ['name' => 'Jean Kabila']);
        $person = $stay->people()->firstOrFail();

        $panel = $this->panel($stay);
        // the add form and the edit form of each person: lookup address, prompt box, and the chosen guest's id
        $this->assertSame(2, substr_count($panel, 'data-person-form'));
        $this->assertSame(2, substr_count($panel, 'gp-prompt'));
        $this->assertSame(4, substr_count($panel, 'onchange="cpGuestCheck(this.form)" data-person'));
        $this->assertStringContainsString('data-except="' . $person->guest_id . '"', $panel);   // their own entry is not offered back

        $sheet = $this->act()->get(route('admin.sheet.index', ['building' => $stay->room->building_id]))->getContent();
        $this->assertStringContainsString('data-f="guest_id"', $sheet);
        $this->assertSame(2, substr_count($sheet, "onchange=\"cpGuestCheck(this.closest('.ns-person'))\""));
    }

    public function test_a_new_person_is_saved_in_the_guest_list_and_the_room_holds_the_same_details(): void
    {
        $stay = $this->stay();
        $this->add($stay, ['name' => 'mr jean KABILA', 'email' => 'Jean@Example.test', 'phone' => '+243 900 111 222']);
        $this->add($stay, ['name' => 'ana paul']);   // no email or phone: still saved

        foreach ($stay->people()->orderBy('id')->get() as $person) {
            $g = Guest::findOrFail($person->guest_id);
            $this->assertSame([(string) $person->initials, $person->name, $person->email, $person->phone], [(string) $g->initials, trim($g->first_name . ' ' . $g->last_name), $g->email, $g->phone]);
        }
    }

    public function test_an_email_that_belongs_to_a_guest_must_be_chosen_not_typed_under_another_name(): void
    {
        $this->listedGuest();
        $stay = $this->stay();
        $this->add($stay, ['name' => 'Someone Else', 'email' => 'MARIE@example.test'])->assertSessionHas('error');
        $this->assertSame(0, $stay->people()->count());
        $this->assertSame(1, $stay->refresh()->pax);

        // at check-in nothing at all is saved, so the form can be corrected and sent again
        $room = $this->room('202');
        $guests = Guest::count();
        $this->act()->from(route('admin.sheet.index'))->post(route('admin.sheet.stays.store', $room), [
            'guest_name' => 'Brand New', 'pax' => 1, 'arrival_date' => '2026-12-14', 'rate' => 120,
            'people' => [['name' => 'Someone Else', 'email' => 'marie@example.test']],
        ])->assertSessionHasErrors(null, 'stay');
        $this->assertSame(0, Stay::where('room_id', $room->id)->count());
        $this->assertSame($guests, Guest::count());

        // "keep what I typed" is offered only when editing someone, like the main guest
        $this->add($stay, ['name' => 'Typed Person']);
        $this->assertSame(1, substr_count($this->panel($stay), 'data-edit="1" data-lookup="' . route('admin.sheet.guests.lookup') . '" data-except="' . $stay->people()->value('guest_id') . '" hidden'));
    }
}
