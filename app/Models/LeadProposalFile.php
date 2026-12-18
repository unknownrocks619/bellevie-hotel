<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An attachment of an email proposal, or the proof of receipt of a physical delivery: a private Cloudinary asset (see App\Services\LeadFiles). */
class LeadProposalFile extends Model
{
    protected $guarded = ['id'];

    public array $historyHidden = ['public_id', 'resource_type', 'format'];

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(LeadProposal::class, 'lead_proposal_id');
    }

    public function isPdf(): bool
    {
        return strtolower((string) $this->format) === 'pdf';
    }

    /** The same file as the activity-file model LeadFiles::signedUrl() expects (nothing is saved). */
    public function asLeadFile(): LeadActivityFile
    {
        return new LeadActivityFile($this->only(['public_id', 'resource_type', 'format']));
    }

    public function sizeLabel(): string
    {
        $b = (int) $this->bytes;

        return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }
}
