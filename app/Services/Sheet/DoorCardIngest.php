<?php

namespace App\Services\Sheet;

use App\Models\Sheet\Door;
use App\Models\Sheet\DoorCard;
use App\Models\Sheet\DoorCardEvent;
use App\Models\Sheet\DoorDevice;
use App\Models\Sheet\Room;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes what the reader program sent (see tools/doorcards-reader/CONTRACT.md) and keeps it: the doors, the cards (one row per BTLock card
 * number, updated when BTLock's record of it changes) and how the reader is doing. It never deletes a card and never reaches back to BTLock.
 */
class DoorCardIngest
{
    /** Cards saved per database round trip. */
    private const CHUNK = 200;

    /**
     * @param  array  $data  the validated payload
     * @return array{received:int, changed:int}
     */
    public function handle(DoorDevice $device, array $data, ?string $ip = null): array
    {
        $now = now();
        $ok = ($data['state'] ?? 'ok') === 'ok';
        $received = 0;
        $changed = 0;

        DB::transaction(function () use ($device, $data, $now, $ok, &$received, &$changed) {
            if ($ok) {
                if (!empty($data['doors'])) {
                    $this->saveDoors($data['doors'], $now);
                }
                if (!empty($data['cards'])) {
                    [$received, $changed] = $this->saveCards($device, $data['cards'], $now);
                }
            }
        });

        $device->forceFill([
            'last_seen_at'  => $now,
            'last_ip'       => $ip,
            'last_state'    => $ok ? 'ok' : 'error',
            'last_error'    => $ok ? null : Str::limit((string) ($data['error'] ?? 'The reader could not read BTLock.'), 290, ''),
            'agent_version' => $data['agent_version'] ?? $device->agent_version,
            'computer'      => $data['computer'] ?? $device->computer,
            'engine'        => $data['engine'] ?? $device->engine,
        ]);
        if ($ok) {
            $device->door_count = Door::count();
            $device->card_count = DoorCard::count();
        }
        $device->save();

        if ($changed || !$ok) {
            DoorCards::forgetBadge();
        }

        return ['received' => $received, 'changed' => $changed];
    }

    /** Keep BTLock's doors and match new ones to a room: only when exactly one room carries that number, so a clash is left for a person to settle. */
    private function saveDoors(array $doors, $now): void
    {
        $roomsByNumber = Room::query()->get(['id', 'number'])->groupBy(fn ($r) => $this->key($r->number));

        foreach ($doors as $d) {
            $doorId = trim((string) $d['door_id']);
            $name = isset($d['door_name']) ? trim((string) $d['door_name']) : null;
            $door = Door::firstOrNew(['door_id' => $doorId]);
            $door->door_name = $name !== '' ? $name : null;
            $door->last_seen_at = $now;
            if (!$door->room_id && $door->mapped_by !== 'manual') {
                $candidates = $roomsByNumber->get($this->key($name ?? ''), collect());
                if ($candidates->count() === 1) {
                    $door->room_id = $candidates->first()->id;
                    $door->mapped_by = 'auto';
                }
            }
            if ($door->isDirty() || !$door->exists) {
                $door->save();
            }
        }
    }

    /** A door name and a room number are the same when they are the same without spaces or case ("4002" and "4002"). */
    private function key(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/', '', $text) ?? '');
    }

    /** @return array{0:int,1:int} received, changed */
    private function saveCards(DoorDevice $device, array $cards, $now): array
    {
        $changed = 0;
        $cards = array_values(collect($cards)->keyBy(fn ($c) => (int) $c['card_no'])->all()); // a card sent twice counts once
        $knownDoors = Door::query()->pluck('door_id')->map(fn ($d) => (string) $d)->filter(fn ($d) => $d !== '')->all();   // doors were saved just before the cards
        foreach (array_chunk($cards, self::CHUNK) as $chunk) {
            $existing = DoorCard::whereIn('card_no', array_column($chunk, 'card_no'))->get()->keyBy('card_no');
            $new = [];
            $seen = [];
            $events = [];
            foreach ($chunk as $c) {
                $attrs = $this->attributes($c, $knownDoors);
                $row = $existing->get((int) $c['card_no']);
                if (!$row) {
                    $new[] = ['card_no' => (int) $c['card_no'], 'device_id' => $device->id, 'first_seen_at' => $now, 'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now] + $attrs;
                    array_push($events, ...$this->eventsForNew((int) $c['card_no'], $attrs, $now));
                    $changed++;
                    continue;
                }
                $row->fill($attrs);
                if ($row->isDirty()) {
                    array_push($events, ...$this->eventsForChange($row, $now));
                    $row->device_id = $device->id;
                    $row->last_seen_at = $now;
                    $row->save();
                    $changed++;
                } else {
                    $seen[] = $row->id;
                }
            }
            if ($new) {
                DoorCard::insert($new);
            }
            if ($events) {
                DoorCardEvent::insert($events);
            }
            if ($seen) {
                DoorCard::whereIn('id', $seen)->update(['last_seen_at' => $now]);
            }
        }

        return [count($cards), $changed];
    }

    /** A card seen for the first time: it was issued (BTLock gives when and by whom), and maybe already disabled. */
    private function eventsForNew(int $cardNo, array $a, $now): array
    {
        $out = [$this->event($cardNo, 'issued', $now, ['door_id' => $a['door_id'], 'actor' => $a['issuer_id'], 'happened_at' => $a['issued_at'], 'to_value' => $a['end_at']])];
        if ($a['disabled_at'] !== null) {
            $out[] = $this->event($cardNo, 'disabled', $now, ['door_id' => $a['door_id'], 'actor' => $a['disabler_id'], 'happened_at' => $a['disabled_at']]);
        }

        return $out;
    }

    /**
     * A card we already knew has changed in BTLock. BTLock keeps no log of these, so the only time we can give is when the reader noticed.
     * A new issue time means the card was written again (one "reissued" covers its new door and times); otherwise each change is its own event.
     */
    private function eventsForChange(DoorCard $row, $now): array
    {
        $out = [];
        $no = (int) $row->card_no;
        $door = $row->door_id;
        $oldDoor = $row->getOriginal('door_id');
        $oldEnd = $row->getOriginal('end_at');

        if ($row->isDirty('issued_at') && $row->issued_at !== null) {
            $out[] = $this->event($no, 'reissued', $now, ['door_id' => $door, 'from_door_id' => $oldDoor !== $door ? $oldDoor : null, 'actor' => $row->issuer_id, 'happened_at' => $row->issued_at, 'from_value' => $oldEnd, 'to_value' => $row->end_at]);
        } else {
            if ($row->isDirty('door_id')) {
                $out[] = $this->event($no, 'moved', $now, ['door_id' => $door, 'from_door_id' => $oldDoor]);
            }
            if ($row->isDirty('end_at') && $row->end_at !== null && $oldEnd !== null) {
                $out[] = $this->event($no, $row->end_at > $oldEnd ? 'extended' : 'shortened', $now, ['door_id' => $door, 'from_value' => $oldEnd, 'to_value' => $row->end_at]);
            }
            if ($row->isDirty('begin_at') && $row->begin_at !== null && $row->getOriginal('begin_at') !== null) {
                $out[] = $this->event($no, 'start_changed', $now, ['door_id' => $door, 'from_value' => $row->getOriginal('begin_at'), 'to_value' => $row->begin_at]);
            }
        }
        if ($row->isDirty('disabled_at')) {
            $out[] = $row->disabled_at !== null
                ? $this->event($no, 'disabled', $now, ['door_id' => $door, 'actor' => $row->disabler_id, 'happened_at' => $row->disabled_at])
                : $this->event($no, 'enabled', $now, ['door_id' => $door]);
        }

        return $out;
    }

    private function event(int $cardNo, string $kind, $now, array $over): array
    {
        return $over + ['card_no' => $cardNo, 'kind' => $kind, 'door_id' => null, 'from_door_id' => null, 'actor' => null, 'happened_at' => null, 'from_value' => null, 'to_value' => null, 'seen_at' => $now, 'created_at' => $now, 'updated_at' => $now];
    }

    /**
     * How many of BTLock's doors a card opens: its own door plus every known door id that appears anywhere in the two door lists (whatever
     * separates them, or nothing: the ids are looked for as text, so the list's exact format does not matter). A list that names no door we
     * know counts for nothing, so an unexpected format can never make a card look like a master card.
     */
    private function doorCount(?string $own, string $lists, array $knownDoors): int
    {
        $found = $own !== null ? [$own => true] : [];
        if (trim($lists) !== '') {
            foreach ($knownDoors as $id) {
                if (strlen($id) >= 3 && str_contains($lists, $id)) {
                    $found[$id] = true;
                }
            }
        }

        return max(1, count($found));
    }

    /** The reader's card as database fields: BTLock's own times (ISO "T" turned into a space) and trimmed text. */
    private function attributes(array $c, array $knownDoors = []): array
    {
        $time = fn ($v) => ($v === null || $v === '') ? null : str_replace('T', ' ', (string) $v);
        $text = fn ($v, int $max) => ($v === null || trim((string) $v) === '') ? null : Str::limit(trim((string) $v), $max, '');
        $door = $text($c['door_id'] ?? null, 40);
        $inner = $text($c['inner_doors'] ?? null, 60);
        $common = $text($c['common_doors'] ?? null, 60);

        return [
            'card_type'     => $text($c['card_type'] ?? null, 8),
            'door_id'       => $door,
            'inner_doors'   => $inner,
            'common_doors'  => $common,
            'door_count'    => $this->doorCount($door, $inner . ' ' . $common, $knownDoors),
            'begin_at'      => $time($c['begin_time'] ?? null),
            'end_at'        => $time($c['end_time'] ?? null),
            'issued_at'     => $time($c['issued_time'] ?? null),
            'disabled_at'   => $time($c['disabled_time'] ?? null),
            'card_status'   => isset($c['card_status']) && $c['card_status'] !== '' ? (int) $c['card_status'] : null,
            'issuer_id'     => $text($c['issuer_id'] ?? null, 60),
            'disabler_id'   => $text($c['disabler_id'] ?? null, 60),
            'computer_name' => $text($c['computer_name'] ?? null, 80),
        ];
    }
}
