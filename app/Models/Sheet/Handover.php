<?php

namespace App\Models\Sheet;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One printed Daily Sheet hand-over list. `rows` is the list exactly as it was printed (so renaming a guest or moving a room later does not
 * change an old print).
 *
 * `kind` says which list it was. Restaurant: `rows` are the guests; rooms / pax count the guests in the house, others / others_pax the rows
 * that are not (arriving, not arrived, left today). Housekeeping: `rows` are the buildings with their floors and rooms and a status per room;
 * rooms = rooms with a CLIENT (the occupancy), others = rooms being checked out, pax / others_pax stay 0. `for_date` is the Daily Sheet day.
 */
class Handover extends Model
{
    public const KINDS = ['restaurant' => 'Restaurant', 'housekeeping' => 'Housekeeping'];

    protected $table = 'cs_handovers';
    protected $guarded = ['id'];

    /** The guest list lives on this record; History only needs the one-line description. */
    public array $historyHidden = ['rows'];

    protected function casts(): array
    {
        return ['rows' => 'array', 'everything' => 'boolean', 'for_date' => 'date'];
    }

    public function isHousekeeping(): bool
    {
        return $this->kind === 'housekeeping';
    }

    /** "Restaurant" or "Housekeeping". */
    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? 'Restaurant';
    }

    /** The counts in a few words: "12 rooms · 20 pax" or "50 occupied · 8 check out". */
    public function summary(): string
    {
        if ($this->isHousekeeping()) {
            return sprintf('%d occupied · %d check out', $this->rooms, $this->others);
        }

        return sprintf('%d %s · %d pax', $this->rooms, $this->rooms === 1 ? 'room' : 'rooms', $this->pax);
    }

    /** "Restaurant, Building One, 12 rooms, 20 pax" or "Housekeeping, Building One, 50 occupied, 8 check out": also what History calls it. */
    protected function title(): Attribute
    {
        return Attribute::get(fn () => $this->kindLabel() . ', ' . $this->building_label . ', ' . str_replace(' · ', ', ', $this->summary()));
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

    /** The Daily Sheet day the list is for (old rows: the day it was printed). */
    public function day(): Carbon
    {
        return $this->for_date ? $this->for_date->copy()->startOfDay() : $this->printedAt()->startOfDay();
    }

    /** History page "View" link. */
    public function historyLink(): ?string
    {
        return route('admin.sheet.handover.show', $this);
    }
}
