<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An invoice (booking or collated) emailed as a PDF; the rendered HTML is kept exactly as sent. */
class InvoiceEmail extends Model
{
    protected $guarded = ['id'];

    public array $historyHidden = ['html'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function historyLink(): ?string
    {
        return route('admin.invoices.emails.show', [$this->invoice_id, $this->id]);
    }
}
