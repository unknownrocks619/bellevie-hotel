<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadEmail;
use App\Models\LeadProposal;
use App\Models\Proforma;
use App\Models\RateType;
use App\Models\User;
use App\Support\MailCc;

/**
 * Stage 2 of the client lifecycle, "Service proposal submitted": what happens once a proposal has gone to the client.
 * The Proposal tab (LeadProposalController) and an email sent from the lead with a proforma attached (LeadEmailController) both end here.
 */
class LeadProposals
{
    /**
     * An email sent from the lead with one of its proformas attached is a proposal by email: record it on the Proposal tab by itself.
     * The recipient is the address it was sent to; rooms, services and validity come from the proforma. Does nothing when the email
     * was already recorded.
     */
    public static function recordEmail(Lead $lead, LeadEmail $email, Proforma $proforma, ?User $by = null): ?LeadProposal
    {
        if ($lead->proposals()->where('lead_email_id', $email->id)->exists()) {
            return null;
        }
        $offered = LeadProposal::offeredBy($proforma);
        $to = (string) $email->to_address;
        $isLead = $lead->email && strcasecmp(trim($lead->email), trim($to)) === 0;
        // Everyone the email went to: the To address, then anyone put on Cc (the hotel's own "CC every outgoing email" copy is not a recipient).
        $system = array_map('strtolower', MailCc::current($to));
        $recipients = [['name' => $isLead ? $lead->contact_name : $to, 'title' => $isLead ? $lead->position : null, 'email' => $to]];
        foreach (MailCc::parse($email->cc) as $cc) {
            if (filter_var($cc, FILTER_VALIDATE_EMAIL) && !in_array(strtolower($cc), $system, true) && strcasecmp($cc, $to) !== 0) {
                $recipients[] = ['name' => $cc, 'title' => null, 'email' => $cc];
            }
        }

        $proposal = $lead->proposals()->create([
            'channel'        => LeadProposal::EMAIL,
            'proforma_id'    => $proforma->id,
            'reference'      => $proforma->number,
            'rate_type_id'   => $proforma->rate_type_id,
            'rate_type_name' => $proforma->rate_type_name ? RateType::labelFor($proforma->rate_type_name, (float) $proforma->rate_type_percent) : null,
            'occurred_at'    => $email->created_at ?? now(),
            'valid_until'    => $proforma->valid_until,
            'rooms'          => $offered['rooms'],
            'services'       => $offered['services'],
            'recipients'     => $recipients,
            'status'         => 'sent',
            'status_at'      => now(),
            'lead_email_id'  => $email->id,
            'created_by'     => $by?->id,
        ]);
        self::afterRecorded($lead, $proposal);

        return $proposal;
    }

    /** Called once a proposal is recorded: the lead was in contact, and moves on through the "A service proposal is submitted" step. */
    public static function afterRecorded(Lead $lead, LeadProposal $proposal): void
    {
        $when = $proposal->occurred_at;
        if ($when && (!$lead->last_contacted_at || $when->greaterThan($lead->last_contacted_at))) {
            $lead->update(['last_contacted_at' => $when->isFuture() ? now() : $when]);
        }
        LeadProgress::fire($lead, 'proposal_submitted'); // New / Contacted → Proforma Sent unless Settings → Statuses says otherwise
    }
}
