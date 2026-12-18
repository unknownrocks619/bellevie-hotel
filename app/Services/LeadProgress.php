<?php
namespace App\Services;

use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\LeadStatusTrigger;

/**
 * Progress movement: leads moving into a status on their own when a step of their life happens.
 *
 * Which step moves leads into which status is set in Settings → Statuses → Lead status → Trigger (LeadStatusTrigger), seeded with the
 * moves that used to be written into the controllers:
 *   contact_made     a call / email is logged or sent                → Contacted        (from New)
 *   proforma_issued  a proforma is issued                            → Proforma Sent    (from New, Contacted)
 *   proposal_submitted a proposal is recorded on the Proposal tab, or an email goes out with a proforma → Proforma Sent (from New, Contacted)
 *   quote_amended    a new requirement version after a quote         → Negotiation      (from Proforma Sent)
 *   enquiry_received a new enquiry comes in                          → New              (where new leads start, see Lead::creating)
 * Call fire() where the step happens; it does nothing when no status has the trigger or the lead is not where the trigger needs it.
 */
class LeadProgress
{
    /** @return bool whether the lead moved */
    public static function fire(Lead $lead, string $event): bool
    {
        $book = LeadStatus::book();
        $trigger = $book->trigger(LeadStatusTrigger::PROGRESS, $event);
        $target = $trigger?->status;
        if (!$target || $target->isOutcome() || $event === LeadStatusTrigger::ENTRY_EVENT) {
            return false;
        }
        // Only a lead still being worked moves on its own, and only into a status it is not already at.
        if (!$lead->isOpen() || $lead->status === $target->key) {
            return false;
        }
        if ($trigger->from_keys && !in_array($lead->status, $trigger->from_keys, true)) {
            return false;
        }
        // An invoiced lead's stage is locked (it can only be marked Confirmed or Lost by hand).
        if ($lead->isInvoiced()) {
            return false;
        }

        $fromKey = $lead->status;
        $fromLabel = $lead->status_label;
        $lead->update(['status' => $target->key, 'closed_at' => null, 'lost_reason' => null]);
        $lead->log('status', "{$fromLabel} → {$target->name}", ['from' => $fromKey, 'to' => $target->key, 'trigger' => $event]);

        return true;
    }
}
