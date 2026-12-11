<?php
namespace App\Services;

use App\Mail\LeadAlertMail;
use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class LeadAlertService
{
    /** Staff inbox for lead alerts, plus the lead's assignee when known. */
    public function recipients(?Lead $lead = null): array
    {
        $to = array_filter([
            Setting::get('lead_alert_email') ?: Setting::get('booking_enquiry_email') ?: Setting::get('hotel_email'),
            $lead?->assignee?->email,
        ]);
        return array_values(array_unique($to));
    }

    public function newLead(Lead $lead): void
    {
        $this->send($this->recipients($lead), new LeadAlertMail(
            "New enquiry {$lead->reference} — {$lead->contact_name}" . ($lead->organization ? " ({$lead->organization})" : ''),
            'New Enquiry Received',
            'A new enquiry has been recorded. Please make first contact as soon as possible.',
            collect([$lead]),
        ));
    }

    public function closed(Lead $lead): void
    {
        $won = $lead->status === 'won';
        $this->send($this->recipients($lead), new LeadAlertMail(
            ($won ? 'Deal CONFIRMED' : 'Deal LOST') . " — {$lead->reference} {$lead->contact_name}",
            $won ? 'Deal Closed — Confirmed' : 'Deal Closed — Lost',
            $won
                ? 'Great news — this enquiry has been confirmed. Please prepare the booking and any conference / F&B arrangements.'
                : 'This enquiry has been marked as lost' . ($lead->lost_reason ? ' (reason: ' . (Lead::LOST_REASONS[$lead->lost_reason] ?? $lead->lost_reason) . ')' : '') . '.',
            collect([$lead]),
            $won ? '#198754' : '#dc3545',
        ));
    }

    /**
     * Daily digest of open leads whose follow-up is due or whose decision date has passed.
     * Returns number of leads included.
     */
    public function sendReminders(): int
    {
        $leads = Lead::needsAttention()->with('assignee')->orderBy('next_follow_up_at')->get();
        if ($leads->isEmpty()) {
            return 0;
        }

        $this->send($this->recipients(), new LeadAlertMail(
            "{$leads->count()} enquir" . ($leads->count() === 1 ? 'y needs' : 'ies need') . ' follow-up today',
            'Follow-up Reminder',
            'These open enquiries have a follow-up due or have passed the date the client said they would confirm. Contact them and update the stage (Confirmed / Lost) so the pipeline stays accurate.',
            $leads,
            '#fd7e14',
        ));

        // Assignees also get their own list
        $leads->whereNotNull('assigned_to')->groupBy('assigned_to')->each(function (Collection $group) {
            $email = $group->first()->assignee?->email;
            if ($email && !in_array($email, $this->recipients(), true)) {
                $this->send([$email], new LeadAlertMail(
                    'Your enquiries needing follow-up today',
                    'Follow-up Reminder',
                    'These enquiries assigned to you need attention today.',
                    $group->values(),
                    '#fd7e14',
                ));
            }
        });

        Lead::whereIn('id', $leads->pluck('id'))->update(['reminder_sent_at' => now()]);

        return $leads->count();
    }

    private function send(array $to, LeadAlertMail $mail): void
    {
        if (!$to) {
            return;
        }
        try {
            Mail::to($to)->send($mail);
        } catch (\Throwable $e) {
            Log::error('Lead alert email failed', ['subject' => $mail->subjectLine, 'error' => $e->getMessage()]);
        }
    }
}
