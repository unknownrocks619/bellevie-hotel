<?php

namespace App\Services\Sheet;

use App\Models\Guest;
use App\Models\Sheet\Stay;
use App\Models\Sheet\StayPerson;
use App\Support\PersonName;

/**
 * The people sharing a room. The stay's `pax` is how many are in it (the Google Sheet only gives that number); these rows are the
 * ones whose names are known, so pax is never below 1 (the main guest) + the named others.
 */
class StayPeople
{
    /** Form rows that were actually filled in. */
    public static function filled(array $rows): array
    {
        return array_values(array_filter($rows, fn ($r) => trim((string) ($r['name'] ?? '')) !== ''));
    }

    public function add(Stay $stay, array $d): StayPerson
    {
        $attributes = $this->attributes($d);
        $person = $stay->people()->create($attributes + ['guest_id' => $this->listed($attributes)->id]);
        $this->countAtLeast($stay);

        return $person;
    }

    /** Only the stay's copy changes; the guest list is never edited from here (same rule as the main guest). */
    public function update(StayPerson $person, array $d): void
    {
        $person->update($this->attributes($d));
    }

    public function remove(StayPerson $person): void
    {
        $stay = $person->stay;
        $person->delete();
        $pax = max(1 + $stay->people()->count(), $stay->pax - 1);
        if ($pax !== (int) $stay->pax) {
            $stay->update(['pax' => $pax]);
        }
    }

    public function countAtLeast(Stay $stay): void
    {
        $named = 1 + $stay->people()->count();
        if ($stay->pax < $named) {
            $stay->update(['pax' => $named]);
        }
    }

    private function attributes(array $d): array
    {
        $typed = PersonName::fromForm($d['initials'] ?? null, $d['name'] ?? '');
        $blank = fn ($v) => trim((string) $v) === '' ? null : trim((string) $v);

        return [
            'initials' => $typed['initials'] ?: null, 'name' => $typed['name'],
            'email' => $blank($d['email'] ?? null) ? mb_strtolower($blank($d['email'])) : null,
            'phone' => $blank($d['phone'] ?? null),
        ];
    }

    /** Their entry in the guest list: the one with this email, else a new one. */
    private function listed(array $a): Guest
    {
        if ($a['email'] && ($guest = Guest::where('email', $a['email'])->first())) {
            return $guest;
        }
        [$first, $last] = PersonName::split($a['name']);

        return Guest::create(['initials' => $a['initials'] ?? '', 'first_name' => $first, 'last_name' => $last, 'email' => $a['email'], 'phone' => $a['phone'], 'source' => 'staff']);
    }
}
