<?php

namespace App\Console\Commands;

use App\Services\Sheet\SyncConnectionTest;
use Illuminate\Console\Command;

/** Same as the "Test connection" button, for the terminal, with the seconds each step took (finds where a slow sync waits). */
class SheetTestCommand extends Command
{
    protected $signature = 'sheet:test {sheet? : Google Sheet link or id (default: the saved one)}';
    protected $description = 'Check the key, the Google Sheet address, the sign-in and the download, with timings. Changes nothing.';

    public function handle(SyncConnectionTest $test): int
    {
        $this->line('PHP ' . PHP_VERSION . ' · curl ' . (curl_version()['version'] ?? '?') . ' · ' . (curl_version()['ssl_version'] ?? '?') . ' · ' . php_sapi_name());
        $result = $test->run($this->argument('sheet'));
        foreach ($result['steps'] as $st) {
            $line = ($st['ok'] ? '  ✓ ' : '  ✗ ') . $st['label'] . '  (' . $st['seconds'] . ' s)';
            $st['ok'] ? $this->line($line) : $this->error($line);
            $st['detail'] && $this->line('      ' . $st['detail']);
        }
        $result['ok'] ? $this->info('The connection works. Nothing was changed.') : $this->error('The connection does not work yet.');

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
