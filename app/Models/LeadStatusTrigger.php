<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A trigger on a lead status: something that happens to a lead and moves it into that status on its own.
 *
 * Only one kind exists so far, "progress" (Progress movement: leads move into the status by themselves when a step of their life
 * happens). More kinds can be added to TYPES later; each lists the steps it can react to. For progress, a step points at one status
 * at most; `from_keys` limits it to leads currently at those statuses (null = any open status). App\Services\LeadProgress fires them.
 */
class LeadStatusTrigger extends Model
{
    protected $guarded = ['id'];

    public const PROGRESS = 'progress';

    public const TYPES = [
        'progress' => [
            'label'  => 'Progress movement',
            'hint'   => 'Leads move into this status on their own when one of these steps happens.',
            'events' => [
                'enquiry_received' => ['label' => 'A new enquiry comes in',          'hint' => 'From the website forms or entered by staff. New leads start in this status.'],
                'contact_made'     => ['label' => 'The client is contacted',         'hint' => 'A call, meeting, WhatsApp / SMS or email is logged on the lead, or an email is sent from it.'],
                'proforma_issued'  => ['label' => 'A proforma is issued',            'hint' => 'A proforma is generated from the lead\'s requirements.'],
                'proposal_submitted' => ['label' => 'A service proposal is submitted',  'hint' => 'A proposal is recorded on the lead\'s Proposal tab (by email or delivered by hand), or an email goes out with a proforma attached.'],
                'quote_amended'    => ['label' => 'The client asks for changes',     'hint' => 'A new requirement version is started to amend a quote that was already sent.'],
            ],
        ],
    ];

    /** The step that decides where new leads start. Exactly one status holds it. */
    public const ENTRY_EVENT = 'enquiry_received';

    protected function casts(): array
    {
        return ['from_keys' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => LeadStatus::forget());
        static::deleted(fn () => LeadStatus::forget());
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LeadStatus::class, 'lead_status_id');
    }

    public static function eventLabel(string $type, string $event): string
    {
        return self::TYPES[$type]['events'][$event]['label'] ?? $event;
    }
}
