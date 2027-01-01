<?php

namespace Database\Seeders;

use App\Models\Eng\Asset;
use App\Models\Setting;
use App\Services\Engineering\EngineeringSettings;
use Illuminate\Database\Seeder;

/**
 * The equipment the hotel already had when Engineering started, from the list the hotel gave (31 Dec 2026). Each one is added
 * as a machine with no room or place. Three names on that list are complaints rather than machines: "Drainage smell" and
 * "Humidity" go into the kinds of problem (Engineering setup), and "Water leakage" is the "Leaking" already there.
 * Safe to run again: a machine of that name (retired ones too) or a kind already listed is not added twice.
 *
 *     php artisan db:seed --class=EngineeringEquipmentSeeder
 */
class EngineeringEquipmentSeeder extends Seeder
{
    /** By the list's sections, which a machine has no field for. Spelling tidied; "DjOnter" kept as written. */
    public const EQUIPMENT = [
        'AC' => ['Air conditioner', 'DjOnter'],
        'Electrical' => ['Switches', 'Light bulbs', 'MCB', 'Cable', 'Generator', 'Sound system (conference / bar)', 'Kitchen materials'],
        'Electronics' => ['TV', 'Telephone'],
        'Plumbing' => [
            'Toilet seat cover', 'Shower head', 'Waste basin', 'Single mixer', 'Shower mixer', 'Floor trap', 'Hot water flexible pipe',
            'General flexible pipe', 'Water heater (geyser)', 'Shower panel', 'Septic chamber', 'RO machine', 'Swimming pool',
        ],
        'Civil' => ['Tiles', 'Paint'],
        'Furniture' => ['Door', 'Bed', 'Door handle'],
        'Internet' => ['Internet'],
        'Gym' => ['Gym equipment'],
    ];

    /** Added to the hotel's own kinds of problem, ahead of a closing "Other". */
    public const PROBLEMS = ['Drainage smell', 'Humidity'];

    public function run(): void
    {
        // machines, not parts fitted in one and not pieces of a stock item
        $have = Asset::query()->whereNull('parent_id')->whereNull('item_id')->pluck('type')
            ->map(fn (string $t) => mb_strtolower(trim($t)))->flip();
        $added = 0;

        foreach (self::EQUIPMENT as $names) {
            foreach ($names as $name) {
                if (!$have->has(mb_strtolower($name))) {
                    Asset::create(['type' => $name]);
                    $added++;
                }
            }
        }

        $problems = $this->addProblems();
        $this->command?->info("Engineering equipment: {$added} added. Kinds of problem: {$problems} added.");
    }

    private function addProblems(): int
    {
        $list = EngineeringSettings::faults();
        $have = array_map('mb_strtolower', $list);
        $new = array_values(array_filter(self::PROBLEMS, fn (string $p) => !in_array(mb_strtolower($p), $have, true)));

        if ($new) {
            $at = mb_strtolower(end($list)) === 'other' ? count($list) - 1 : count($list);
            array_splice($list, $at, 0, $new);
            Setting::set(EngineeringSettings::FAULTS, json_encode($list, JSON_UNESCAPED_UNICODE), EngineeringSettings::GROUP);
        }

        return count($new);
    }
}
