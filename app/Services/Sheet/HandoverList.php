<?php

namespace App\Services\Sheet;

use App\Models\Sheet\Building;
use App\Models\Sheet\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The guests on the Daily Sheet hand-over list (Hand over button): one row per stay, grouped by building, in the order the client's Excel
 * hand-over sheet has them (building, then room number).
 *
 * Default = the guests in the house now plus those arriving today. "Everything on the Daily Sheet" adds the rest of what today's sheet
 * shows: bookings whose arrival date has passed and who are not checked in yet, and guests who checked out today.
 */
class HandoverList
{
    /** Row states and what they are called on screen and on paper. */
    public const STATES = [
        'in_house'    => 'In house',
        'arriving'    => 'Arriving today',
        'not_arrived' => 'Not arrived',
        'left'        => 'Checked out',
    ];

    /** The buildings staff can filter by (active ones, in the Daily Sheet's order). */
    public function buildings(): Collection
    {
        return Building::active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code']);
    }

    /**
     * People in the room: the stay's pax, never below the guests named on the stay (main guest + the others) and never below 1.
     * (The Google Sheet only gives a number, so a named person can exist on a stay whose pax says less.)
     */
    public static function pax(Stay $stay): int
    {
        return max(1, (int) $stay->pax, 1 + $stay->people->count());
    }

    /**
     * @return Collection<int, array{id:int, building_id:int, building:string, room:string, name:string, pax:int, from:string, state:string}>
     */
    public function rows(Carbon $today, bool $everything = false, ?int $buildingId = null): Collection
    {
        $buildings = $this->buildings();
        $order = $buildings->pluck('id')->flip();   // building id => position

        $stays = Stay::query()
            ->with(['room.building', 'people'])
            ->whereHas('room', fn ($r) => $r->whereIn('building_id', $buildings->pluck('id')->all()))
            ->where(function ($q) use ($today, $everything) {
                $q->where('status', 'in_house')
                    ->orWhere(fn ($x) => $x->where('status', 'reserved')->whereDate('arrival_date', $today));
                if ($everything) {
                    $q->orWhere(fn ($x) => $x->onSheet($today));
                }
            })
            ->get();

        return $stays
            ->filter(fn (Stay $s) => $buildingId === null || $s->room->building_id === $buildingId)
            ->sort(fn (Stay $a, Stay $b) => ($order[$a->room->building_id] <=> $order[$b->room->building_id]) ?: strnatcasecmp($a->room->number, $b->room->number) ?: ($a->arrival_date->timestamp <=> $b->arrival_date->timestamp) ?: ($a->id <=> $b->id))
            ->values()
            ->map(fn (Stay $s) => [
                'id'          => $s->id,
                'building_id' => $s->room->building_id,
                'building'    => $s->room->building->name,
                'room'        => (string) $s->room->number,
                'name'        => \App\Support\SheetNames::compose($s->displayName(), $s->people->map(fn ($p) => $p->displayName())->all()),   // "Mr A & Mrs B": everyone in the room, as the Excel sheet shows it
                'pax'         => self::pax($s),
                'from'        => $s->arrival_date->format('d/m/Y'),
                'state'       => self::state($s, $today),
            ]);
    }

    /** in_house | arriving (booked for today, not checked in) | not_arrived (booked for an earlier day) | left (checked out today). */
    public static function state(Stay $stay, Carbon $today): string
    {
        return match (true) {
            $stay->status === 'in_house' => 'in_house',
            $stay->status === 'reserved' => $stay->arrival_date->isSameDay($today) ? 'arriving' : 'not_arrived',
            default                      => 'left',
        };
    }

    /** Rooms and pax of the guests in the house, and of the other rows (arriving, not arrived, left), for any list of rows. */
    public static function totals(iterable $rows): array
    {
        $t = ['rooms' => 0, 'pax' => 0, 'others' => 0, 'others_pax' => 0];
        foreach ($rows as $r) {
            if ($r['state'] === 'in_house') {
                $t['rooms']++;
                $t['pax'] += $r['pax'];
            } else {
                $t['others']++;
                $t['others_pax'] += $r['pax'];
            }
        }

        return $t;
    }
}
