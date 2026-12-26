<?php

namespace Tests\Feature\Inventory;

use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Services\Inventory\StockPoster;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Inventory tests run against bellevie_claude_test, a copy of the dev schema
 * (see tests/Support/clone-schema.php), each inside a rolled-back transaction.
 */
abstract class InventoryTestCase extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function superAdmin(): User
    {
        return $this->user('super_admin');
    }

    protected function staff(array $permissions = []): User
    {
        // As the migration does for real staff: the "New: …" ticks and "Edit units" go with what the role could already do.
        static $convert = null;
        $convert ??= require database_path('migrations/2026_12_26_000002_add_stock_entry_and_unit_permissions.php');

        return $this->user('staff', $convert::convert($permissions));
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid('inv') . '@example.test',
            'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    protected function loc(string $name): InvLocation
    {
        return InvLocation::where('name', $name)->firstOrFail();
    }

    protected function setting(string $key, mixed $value): void
    {
        Setting::set($key, $value, 'inventory');
    }

    /** A liquor item: Black Label 750 ml by default. */
    protected function liquor(array $attrs = []): InvItem
    {
        return InvItem::create($attrs + [
            'category_id' => InvCategory::where('group', 'liquor')->value('id'),
            'name' => 'Black Label 750 ml', 'base_unit' => 'ml',
            'purchase_unit_name' => 'Case of 12', 'purchase_unit_factor' => 9000,
            'count_unit_name' => 'Bottle', 'count_unit_factor' => 750,
            'is_liquor' => true, 'bottle_ml' => 750, 'peg_small_ml' => 30, 'peg_large_ml' => 60,
            'spillage_pct' => 2.5, 'reorder_level' => 6, 'par_level' => 18,
        ]);
    }

    /** A food item sold by weight: rice in grams, counted in kg. */
    protected function food(array $attrs = []): InvItem
    {
        return InvItem::create($attrs + [
            'category_id' => InvCategory::where('group', 'food')->value('id'),
            'name' => 'Basmati rice', 'base_unit' => 'g',
            'purchase_unit_name' => 'Bag 25 kg', 'purchase_unit_factor' => 25000,
            'count_unit_name' => 'kg', 'count_unit_factor' => 1000,
            'reorder_level' => 50, 'par_level' => 150,
        ]);
    }

    /** Post an entry dated $daysAgo with one line of $base. */
    protected function entry(string $type, InvItem $item, float $base, int $daysAgo, ?string $from = null, ?string $to = null, array $line = []): InvDocument
    {
        $doc = InvDocument::create(['type' => $type, 'number' => InvDocument::nextNumber($type), 'status' => 'draft',
            'doc_date' => now()->subDays($daysAgo)->toDateString(),
            'from_location_id' => $from ? $this->loc($from)->id : null, 'to_location_id' => $to ? $this->loc($to)->id : null]);
        $doc->lines()->create($line + ['item_id' => $item->id, 'qty_entered' => $base, 'unit' => 'base', 'unit_factor' => 1, 'qty' => $base, 'unit_price' => 0.2]);
        return app(StockPoster::class)->post($doc, $this->superAdmin());
    }
}
