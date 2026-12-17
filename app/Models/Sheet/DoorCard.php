<?php

namespace App\Models\Sheet;

use App\Services\Sheet\DoorCards;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A key card as BTLock recorded it. The times are BTLock's own (hotel clock, no time zone) and are kept as the plain text 'Y-m-d H:i:s';
 * use endsAt() / beginsAt() to compare them with a moment on the hotel's clock.
 */
class DoorCard extends Model
{
    protected $table = 'cs_door_cards';
    protected $guarded = ['id'];

    /** Fields the reader sends, in the order they are compared and stored. */
    public const FIELDS = ['card_type', 'door_id', 'inner_doors', 'common_doors', 'door_count', 'begin_at', 'end_at', 'issued_at', 'disabled_at', 'card_status', 'issuer_id', 'disabler_id', 'computer_name'];

    /**
     * Master cards: the cards that are not tied to one room (a master, staff, floor or emergency card). They get their own tab on the Door cards
     * page and are left out of every room comparison. A card is a master card when
     *   - its card type is set to "Master card" in Door cards > Set up > Card types, or
     *   - (type left on Automatic) it has no door of its own, or opens two or more doors (its own plus the doors named in BTLock's inner / common
     *     door lists), or, once Door cards is live, its door belongs to no room.
     * A type set to "Room card" is never a master card, whatever it opens. All of it is plain SQL, so it is always as current as the data and the
     * settings; nothing is stored per card. Card types are compared as text without regard to case (MySQL's usual collation).
     */
    public function scopeMaster(Builder $q): Builder
    {
        return $q->where(fn ($w) => self::masterCondition($w));
    }

    /** Every card that is not a master card: what the room comparison, the Live cards tab and the Mockup work from. */
    public function scopeNotMaster(Builder $q): Builder
    {
        return $q->whereNot(fn ($w) => self::masterCondition($w));
    }

    private static function masterCondition($w): void
    {
        $modes = DoorCards::cardTypeModes();
        $master = array_map('strval', array_keys(array_filter($modes, fn ($m) => $m === 'master')));
        $room = array_map('strval', array_keys(array_filter($modes, fn ($m) => $m === 'room')));
        $marks = fn (array $a) => implode(',', array_fill(0, count($a), '?'));

        if ($master) {
            $w->whereRaw("COALESCE(card_type, '') IN (" . $marks($master) . ')', $master);
        }
        $w->orWhere(function ($auto) use ($room, $marks) {
            if ($room) {
                $auto->whereRaw("COALESCE(card_type, '') NOT IN (" . $marks($room) . ')', $room);
            }
            $auto->where(function ($a) {
                $a->whereNull('door_id')->orWhere('door_id', '')->orWhere('door_count', '>=', 2);
                if (DoorCards::isLive()) {   // before Go live every door is still waiting for its room, so that would catch every card
                    $a->orWhereNotIn('door_id', Door::query()->whereNotNull('room_id')->whereNotNull('door_id')->select('door_id'));
                }
            });
        });
    }

    /** Why this card counts as a master card, in plain words (empty when it does not). $roomDoorIds: the ids of the doors that belong to a room. */
    public function masterReasons(array $roomDoorIds, ?array $modes = null): array
    {
        $modes ??= DoorCards::cardTypeModes();
        $mode = $modes[(string) $this->card_type] ?? 'auto';
        if ($mode === 'master') {
            return ['Card type ' . ($this->card_type !== null && $this->card_type !== '' ? $this->card_type : '(none)') . ' is set as a master card'];
        }
        if ($mode === 'room') {
            return [];
        }
        $reasons = [];
        $own = $this->door_id !== null && $this->door_id !== '';
        if (!$own) {
            $reasons[] = 'No door of its own';
        }
        if ((int) $this->door_count >= 2) {
            $reasons[] = 'Opens ' . (int) $this->door_count . ' doors';
        }
        if ($own && DoorCards::isLive() && !in_array($this->door_id, $roomDoorIds, true)) {
            $reasons[] = 'Its door belongs to no room';
        }

        return $reasons;
    }

    public function endsAt(): ?Carbon
    {
        return $this->end_at ? Carbon::parse($this->end_at, DoorCards::timezone()) : null;
    }

    public function beginsAt(): ?Carbon
    {
        return $this->begin_at ? Carbon::parse($this->begin_at, DoorCards::timezone()) : null;
    }

    public function issuedAt(): ?Carbon
    {
        return $this->issued_at ? Carbon::parse($this->issued_at, DoorCards::timezone()) : null;
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }
}
