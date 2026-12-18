<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How much of a refund came out of one payment (so a payment can't be refunded for more than it was). */
class RefundSource extends Model
{
    protected $table = 'cs_refund_sources';
    protected $guarded = ['id'];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class, 'refund_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
