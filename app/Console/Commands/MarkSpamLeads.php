<?php
namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\LeadEmail;
use App\Services\SpamDetector;
use Illuminate\Console\Command;

/**
 * Runs the spam detector over website leads that are already in the system and files the junk ones in the Spam tab.
 * Only untouched website enquiries are considered: nothing won, booked, quoted, invoiced, paid or emailed.
 */
class MarkSpamLeads extends Command
{
    protected $signature = 'leads:mark-spam {--apply : Actually file them as spam (without this it only lists them)}';
    protected $description = 'Find junk website enquiries already in the system and move them to Spam';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $rows = [];

        Lead::query()->whereNull('spam_at')->where('source', 'like', 'website%')
            ->with('activities')->orderBy('id')
            ->chunkById(200, function ($leads) use (&$rows, $apply) {
                foreach ($leads as $lead) {
                    if ($lead->spamBlocker() || LeadEmail::where('lead_id', $lead->id)->exists()) {
                        continue;
                    }
                    $message = $lead->activities->firstWhere('type', 'note')?->body;
                    $verdict = SpamDetector::check([
                        'name' => $lead->contact_name, 'email' => $lead->email, 'phone' => $lead->phone,
                        'organization' => $lead->organization, 'message' => $message,
                    ]);
                    if (!$verdict['spam']) {
                        continue;
                    }
                    $rows[] = [$lead->reference, mb_strimwidth((string) $lead->contact_name, 0, 30, '…'), mb_strimwidth((string) $lead->organization, 0, 20, '…'), $lead->status, $verdict['score']];
                    if ($apply) {
                        $lead->markSpam(implode(' ', $verdict['reasons']));
                        $lead->log('system', 'Filed as spam by the spam scan (score ' . $verdict['score'] . '): ' . implode(' ', $verdict['reasons']));
                    }
                }
            });

        if (!$rows) {
            $this->info('No junk website leads found.');
            return self::SUCCESS;
        }
        $this->table(['Reference', 'Name', 'Organization', 'Stage', 'Score'], $rows);
        $this->line($apply
            ? count($rows) . ' leads moved to Spam. Restore any real one with "Not spam".'
            : count($rows) . ' leads look like spam. Run again with --apply to move them to the Spam tab.');
        return self::SUCCESS;
    }
}
