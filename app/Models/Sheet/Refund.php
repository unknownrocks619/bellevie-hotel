<?php

namespace App\Models\Sheet;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money paid back to a guest on the Daily Sheet. The money itself is the negative payment (`payment`), allocated to the stay, so every
 * total that adds up payments already counts it; this row keeps the reason and who did it, and `sources` say which payments it came out of.
 */
class Refund extends Model
{
    protected $table = 'cs_refunds';
    protected $guarded = ['id'];

    protected $hidden = ['signature'];   // a PNG data URL: shown on purpose (guest panel), never dumped with the model

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'refunded_on' => 'date'];
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class, 'stay_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function sources(): HasMany
    {
        return $this->hasMany(RefundSource::class, 'refund_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
