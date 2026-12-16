<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Edit stay details → Company: anyone who may edit can ADD a company; changing or clearing one needs sheet.edit_company. */
class StayCompanyPermissionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-14 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(array $perms, string $role = 'staff'): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('cp') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function company(string $name): Company
    {
        return Company::create(['name' => $name . ' ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
    }

    private function stay(?Company $company = null): Stay
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => '202']);

        return Stay::create(['room_id' => $room->id, 'guest_name' => 'Sera K', 'arrival_date' => '2026-12-12', 'rate' => 80, 'status' => 'in_house', 'pax' => 1, 'company_id' => $company?->id]);
    }

    private function save(User $u, Stay $s, ?Company $company)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->put(route('admin.sheet.stays.update', $s), [
            'guest_name' => $s->guest_name, 'pax' => 1, 'arrival_date' => '2026-12-12', 'rate' => 80, 'company_id' => $company?->id ?? '',
        ]);
    }

    public function test_it_is_its_own_permission_in_the_staff_matrix(): void
    {
        $this->assertArrayHasKey('edit_company', \App\Support\Permissions::EXTRAS['sheet']);
    }

    public function test_without_the_permission_a_company_can_be_added_but_not_changed_or_cleared(): void
    {
        $staff = $this->user(['sheet.view', 'sheet.edit']);
        $msf = $this->company('MSF');
        $tmb = $this->company('TMB');

        // empty -> add: allowed
        $s = $this->stay();
        $this->save($staff, $s, $msf)->assertSessionHas('success');
        $this->assertSame($msf->id, $s->fresh()->company_id);

        // set -> other company: ignored, everything else still saves
        $this->save($staff, $s, $tmb)->assertSessionHas('success');
        $this->assertSame($msf->id, $s->fresh()->company_id);

        // set -> Individual: ignored
        $this->save($staff, $s, null)->assertSessionHas('success');
        $this->assertSame($msf->id, $s->fresh()->company_id);
    }

    public function test_with_the_permission_and_for_super_admin_a_company_can_be_changed_and_cleared(): void
    {
        $msf = $this->company('MSF');
        $tmb = $this->company('TMB');
        $s = $this->stay($msf);

        $editor = $this->user(['sheet.view', 'sheet.edit', 'sheet.edit_company']);
        $this->save($editor, $s, $tmb)->assertSessionHas('success');
        $this->assertSame($tmb->id, $s->fresh()->company_id);
        $this->save($editor, $s, null)->assertSessionHas('success');
        $this->assertNull($s->fresh()->company_id);

        $this->save($this->user([], 'super_admin'), $s, $msf)->assertSessionHas('success');
        $this->assertSame($msf->id, $s->fresh()->company_id);
    }

    public function test_the_company_box_is_read_only_only_when_a_company_is_set_and_the_permission_is_missing(): void
    {
        $staff = $this->user(['sheet.view', 'sheet.edit']);
        $set = $this->stay($this->company('MSF'));
        $none = $this->stay();
        $show = fn (User $u, Stay $s) => $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.stays.show', $s))->assertOk();

        $show($staff, $set)->assertSee('needs the “Change or remove a guest', false);
        $show($staff, $none)->assertDontSee('needs the “Change or remove a guest', false);
        $show($this->user(['sheet.view', 'sheet.edit', 'sheet.edit_company']), $set)->assertDontSee('needs the “Change or remove a guest', false);
    }
}
