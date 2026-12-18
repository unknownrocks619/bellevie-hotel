<?php

namespace Tests\Feature\Sheet;

use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Sheet\Building;
use App\Models\Sheet\Change;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Facture;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\StayMove;
use App\Models\Sheet\StayPerson;
use App\Models\Setting;
use App\Models\User;
use App\Services\Sheet\ChangeFeed;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The PHP side of the open-drawer merge. The browser (sxMorph in _live-drawer-js) matches the rows of a re-fetched drawer to the rows on screen by
 * their data-key, leaves the parts the page's own scripts fill (the move form's selects, the key-card box, the check-out "what will happen" list)
 * alone, and the re-fetched drawer is drawn for whoever asks, so a viewer never gets a button the role does not allow.
 */
class LiveDrawerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        ChangeFeed::reset();
        Change::query()->delete();
    }

    protected function tearDown(): void
    {
        Cache::forget('setting.doorcards_live_at');   // the key-card box test turns the door cards on; the cached value must not outlive its rolled-back row
        ChangeFeed::reset();
        parent::tearDown();
    }

    private function user(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'Rita ' . uniqid(), 'email' => uniqid('ld') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function show(User $u, Stay $stay)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.stays.show', $stay), ['X-Requested-With' => 'XMLHttpRequest']);
    }

    /** A stay with one of everything the drawer lists. @return array{0: Stay, 1: array<string, mixed>} */
    private function full(): array
    {
        $b = Building::create(['name' => 'LD' . uniqid()]);
        $f = $b->floors()->create(['number' => 1]);
        $room = $f->rooms()->create(['building_id' => $b->id, 'number' => '101', 'status' => 'active']);
        $other = $f->rooms()->create(['building_id' => $b->id, 'number' => '102', 'status' => 'active']);
        $stay = Stay::create(['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => now()->subDays(3)->toDateString(), 'rate' => 95, 'status' => 'in_house', 'company_id' => null]);

        $c1 = Charge::create(['stay_id' => $stay->id, 'kind' => 'resto', 'amount' => 12, 'charged_on' => now()->toDateString(), 'description' => 'Dinner']);
        $c2 = Charge::create(['stay_id' => $stay->id, 'kind' => 'laundry', 'amount' => 8, 'charged_on' => now()->toDateString(), 'description' => 'Shirts']);
        $payment = Payment::create(['amount' => 50, 'paid_on' => now()->toDateString(), 'method' => 'cash']);
        $alloc = PaymentAllocation::create(['payment_id' => $payment->id, 'stay_id' => $stay->id, 'amount' => 50]);
        $person = StayPerson::create(['stay_id' => $stay->id, 'name' => 'Ana Bora']);
        $facture = Facture::create(['stay_id' => $stay->id, 'number' => '8458', 'issued_on' => now()->toDateString()]);
        $move = StayMove::create(['stay_id' => $stay->id, 'from_room_id' => $other->id, 'to_room_id' => $room->id, 'from_label' => 'Room 102', 'to_label' => 'Room 101', 'moved_on' => now()->toDateString(), 'reason' => 'Aircon', 'user_id' => null]);
        $invoice = Invoice::create(['number' => 'INV-LD-' . uniqid(), 'type' => 'stay', 'issue_date' => now()->toDateString(), 'status' => 'draft', 'subtotal' => 10, 'tax' => 0, 'total' => 10, 'items' => []]);
        $invoice->stays()->attach($stay->id, ['amount' => 10]);
        $this->logged($stay, 'Changed the rate');
        ChangeFeed::flush();

        return [$stay, compact('c1', 'c2', 'alloc', 'person', 'facture', 'move', 'invoice')];
    }

    /** One line of the History tab (the recorder only writes while a staff member is signed in, so the tests write the rows themselves). */
    private function logged(Stay $stay, string $what): ActivityLog
    {
        return ActivityLog::create(['user_name' => 'Rita', 'module' => 'sheet', 'action' => 'edit', 'event' => 'update', 'description' => $what, 'subject_type' => Stay::class, 'subject_id' => $stay->id, 'subject_label' => 'Guest']);
    }

    /** @return string[] every data-key in the html, in order */
    private function keys(string $html): array
    {
        preg_match_all('/\sdata-key="([^"]+)"/', $html, $m);

        return $m[1];
    }

    public function test_every_list_row_of_the_drawer_has_a_unique_data_key(): void
    {
        [$stay, $x] = $this->full();

        $html = $this->show($this->user(), $stay)->assertOk()->getContent();
        $keys = $this->keys($html);

        $this->assertSame(array_values(array_unique($keys)), $keys, 'data-key values repeat: ' . implode(', ', array_diff_assoc($keys, array_unique($keys))));
        foreach (['charge-' . $x['c1']->id, 'charge-' . $x['c2']->id, 'pay-' . $x['alloc']->id, 'person-' . $x['person']->id, 'facture-' . $x['facture']->id, 'move-' . $x['move']->id, 'invoice-' . $x['invoice']->id] as $want) {
            $this->assertContains($want, $keys, "no row keyed $want");
        }
        $this->assertNotEmpty(array_filter($keys, fn ($k) => str_starts_with($k, 'ev-')), 'the history events carry no key');
        // a row that has a data-key is a list row: none of the rows the page re-draws is left without one
        $this->assertSame(0, preg_match_all('/<div class="dx-row"(?![^>]*data-key)/', $html), 'a .dx-row has no data-key');
        $this->assertSame(0, preg_match_all('/<div class="dx-person"(?![^>]*data-key)/', $html), 'a .dx-person has no data-key');
        $this->assertSame(0, preg_match_all('/<div class="dx-ev [^"]*"(?![^>]*data-key)/', $html), 'a .dx-ev has no data-key');
    }

    public function test_a_history_event_keeps_its_key_when_a_newer_one_arrives(): void
    {
        [$stay] = $this->full();
        $viewer = $this->user();
        $before = $this->keys($this->show($viewer, $stay)->getContent());

        $this->logged($stay, 'Added a charge');
        $after = $this->keys($this->show($viewer, $stay)->getContent());

        $evBefore = array_values(array_filter($before, fn ($k) => str_starts_with($k, 'ev-')));
        $evAfter = array_values(array_filter($after, fn ($k) => str_starts_with($k, 'ev-')));
        $this->assertGreaterThan(count($evBefore), count($evAfter), 'the new event is not in the history');
        $this->assertSame([], array_diff($evBefore, $evAfter), 'a new event renumbered the older ones: the browser would see every event as changed');
    }

    public function test_the_markers_are_on_the_js_filled_parts(): void
    {
        [$stay] = $this->full();
        Setting::set('doorcards_live_at', now()->toIso8601String());   // the key-card box is only on the drawer once the door cards are live

        $html = $this->show($this->user(), $stay)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<form[^>]*data-move-tree=[^>]*data-live-skip|<form[^>]*data-live-skip[^>]*data-move-tree=/', $html, 'the move form');
        $this->assertMatchesRegularExpression('/<div id="cpKeyCard"[^>]*data-live-skip/', $html, 'the key-card box');
        $this->assertMatchesRegularExpression('/<ul[^>]*data-dx-will[^>]*data-live-skip|<ul[^>]*data-live-skip[^>]*data-dx-will/', $html, 'the check-out "what will happen" list');
    }

    public function test_the_drawer_root_says_which_room_it_is_about(): void
    {
        [$stay] = $this->full();

        $this->show($this->user(), $stay)->assertOk()->assertSee('data-stay="' . $stay->id . '" data-room="' . $stay->room_id . '"', false);
    }

    public function test_a_refreshed_drawer_follows_the_viewers_permissions(): void
    {
        [$stay] = $this->full();

        $viewer = $this->show($this->user('staff', ['sheet.view']), $stay)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-pay=', $viewer);
        $this->assertStringNotContainsString('data-dx-open="charge"', $viewer);
        $this->assertStringNotContainsString('data-dx-open="out"', $viewer);
        $this->assertStringNotContainsString('data-dx-panel="out"', $viewer);

        $manager = $this->show($this->user(), $stay)->assertOk()->getContent();
        $this->assertStringContainsString('data-pay=', $manager);
        $this->assertStringContainsString('data-dx-open="charge"', $manager);
        $this->assertStringContainsString('data-dx-open="out"', $manager);
    }

    /**
     * Staff with "Protect" (partials/protect) get the page reloaded the moment a text node is edited in place: that is what Inspect element does.
     * The drawer merge runs in their browser too, so it must replace a text node, never edit it (found in the browser with a view-only user).
     */
    public function test_the_drawer_merge_never_edits_a_text_node_in_place(): void
    {
        $js = file_get_contents(resource_path('views/admin/sheet/_live-drawer-js.blade.php'));
        $js = preg_replace('~//[^\n]*~', '', $js);   // what the comments say about it is not code

        $this->assertDoesNotMatchRegularExpression('~\.(nodeValue|data)\s*=(?!=)|\.(appendData|insertData|replaceData|deleteData|splitText)\s*\(~', $js);
        $this->assertStringContainsString('document.createTextNode', $js, 'a changed text node is swapped for a new one');
    }

    public function test_the_drawer_of_a_removed_stay_is_404(): void
    {
        [$stay] = $this->full();
        $viewer = $this->user();
        $url = route('admin.sheet.stays.show', $stay);
        $stay->delete();

        $this->actingAs($viewer)->withSession([TwoFactor::SESSION => $viewer->id])->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertNotFound();
    }
}
