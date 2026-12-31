<?php

namespace Database\Seeders\DocsDemo;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Models\Sheet\Room;
use App\Services\Engineering\Jobs;
use App\Services\Inventory\PurchaseReceiver;
use App\Services\Inventory\StockPoster;

/**
 * Engineering: machines in rooms and other places, their history, parts and warranties, regular checks, open problems,
 * and pieces bought into the Engineering store (some still waiting for details). Runs last, so earlier records keep their ids.
 */
class Engineering
{
    /** @var array<string, InvItem> */
    private array $items = [];

    /** @var array<string, InvSupplier> */
    private array $suppliers = [];

    private InvLocation $store;

    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $d = $this->demo;
        // the front desk may send a problem to Engineering, and nothing else there
        $front = $d->get('front');
        $front->update(['permissions' => array_values(array_unique(array_merge($front->permissions ?? [], ['engineering.report'])))]);

        $d->at(-460, '09:00', fn () => $d->as($d->get('owner'), fn () => $this->catalogue()));
        $this->airConditioner();
        $this->otherMachines();
        $this->otherProblems();
        $this->purchases();
    }

    private function catalogue(): void
    {
        $this->store = InvLocation::where('type', 'engineering')->orderBy('id')->firstOrFail();

        $n = 0;
        foreach (['cooling' => ['Demo Cooling Supplies', 'Kit Example'], 'screens' => ['Example Electronics', 'Ash Placeholder'], 'water' => ['Placeholder Water Systems', 'Rae Specimen']] as $key => [$name, $contact]) {
            $n++;
            $this->suppliers[$key] = InvSupplier::create([
                'name' => $name, 'contact_person' => $contact, 'phone' => '+000 000 05' . str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'email' => "service{$n}@supplier.example.test",
                'currency' => 'USD', 'address' => $n . ' Workshop Road, Sampleville', 'is_active' => true,
            ]);
        }

        $category = InvCategory::firstOrCreate(['name' => 'Engineering spares'], ['group' => 'other', 'sort_order' => 90, 'is_active' => true]);
        foreach (['fan' => ['Air conditioner fan motor', 'DEMO-E01', 'cooling'], 'tv' => ['Television 43 inch', 'DEMO-E02', 'screens']] as $key => [$name, $sku, $supplier]) {
            $this->items[$key] = InvItem::create([
                'category_id' => $category->id, 'name' => $name, 'sku' => $sku, 'base_unit' => 'pcs', 'count_unit_name' => 'pcs', 'count_unit_factor' => 1,
                'purchase_unit_name' => 'pcs', 'purchase_unit_factor' => 1, 'reorder_level' => 0, 'par_level' => 0,
                'default_supplier_id' => $this->suppliers[$supplier]->id, 'keeps_record' => true, 'is_active' => true,
            ]);
        }
    }

    /** The story the guide follows: one air conditioner with a repair under warranty, and the same problem back today. */
    private function airConditioner(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');

        // two spare fan motors, bought with their make and warranty on the order
        $this->bought('cooling', 'fan', 2, 65, -200, -196, 'Demo Motors', 'FM-20', 12);
        [$first, $second] = Asset::inStock()->where('item_id', $this->items['fan']->id)->orderBy('id')->get()->all();
        $d->at(-195, '11:00', fn () => $d->as($owner, function () use ($first, $second) {
            $first->update(['serial' => 'DEMO-FM-001']);
            $second->update(['serial' => 'DEMO-FM-002']);
        }));

        $ac = $this->machine(-305, 'Air conditioner', 'Demo Cool', 'AC-12', 'DEMO-AC-001', 'cooling', 420, 12, 'G14', null);

        $noise = $this->problem(-150, '14:10', $ac, 'Noise', 'Rattling when the fan is on high.', 'guest');
        $this->finish($noise, -150, '16:00', ['done_note' => 'Tightened the cover and cleaned the fan.', 'done_by_name' => 'Sam Technician']);

        $warm = $this->problem(-120, '09:20', $ac, 'Not cooling', 'Blowing warm air.', 'staff');
        $this->finish($warm, -120, '12:30', [
            'done_note' => 'The fan motor had burnt out. Fitted a new one.', 'part_stock_id' => $first->id, 'done_by_name' => 'Sam Technician', 'cost' => 15,
        ]);

        // and it is back: the room is free, so it is blocked until the job is finished
        $back = $d->at(0, '09:10', fn () => $d->as($d->get('front'), fn () => Jobs::report([
            'asset_id' => $ac->id, 'fault' => 'Not cooling', 'details' => 'Warm air again since last night.', 'noticed_by' => 'guest', 'block_room' => true,
        ], $d->get('front'))['job']));
        $this->photos($back, ['ac-front.jpg', 'ac-display.jpg']);
        $d->keep('engAc', $ac);
        $d->keep('engAcJob', $back);
    }

    private function otherMachines(): void
    {
        $d = $this->demo;

        // warranty ending within the month
        $this->machine(-345, 'Television 43 inch', 'Example Vision', 'EV-43', 'DEMO-TV-203', 'screens', 210, 12, '203', null);

        // checked every three months: the last one was long enough ago to be overdue
        $filter = $this->machine(-400, 'Water filter machine', 'Demo Aqua', 'DA-3', 'DEMO-WF-01', 'water', 260, 12, null, 'Kitchen', 3);
        foreach ([[-185, 'Changed the two cartridges.'], [-96, 'Changed the two cartridges and cleaned the tank.']] as [$day, $note]) {
            $d->at($day, '10:30', fn () => $d->as($d->get('owner'), fn () => Jobs::checkDone($filter, ['done_note' => $note, 'done_by_name' => 'Sam Technician', 'cost' => 18], $d->get('owner'))));
        }
        $d->keep('engFilter', $filter);

        $generator = $this->machine(-520, 'Generator', 'Sample Power', 'SP-30', 'DEMO-GEN-01', null, 3900, 12, null, 'Back yard', 6);
        $d->at(-178, '08:00', fn () => $d->as($d->get('owner'), fn () => Jobs::checkDone($generator, ['done_note' => 'Oil and filters changed. Test run for one hour.', 'done_by_name' => 'Sam Technician', 'cost' => 60], $d->get('owner'))));

        $this->machine(-500, 'Water heater', 'Demo Heat', 'DH-80', 'DEMO-WH-105', null, 180, 0, '105', null);

        $router = $this->machine(-200, 'Wi-Fi router', 'Example Net', 'EN-500', 'DEMO-RTR-01', 'screens', 95, 24, null, 'Reception');
        $d->keep('engRouter', $router);
    }

    private function otherProblems(): void
    {
        $d = $this->demo;
        $front = $d->get('front');

        // nothing listed for it, and the room has a guest, so it stays open for sale
        $d->at(-1, '16:40', fn () => $d->as($front, fn () => Jobs::report([
            'room_id' => Room::where('number', '202')->firstOrFail()->id, 'fault' => 'Leaking', 'details' => 'Water under the washbasin.', 'noticed_by' => 'guest',
        ], $front)));

        $d->at(0, '10:45', fn () => $d->as($front, fn () => Jobs::report([
            'asset_id' => $d->get('engRouter')->id, 'fault' => 'No internet', 'details' => 'Lobby Wi-Fi keeps dropping.', 'noticed_by' => 'staff',
        ], $front)));
    }

    /** Pieces waiting for details, and an order still on its way. */
    private function purchases(): void
    {
        $d = $this->demo;

        // make and model known from the order; serial numbers and warranty still to do
        $this->bought('screens', 'tv', 3, 180, -6, -1, 'Example Vision', 'EV-43', null);

        // bought without an order: nothing is known yet
        $d->at(-2, '15:00', fn () => $d->as($d->get('owner'), function () use ($d) {
            $item = $this->items['fan'];
            $doc = InvDocument::create([
                'type' => 'purchase', 'number' => InvDocument::nextNumber('purchase'), 'status' => 'draft', 'doc_date' => today()->toDateString(), 'created_by' => $d->get('owner')->id,
                'to_location_id' => $this->store->id, 'supplier_id' => $this->suppliers['cooling']->id, 'bill_number' => 'DEMO-BILL-2003', 'notes' => 'Spare bought in town.',
            ]);
            $doc->lines()->create([
                'item_id' => $item->id, 'qty_entered' => 1, 'unit' => 'count', 'unit_name' => $item->unitLabel('count'), 'unit_factor' => 1, 'qty' => 1, 'unit_price' => 70,
            ]);
            app(StockPoster::class)->post($doc, $d->get('owner'));
        }));

        $d->keep('engOpenOrder', $this->order('cooling', 'fan', 4, 62, -1, 5, 'Demo Motors', null, null, 'Spares before the hot season.'));
    }

    // ------------------------------------------------------------------ helpers

    private function machine(int $day, string $type, string $make, string $model, string $serial, ?string $supplier, float $price, int $months, ?string $room, ?string $place, ?int $every = null): Asset
    {
        $d = $this->demo;

        return $d->at($day, '10:00', fn () => $d->as($d->get('owner'), function () use ($d, $type, $make, $model, $serial, $supplier, $price, $months, $room, $place, $every) {
            $asset = new Asset([
                'type' => $type, 'make' => $make, 'model' => $model, 'serial' => $serial, 'no_serial' => false,
                'supplier_id' => $supplier ? $this->suppliers[$supplier]->id : null, 'bought_on' => today(), 'price' => $price,
                'check_every_months' => $every, 'next_check_on' => $every ? today()->addMonthsNoOverflow($every) : null, 'created_by' => $d->get('owner')->id,
            ]);
            $asset->setWarranty($months, today());
            $asset->save();
            Jobs::move($asset, $room ? Room::where('number', $room)->firstOrFail()->id : null, $place, $d->get('owner'));

            return $asset;
        }));
    }

    private function problem(int $day, string $time, Asset $machine, string $fault, string $details, string $noticed): Job
    {
        $d = $this->demo;

        return $d->at($day, $time, fn () => $d->as($d->get('front'), fn () => Jobs::report([
            'asset_id' => $machine->id, 'fault' => $fault, 'details' => $details, 'noticed_by' => $noticed,
        ], $d->get('front'))['job']));
    }

    private function finish(Job $job, int $day, string $time, array $data): void
    {
        $d = $this->demo;
        $d->at($day, $time, fn () => $d->as($d->get('owner'), fn () => Jobs::finish($job, $data, $d->get('owner'))));
    }

    /** Photo records only: nothing is uploaded, and the screenshot steps draw stand-in pictures over them. */
    private function photos(Job $job, array $names): void
    {
        foreach ($names as $n => $name) {
            $job->photos()->create([
                'stage' => 'report', 'public_id' => 'demo/engineering/' . pathinfo($name, PATHINFO_FILENAME), 'resource_type' => 'image', 'format' => 'jpg',
                'original_name' => $name, 'bytes' => 120000 + $n, 'uploaded_by' => $job->reported_by,
            ]);
        }
    }

    /** An order into the Engineering store, sent and received in full. */
    private function bought(string $supplier, string $item, int $qty, float $price, int $day, int $received, ?string $make, ?string $model, ?int $months): void
    {
        $d = $this->demo;
        $po = $this->order($supplier, $item, $qty, $price, $day, $received, $make, $model, $months, 'For Engineering.');
        $d->at($received, '12:00', fn () => $d->as($d->get('owner'), function () use ($d, $po) {
            $po = $po->fresh();
            app(PurchaseReceiver::class)->receive($po, ['doc_date' => today()->toDateString(), 'bill_number' => 'DEMO-BILL-' . $po->id . '00'],
                $po->lines->mapWithKeys(fn ($l) => [$l->id => ['arrived' => $l->qty_entered, 'unit' => 'purchase', 'rejected' => 0]])->all(), $d->get('owner'));
        }));
    }

    private function order(string $supplier, string $item, int $qty, float $price, int $day, int $expected, ?string $make, ?string $model, ?int $months, string $notes): InvPurchaseOrder
    {
        $d = $this->demo;

        return $d->at($day, '09:30', fn () => $d->as($d->get('owner'), function () use ($d, $supplier, $item, $qty, $price, $expected, $make, $model, $months, $notes) {
            $po = InvPurchaseOrder::create([
                'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => $this->suppliers[$supplier]->id, 'location_id' => $this->store->id, 'status' => 'draft',
                'order_date' => today()->toDateString(), 'expected_date' => $d->date($expected), 'notes' => $notes, 'created_by' => $d->get('owner')->id,
                'prices_include_tax' => InvPurchaseOrder::pricesIncludeTaxByDefault(),
            ]);
            $stock = $this->items[$item];
            [$amount, $tax] = InvPurchaseOrder::lineAmounts($qty, $price, 0, 0, (bool) $po->prices_include_tax);
            $po->lines()->create([
                'item_id' => $stock->id, 'qty_entered' => $qty, 'unit' => 'purchase', 'unit_name' => $stock->unitLabel('purchase'), 'unit_factor' => 1, 'qty' => $qty,
                'unit_price' => $price, 'discount_pct' => 0, 'tax_rate' => 0, 'amount' => $amount, 'tax_amount' => $tax,
                'eng_make' => $make, 'eng_model' => $model, 'eng_warranty_months' => $months,
            ]);
            $po->recalculateTotal();
            $po->submit($d->get('owner'));

            return $po->fresh();
        }));
    }
}
