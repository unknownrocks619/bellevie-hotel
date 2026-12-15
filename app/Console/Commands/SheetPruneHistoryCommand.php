<?php

namespace App\Console\Commands;

use App\Models\Sheet\SyncRun;
use Illuminate\Console\Command;

class SheetPruneHistoryCommand extends Command
{
    protected $signature = 'sheet:prune-history {--keep=500 : how many runs of each direction (pull / push) to keep}';
    protected $description = 'Keep only the newest Google Sheet sync runs (and their changes) so the history does not grow without end';

    public function handle(): int
    {
        $keep = max(1, (int) $this->option('keep'));
        $gone = SyncRun::prune($keep);
        $this->info("Kept the newest {$keep} runs of each direction; removed {$gone['runs']} runs and {$gone['changes']} changes.");

        return self::SUCCESS;
    }
}
