<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\InvPurchaseOrder;
use App\Models\User;
use App\Services\Inventory\StockPoster;
use App\Support\DepartmentLimit;

/** Who is limited, and which records are theirs. */
class DepartmentLimitTest extends DepartmentLimitTestCase
{
    public function test_a_super_admin_and_a_person_without_the_tick_are_not_limited(): void
    {
        $unticked = $this->staff(['inventory_stock.view']);
        $unticked->departments()->sync([$this->loc('Kitchen')->id]);

        foreach ([$this->superAdmin(), $unticked] as $user) {
            $limit = DepartmentLimit::for($user);
            $this->assertFalse($limit->active());
            $this->assertNull($limit->ids());
            $this->assertTrue($limit->has($this->loc('Bar')->id));
        }
    }

    public function test_a_ticked_person_is_limited_to_their_departments(): void
    {
        $limit = DepartmentLimit::for($this->limited(['Kitchen', 'Banquet']));

        $this->assertTrue($limit->active());
        $this->assertEqualsCanonicalizing([$this->loc('Kitchen')->id, $this->loc('Banquet')->id], $limit->ids());
        $this->assertTrue($limit->has($this->loc('Kitchen')->id));
        $this->assertFalse($limit->has($this->loc('Bar')->id));
        $this->assertFalse($limit->has($this->loc('Main Store')->id));
        $this->assertTrue($limit->mayUse($this->loc('Main Store')->id), 'a store may be named on a form');
        $this->assertFalse($limit->mayUse($this->loc('Bar')->id));
        $this->assertNull($limit->only());
        $this->assertSame($this->loc('Bar')->id, DepartmentLimit::for($this->limited(['Bar']))->only());
    }

    public function test_ticked_with_no_department_sees_nothing(): void
    {
        $this->order(['Kitchen' => ['Flour', 100]]);
        $this->draft('wastage', 'Kitchen', null, ['Flour' => null]);
        $limit = DepartmentLimit::for($this->limited([]));

        $this->assertTrue($limit->active());
        $this->assertSame([], $limit->ids());
        $this->assertSame(0, $limit->orders(InvPurchaseOrder::query())->count());
        $this->assertSame(0, $limit->documents(InvDocument::query())->count());
        $this->assertSame(0, $limit->ownedOrders(InvPurchaseOrder::query())->count());
        $this->assertSame(0, $limit->ownedDocuments(InvDocument::query())->count());
    }

    public function test_an_order_is_seen_when_any_line_is_theirs_and_owned_only_when_all_are(): void
    {
        $mine = $this->order(['Kitchen' => ['Flour', 100]]);
        $shared = $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 200]]);
        $theirs = $this->order(['Bar' => ['Lemons', 200]]);
        $store = $this->order(['' => ['Sugar', 50]]);
        $delivered = $this->order(['' => ['Salt', 10]], 'Kitchen');
        $limit = DepartmentLimit::for($this->limited(['Kitchen']));

        $this->assertEqualsCanonicalizing([$mine->id, $shared->id, $delivered->id], $limit->orders(InvPurchaseOrder::query())->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$mine->id, $delivered->id], $limit->ownedOrders(InvPurchaseOrder::query())->pluck('id')->all());
        foreach ([[$mine, true, true], [$shared, true, false], [$theirs, false, false], [$store, false, false], [$delivered, true, true]] as [$po, $sees, $owns]) {
            $this->assertSame($sees, $limit->sees($po), "sees {$po->number}");
            $this->assertSame($owns, $limit->owns($po), "owns {$po->number}");
        }
    }

    public function test_entries_follow_the_department_they_are_for(): void
    {
        $toKitchen = $this->draft('issue', 'Main Store', 'Kitchen', ['Flour' => null]);
        $toBar = $this->draft('issue', 'Main Store', 'Bar', ['Lemons' => null]);
        $waste = $this->draft('wastage', 'Kitchen', null, ['Flour' => null]);
        $across = $this->draft('transfer', 'Kitchen', 'Bar', ['Flour' => null]);
        $storeCount = $this->draft('count', 'Main Store', null, ['Flour' => null]);
        $shared = $this->draft('purchase', null, 'Main Store', ['Flour' => 'Kitchen', 'Lemons' => 'Bar']);
        $mine = $this->draft('purchase', null, 'Main Store', ['Flour' => 'Kitchen']);
        $limit = DepartmentLimit::for($this->limited(['Kitchen']));

        $cases = [
            [$toKitchen, true, true], [$toBar, false, false], [$waste, true, true], [$across, true, false],
            [$storeCount, false, false], [$shared, true, false], [$mine, true, true],
        ];
        foreach ($cases as [$doc, $sees, $owns]) {
            $this->assertSame($sees, $limit->sees($doc), "sees {$doc->number}");
            $this->assertSame($owns, $limit->owns($doc), "owns {$doc->number}");
        }
        $this->assertEqualsCanonicalizing(
            [$toKitchen->id, $waste->id, $across->id, $shared->id, $mine->id],
            $limit->documents(InvDocument::query())->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$toKitchen->id, $waste->id, $mine->id],
            $limit->ownedDocuments(InvDocument::query())->pluck('id')->all());
    }

    public function test_the_reversal_of_a_shared_delivery_stays_hidden(): void
    {
        $shared = $this->posted($this->draft('purchase', null, 'Main Store', ['Flour' => 'Kitchen', 'Lemons' => 'Bar']));
        $reversal = app(StockPoster::class)->reverse($shared, $this->superAdmin(), 'wrong bill');
        $mine = $this->posted($this->draft('purchase', null, 'Main Store', ['Flour' => 'Kitchen']));
        $myReversal = app(StockPoster::class)->reverse($mine, $this->superAdmin(), 'wrong bill');
        $limit = DepartmentLimit::for($this->limited(['Kitchen']));

        $this->assertFalse($limit->sees($reversal));
        $this->assertTrue($limit->sees($myReversal));
        $ids = $limit->documents(InvDocument::query()->where('type', 'reversal'))->pluck('id')->all();
        $this->assertContains($myReversal->id, $ids);
        $this->assertNotContains($reversal->id, $ids);
    }

    public function test_trimming_drops_other_departments_lines_and_totals_only_what_is_left(): void
    {
        $po = $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 200]]);
        $this->assertSame(3000.0, $po->total);

        $this->assertTrue(DepartmentLimit::for($this->limited(['Kitchen']))->trim($po));

        $this->assertCount(1, $po->lines);
        $this->assertSame(1000.0, (float) $po->total);
        $this->assertSame(1000.0, (float) $po->subtotal);
        $this->assertSame(3000.0, (float) InvPurchaseOrder::find($po->id)->total, 'nothing is saved');
    }

    /* ---------- the staff page ---------- */

    private function save(User $staff, array $extra)
    {
        return $this->actingAs($this->superAdmin())->put(route('admin.staff.update', $staff), $extra + [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'staff', 'is_active' => 1,
        ]);
    }

    public function test_the_tick_needs_at_least_one_department(): void
    {
        $staff = $this->staff([]);

        $this->save($staff, ['permissions' => [self::TICK], 'departments' => ['']])->assertSessionHasErrors('departments');
        $this->assertNotContains(self::TICK, $staff->fresh()->permissions);
    }

    public function test_departments_are_saved_and_the_tick_does_not_give_view(): void
    {
        $staff = $this->staff([]);
        $ids = [$this->loc('Kitchen')->id, $this->loc('Bar')->id];

        $this->save($staff, ['permissions' => [self::TICK], 'departments' => array_merge([''], $ids)])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing($ids, $staff->departments()->pluck('inv_locations.id')->all());
        $this->assertContains(self::TICK, $staff->fresh()->permissions);
        $this->assertNotContains('inventory_stock.view', $staff->fresh()->permissions);

        $this->save($staff, ['permissions' => [], 'departments' => ['']])->assertSessionHasNoErrors();
        $this->assertSame([], $staff->departments()->pluck('inv_locations.id')->all());
    }

    public function test_a_store_is_not_a_department(): void
    {
        $this->save($this->staff([]), ['permissions' => [self::TICK], 'departments' => [$this->loc('Main Store')->id]])
            ->assertSessionHasErrors('departments.0');
    }

    public function test_a_new_staff_member_can_be_given_departments(): void
    {
        $this->actingAs($this->superAdmin())->post(route('admin.staff.store'), [
            'name' => 'Cook', 'email' => 'cook' . uniqid() . '@example.test', 'role' => 'staff', 'is_active' => 1,
            'password' => 'secret123', 'password_confirmation' => 'secret123',
            'permissions' => [self::TICK], 'departments' => [$this->loc('Kitchen')->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$this->loc('Kitchen')->id], User::where('name', 'Cook')->latest('id')->first()->departments()->pluck('inv_locations.id')->all());
    }
}
