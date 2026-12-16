<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\Sheet\HandoverList;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** "A & B" in the sheet gives a main guest and a person: everywhere a guest is searched or listed, the person counts too. */
class StayPeopleNamesTest extends TestCase
{
    use DatabaseTransactions;

    private Company $acme;
    private Stay $stay;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-16 10:00:00');
        $b = Building::create(['name' => 'BV' . uniqid(), 'is_active' => true, 'sort_order' => 1]);
        $room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => '101']);
        $this->acme = Company::create(['name' => 'ACME ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $this->stay = Stay::create(['room_id' => $room->id, 'company_id' => $this->acme->id, 'guest_name' => 'Jean Dupont', 'guest_initials' => 'Mr', 'pax' => 2, 'arrival_date' => '2026-12-12', 'rate' => 100, 'status' => 'in_house']);
        $this->stay->people()->create(['name' => 'Marie Curie', 'initials' => 'Mrs']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('pn') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    public function test_the_hand_over_list_shows_everyone_in_the_room_the_way_the_excel_sheet_does(): void
    {
        $row = app(HandoverList::class)->rows(today())->firstWhere('id', $this->stay->id);

        $this->assertSame('Mr Jean Dupont & Mrs Marie Curie', $row['name']);
    }

    public function test_a_company_statement_finds_the_stay_by_the_other_person(): void
    {
        $rows = fn (string $q) => collect($this->act($this->admin())->get(route('admin.sheet.companies.show', [$this->acme, 'q' => $q, 'status' => 'all']))->assertOk()->viewData('rows')->items())->map(fn ($r) => $r['stay']->id)->all();

        $this->assertSame([$this->stay->id], $rows('curie'), 'the person is searchable');
        $this->assertSame([$this->stay->id], $rows('dupont'), 'and so is the main guest');
        $this->assertSame([], $rows('nobody'));
    }

    public function test_an_invoice_of_the_stay_is_found_by_the_other_person(): void
    {
        $i = Invoice::create(['type' => 'stay', 'issue_date' => '2026-12-12', 'items' => [], 'subtotal' => 320, 'total' => 320, 'discount' => 0, 'service_charge' => 0, 'service_charge_rate' => 0, 'tax' => 0, 'tax_rate' => 0]);
        $i->stays()->attach($this->stay->id, ['amount' => 320, 'days' => 3, 'room_amount' => 300, 'charges' => json_encode(['resto' => 20])]);
        $ids = fn (string $q) => collect($this->act($this->admin())->get(route('admin.invoices.index', ['search' => $q]))->assertOk()->viewData('invoices')->items())->pluck('id')->all();

        $this->assertSame([$i->id], $ids('Curie'));
        $this->assertSame([$i->id], $ids('Dupont'));
        $this->assertSame([], $ids('Nobody Atall'));
    }
}
