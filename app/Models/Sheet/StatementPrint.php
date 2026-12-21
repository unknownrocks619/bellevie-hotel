<?php

namespace App\Models\Sheet;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One printed company statement (Company statement page → Print). It keeps who printed it, when, the filters in words and as they were, how many
 * stays and the billed / paid / due totals, and the page itself (`snapshot`) so an old print opens as it was on paper. Printing a saved page again
 * is a row of its own with `reprint_of` set; it has no snapshot, the first print keeps it.
 */
class StatementPrint extends Model
{
    protected $table = 'cs_statement_prints';
    protected $guarded = ['id'];

    /** The page lives on this record; History only needs the one-line description. */
    public array $historyHidden = ['snapshot'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'snapshot' => 'array', 'as_of' => 'date', 'as_of_picked' => 'boolean', 'billed' => 'float', 'paid' => 'float', 'due' => 'float'];
    }

    /** The print this is a reprint of (not called `original`: Eloquent keeps its own `original` attributes under that name). */
    public function firstPrint(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'reprint_of');
    }

    public function isReprint(): bool
    {
        return $this->reprint_of !== null;
    }

    /** The record that holds the printed page: this one, or the print this is a reprint of. */
    public function source(): self
    {
        return $this->isReprint() ? ($this->firstPrint ?? $this) : $this;
    }

    /** "ACME, 12 stays, billed 5,000.00, paid 1,000.00, due 4,000.00": also what History calls it. */
    protected function title(): Attribute
    {
        return Attribute::get(fn () => sprintf('%s, %d %s, billed %s, paid %s, due %s', $this->company_name, $this->stays, $this->stays === 1 ? 'stay' : 'stays',
            number_format($this->billed, 2), number_format($this->paid, 2), number_format($this->due, 2)));
    }

    /** When it was printed, on the hotel's clock (the day-close time zone setting; the database keeps UTC). */
    public function printedAt(): Carbon
    {
        $zone = (string) Setting::get('sheet_eod_timezone', 'Africa/Kinshasa');
        try {
            return $this->created_at->copy()->setTimezone($zone);
        } catch (\Throwable) {
            return $this->created_at->copy();
        }
    }

    /** History page "View" link. */
    public function historyLink(): ?string
    {
        return route('admin.sheet.companies.prints.show', $this);
    }
}
