<?php

namespace App\Console\Commands;

use App\Services\Sheet\SheetPush;
use App\Services\Sheet\SyncException;
use Illuminate\Console\Command;

class SheetPushCommand extends Command
{
    protected $signature = 'sheet:push {--scheduled : run quietly: nothing to do unless the push is on / in preview and something is waiting}';
    protected $description = 'Send the changes staff made in the Client Sheet to the client\'s Google Sheet (system → sheet)';

    public function handle(SheetPush $push): int
    {
        try {
            $run = $push->run($this->option('scheduled') ? 'schedule' : 'command');
        } catch (SyncException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if (!$run) {
            $this->option('scheduled') || $this->line('Nothing is waiting to be sent (or the push is switched off).');

            return self::SUCCESS;
        }
        $this->{$run->status === 'ok' ? 'info' : 'error'}(ucfirst($run->status) . ': ' . $run->message);

        return $run->status === 'ok' ? self::SUCCESS : self::FAILURE;
    }
}
