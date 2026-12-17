<?php

namespace App\Models\Sheet;

use App\Services\Sheet\DoorCards;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something the reader saw happen to a key card (see the migration). `happened_at` is BTLock's own time on the hotel clock, with no zone,
 * when BTLock gives one; `seen_at` is the moment the reader told us, which is all we know for a change BTLock does not time.
 */
class DoorCardEvent extends Model
{
    protected $table = 'cs_door_card_events';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['seen_at' => 'datetime'];
    }

    /** When it happened on the hotel clock: BTLock's time if it gave one, otherwise when we noticed. */
    public function whenHotel(): Carbon
    {
        $zone = DoorCards::timezone();

        return $this->happened_at
            ? Carbon::parse($this->happened_at, $zone)
            : $this->seen_at->copy()->setTimezone($zone);
    }

    /** True when the time is BTLock's own, false when it is only when the reader noticed. */
    public function hasExactTime(): bool
    {
        return $this->happened_at !== null;
    }
}
