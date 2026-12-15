<?php

namespace App\Console\Commands;

use App\Services\Sheet\DayCloser;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SheetCloseDayCommand extends Command
{
    protected $signature = 'sheet:close-day {--scheduled : close what is due (does nothing while the automatic close is off)} {--date= : close this business date (YYYY-MM-DD) now}';
    protected $description = 'Close a business day of the Client Sheet (night audit): freeze its figures and run the checks';

    public function handle(DayCloser $closer): int
    {
        if ($date = $this->option('date')) {
            try {
                $close = $closer->close(Carbon::parse($date), null, 'manual');
            } catch (\Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            $this->info('Closed ' . $close->business_date->format('d M Y') . ': ' . $close->issues . ' check(s) to review.');

            return self::SUCCESS;
        }

        $made = $closer->runDue();
        if (!$this->option('scheduled')) {
            $this->info($made ? 'Closed ' . count($made) . ' day(s): ' . collect($made)->map(fn ($c) => $c->business_date->format('d M'))->implode(', ') : (DayCloser::enabled() ? 'Nothing is due.' : 'The automatic close is off.'));
        }

        return self::SUCCESS;
    }
}
