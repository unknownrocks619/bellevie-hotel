<?php

namespace App\Console\Commands;

use App\Services\Sheet\SheetSeeder;
use Illuminate\Console\Command;
use RuntimeException;

class SheetSeedCommand extends Command
{
    protected $signature = 'sheet:seed {file? : path to the .xlsx workbook} {--apply : write it (without this only a summary is shown)} {--remove : delete everything this loader created earlier}';
    protected $description = 'Load the client Excel workbook into the Client Sheet, or remove what a previous load created';

    public function handle(SheetSeeder $seeder): int
    {
        if ($this->option('remove')) {
            $out = $seeder->remove();
            $this->info('Removed: ' . ($out['removed'] ? json_encode($out['removed']) : 'nothing'));
            $out['kept'] && $this->warn('Kept (staff data on them): ' . json_encode($out['kept']));

            return self::SUCCESS;
        }

        $file = $this->argument('file');
        if (!$file) {
            $this->error('Give the path of the .xlsx file.');

            return self::INVALID;
        }

        try {
            $p = $seeder->preview($file);
            $this->table(['Buildings', 'Floors', 'Rooms', 'Blocked', 'Guests', 'Checked out', 'Companies', 'Payments', 'Charges', 'Factures'], [[$p['buildings'], $p['floors'], $p['rooms'], $p['blocked'], $p['stays'], $p['checked_out'], count($p['companies']), $p['payments'], $p['charges'], $p['factures']]]);
            foreach ($p['due_mismatch'] as $m) {
                $this->warn("AMT DUE differs: {$m}");
            }
            foreach ($p['warnings'] as $w) {
                $this->line("Note: {$w}");
            }
            if (!$this->option('apply')) {
                $this->comment('Nothing written. Add --apply to load it.');

                return self::SUCCESS;
            }
            $r = $seeder->seed($file);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Loaded batch ' . $r['batch'] . ': ' . json_encode(array_filter($r['created'])));
        foreach ($r['skipped'] as $s) {
            $this->warn("Skipped: {$s}");
        }

        return self::SUCCESS;
    }
}
