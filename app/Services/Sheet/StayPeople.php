<?php

namespace App\Services\Sheet;

use App\Models\Guest;
use App\Models\Sheet\Stay;
use App\Models\Sheet\StayPerson;
use App\Support\PersonName;
use Illuminate\Validation\ValidationException;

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
        $attributes['guest_id'] ??= $this->listed($attributes)->id;
        $person = $stay->people()->create($attributes);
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

    /** What goes on the room's row: the existing guest staff chose ("Yes, use this guest"), else what was typed. */
    private function attributes(array $d): array
    {
        if (!empty($d['guest_id']) && ($g = Guest::find($d['guest_id']))) {
            return [
                'guest_id' => $g->id, 'initials' => $g->initials ?: null, 'name' => trim($g->first_name . ' ' . $g->last_name),
                'email' => $g->email, 'phone' => $g->phone ? mb_substr($g->phone, 0, 40) : null,
            ];
        }

        $typed = PersonName::fromForm($d['initials'] ?? null, $d['name'] ?? '');
        $blank = fn ($v) => trim((string) $v) === '' ? null : trim((string) $v);

        return [
            'initials' => $typed['initials'] ?: null, 'name' => $typed['name'],
            'email' => $blank($d['email'] ?? null) ? mb_strtolower($blank($d['email'])) : null,
            'phone' => $blank($d['phone'] ?? null),
        ];
    }

    /**
     * A typed person is saved in the guest list before going on the room, so both hold the same details. Same rule as the main
     * guest: an email that already belongs to a guest has to be chosen ("Yes, use this guest"), never typed under another name.
     */
    private function listed(array $a): Guest
    {
        if ($a['email'] && ($other = Guest::where('email', $a['email'])->first())) {
            throw ValidationException::withMessages(['email' => 'A guest with this email already exists (' . $other->displayName() . '). Use the existing guest, change the email, or leave it blank.']);
        }
        [$first, $last] = PersonName::split($a['name']);

        return Guest::create(['initials' => $a['initials'] ?? '', 'first_name' => $first, 'last_name' => $last, 'email' => $a['email'], 'phone' => $a['phone'], 'source' => 'staff']);
    }
}
