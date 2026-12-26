<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;

/** One handover: the money a shift recorded, frozen. */
class ShiftClose extends Model
{
    protected $table = 'cs_shift_closes';
    protected $guarded = ['id'];

    /** Too big for the History diff. */
    public array $historyHidden = ['snapshot', 'by_method', 'by_person'];

    protected function casts(): array
    {
        return ['business_date' => 'date', 'from_at' => 'datetime', 'closed_at' => 'datetime', 'by_method' => 'array', 'by_person' => 'array', 'snapshot' => 'array'];
    }

    public function getTitleAttribute(): string
    {
        return $this->shift . ' shift, ' . $this->business_date?->format('d M Y');
    }

    public function historyLink(): ?string
    {
        return route('admin.sheet-shifts.show', $this->id);
    }
}
