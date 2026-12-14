<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An official receipt number issued against a stay (the FACTURE column: `8458..8017..8902`). */
class Facture extends Model
{
    protected $table = 'cs_factures';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class, 'stay_id');
    }
}
