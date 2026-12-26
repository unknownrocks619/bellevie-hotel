<?php

namespace Database\Seeders\DocsDemo;

use App\Models\Sheet\Door;
use App\Models\Sheet\DoorDevice;
use App\Services\Sheet\DoorCardIngest;
use App\Services\Sheet\DoorCards as Cards;

/** Door cards: an invented reader that has "reported" the doors and the live cards, a few of them disagreeing with the sheet. */
class DoorCards
{
    private const ISSUER = 'demo.frontdesk';

    private int $card = 500100;

    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');
        $rooms = $d->get('sheetRooms');

        $device = $d->at(-30, '09:00', fn () => DoorDevice::create([
            'name' => 'Front desk reader (demo)', 'token_hash' => hash('sha256', 'docs-demo-reader-not-a-token'), 'token_hint' => 'demo', 'created_by' => $owner->id,
            'started_at' => now(), 'started_by' => $owner->id,
        ]));

        $doors = [];
        $doorId = [];
        $n = 1000;
        foreach (array_keys($rooms) as $number) {
            $n++;
            $doorId[$number] = (string) $n;
            $doors[] = ['door_id' => (string) $n, 'door_name' => (string) $number];
        }
        $doors[] = ['door_id' => '1900', 'door_name' => 'Annex 9'];

        // BTLock style times, on the same days as the sheet's stays.
        $at = fn (int $day, string $time) => $d->date($day) . 'T' . $time . ':00';
        $card = function (?string $door, int $from, int $until, string $untilTime = '12:00', array $extra = []) use ($at) {
            return $extra + [
                'card_no' => ++$this->card, 'card_type' => '1', 'door_id' => $door, 'inner_doors' => '', 'common_doors' => '',
                'begin_time' => $at($from, '14:00'), 'end_time' => $at($until, $untilTime), 'issued_time' => $at($from, '14:05'),
                'disabled_time' => null, 'card_status' => 1, 'issuer_id' => self::ISSUER, 'disabler_id' => null, 'computer_name' => 'DEMO-PC',
            ];
        };

        $cards = [
            // As the sheet says.
            $card($doorId['102'], -2, 3), $card($doorId['103'], -2, 3),
            $card($doorId['203'], -2, 0), $card($doorId['206'], -20, 10), $card($doorId['301'], -5, 2), $card($doorId['G21'], -2, 2),
            // Room 105: a second card was made today instead of extending the first one.
            $card($doorId['105'], -1, 4), $card($doorId['105'], 0, 4, '12:00', ['issued_time' => $at(0, '08:20')]),
            // Room 101: runs a day past the departure.
            $card($doorId['101'], -3, 3),
            // Room 205: stops three days before the guest leaves.
            $card($doorId['205'], -20, 7),
            // Room 201: will be extended by the second report below.
            $extended = $card($doorId['201'], -1, 0),
            // Room G13: checked out this morning, the card still opens the door.
            $card($doorId['G13'], -2, 1),
            // Room G14: nobody in it, and the card was issued under a login that several people share.
            $card($doorId['G14'], -1, 2, '12:00', ['issuer_id' => 'frontdesk']),
            // A door the reader knows but no room carries.
            $card('1900', -1, 5),
            // Cancelled when the guest left.
            $card($doorId['202'], -9, -6, '12:00', ['disabled_time' => $at(-6, '10:30'), 'disabler_id' => self::ISSUER, 'card_status' => 0]),
            // Room 204 (overdue guest): the card ended yesterday.
            $card($doorId['204'], -6, -1),
            // Room 202 today's departure.
            $card($doorId['202'], -3, 0),
            // A housekeeping master card: opens several doors.
            $card($doorId['101'], -30, 180, '23:59', ['common_doors' => $doorId['102'] . ',' . $doorId['103'] . ',' . $doorId['104'], 'card_type' => '3']),
        ];

        $ingest = app(DoorCardIngest::class);
        $report = fn (array $list) => $ingest->handle($device->fresh(), [
            'state' => 'ok', 'doors' => $doors, 'cards' => $list, 'agent_version' => '1.0-demo', 'computer' => 'DEMO-PC', 'engine' => 'demo',
        ], '127.0.0.1');

        $d->at(0, '08:25', fn () => $report($cards));
        Door::whereNotNull('room_id')->update(['confirmed_at' => now(), 'confirmed_by' => $owner->id]);

        $extended['end_time'] = $at(1, '12:00');
        $report([$extended]);
        Cards::setLive(true, $owner->id);
    }
}
