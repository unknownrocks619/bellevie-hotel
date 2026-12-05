<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An email sent to a lead from the lead page (the rendered HTML is kept exactly as sent). */
class LeadEmail extends Model
{
    protected $guarded = ['id'];

    /** Fields left out of the History diff (the full HTML is linked instead). */
    public array $historyHidden = ['html'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** History page "View" link. */
    public function historyLink(): ?string
    {
        return route('admin.leads.emails.show', [$this->lead_id, $this->id]);
    }

    public function getFromLabelAttribute(): string
    {
        return $this->from_name ? "{$this->from_name} <{$this->from_address}>" : $this->from_address;
    }
}
