<?php
namespace App\Services;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Turns website form submissions into pipeline leads, attributed to the visitor's
 * analytics session (so Analytics can show which channel produced each enquiry).
 */
class LeadCapture
{
    public function __construct(private VisitorTracker $tracker, private LeadAlertService $alerts) {}

    public function fromWebsite(Request $request, array $attributes, string $summary): ?Lead
    {
        try {
            $session = $this->tracker->currentSession($request);

            $verdict = SpamDetector::check([
                'name'         => $attributes['contact_name'] ?? null,
                'email'        => $attributes['email'] ?? null,
                'phone'        => $attributes['phone'] ?? null,
                'organization' => $attributes['organization'] ?? null,
                'message'      => $summary,
            ], $request);

            $lead = Lead::create(array_merge([
                'status'             => \App\Models\LeadStatus::book()->entryKey(),
                'priority'           => 'warm',
                'visitor_session_id' => $session?->id,
                'next_follow_up_at'  => $verdict['spam'] ? null : now()->addHours(4),
            ], $attributes));

            $channel = $session ? " via {$session->source_label}" . ($session->channel_detail !== '—' ? " ({$session->channel_detail})" : '') : '';
            $lead->log('system', "Enquiry submitted on the website{$channel}.");
            $lead->log('note', $summary);

            if ($verdict['spam']) {
                // Filed apart: no alert, no conversion in analytics, not in the pipeline. It can be restored from the Spam tab.
                $lead->markSpam(implode(' ', $verdict['reasons']));
                $lead->log('system', 'Filed as spam automatically (score ' . $verdict['score'] . '): ' . implode(' ', $verdict['reasons']));
                return $lead;
            }

            if ($session && !$session->lead_id) {
                $session->update(['lead_id' => $lead->id]);
            }

            // A known client writing in (its exact name) lands on that company's account.
            app(LeadCompany::class)->autoLink($lead);

            $this->alerts->newLead($lead);
            return $lead;
        } catch (\Throwable $e) {
            Log::error('Failed to capture website lead: ' . $e->getMessage());
            return null;
        }
    }
}
