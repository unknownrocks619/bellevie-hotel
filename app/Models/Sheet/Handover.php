<?php

namespace App\Models\Sheet;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One printed Daily Sheet hand-over list. `rows` is the list exactly as it was printed (so renaming a guest or moving a room later does not
 * change an old print); rooms / pax count the guests in the house, others / others_pax the rows that are not (arriving, not arrived, left today).
 */
class Handover extends Model
{
    protected $table = 'cs_handovers';
    protected $guarded = ['id'];

    /** The guest list lives on this record; History only needs the one-line description. */
    public array $historyHidden = ['rows'];

    protected function casts(): array
    {
        return ['rows' => 'array', 'everything' => 'boolean'];
    }

    /** "Building One, 12 rooms, 20 pax": also what History calls it. */
    protected function title(): Attribute
    {
        return Attribute::get(fn () => sprintf('%s, %d %s, %d pax', $this->building_label, $this->rooms, $this->rooms === 1 ? 'room' : 'rooms', $this->pax));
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
        return route('admin.sheet.handover.show', $this);
    }
}
