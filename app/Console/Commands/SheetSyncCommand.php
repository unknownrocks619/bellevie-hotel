<?php

namespace App\Console\Commands;

use App\Services\Sheet\SheetSync;
use App\Services\Sheet\SyncException;
use Illuminate\Console\Command;

class SheetSyncCommand extends Command
{
    protected $signature = 'sheet:sync {--scheduled : run only when automatic sync is set up and on} {--force : sync even if the sheet looks unchanged, and skip the safety guard}';
    protected $description = 'Bring the Client Sheet in step with the client\'s Google Sheet (one way: sheet → system)';

    public function handle(SheetSync $sync): int
    {
        if ($this->option('scheduled') && !SheetSync::automatic()) {
            return self::SUCCESS;
        }
        try {
            $run = $sync->run($this->option('scheduled') ? 'schedule' : 'command', null, (bool) $this->option('force'));
        } catch (SyncException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if (!$run) {
            $this->line('The Google Sheet has not changed since the last sync.');

            return self::SUCCESS;
        }
        $this->{$run->status === 'ok' ? 'info' : 'error'}(ucfirst($run->status) . ': ' . $run->message);

        return $run->status === 'ok' ? self::SUCCESS : self::FAILURE;
    }
}
