<?php

namespace App\Console\Commands;

use App\Models\Sheet\SyncRun;
use Illuminate\Console\Command;

class SheetPruneHistoryCommand extends Command
{
    protected $signature = 'sheet:prune-history {--months=3 : how many months of history to keep}';
    protected $description = 'Delete Google Sheet sync history (runs and their changes) older than 3 months, so the history does not grow without end';

    public function handle(): int
    {
        $months = max(1, (int) $this->option('months'));
        $gone = SyncRun::prune($months);
        $this->info("Kept the last {$months} months; removed {$gone['runs']} runs and {$gone['changes']} changes.");

        return self::SUCCESS;
    }
}
