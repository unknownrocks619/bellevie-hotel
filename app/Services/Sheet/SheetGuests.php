<?php

namespace App\Services\Sheet;

use App\Models\Guest;
use App\Models\Sheet\Stay;
use App\Support\PersonName;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps the CRM guest list and the Daily Sheet stays in step (names follow App\Support\PersonName: initials apart, "Title Case").
 *
 * - Sheet guests: the sheet only has a name, so a guest is found by the slug of the name without initials ("Mr. NWANZIA Moses" and
 *   "nwanzia moses" are one person). Only guests of the same source are matched, so a website guest with the same name is never merged.
 * - Staff entries: the guest is saved in the guest list first (or an existing guest is chosen), then its details are copied onto the stay.
 * - `cs_stays.guest_id` is only a reference to guests.id (no foreign key); the stay keeps its own copy of initials and name.
 */
class SheetGuests
{
    /** @var array<string, array<string, int>> source => [name slug => guest id] */
    private array $known = [];

    public int $created = 0;

    /** Same person, spelled alike: the slug of the name without its initials. */
    public static function key(string $name): string
    {
        return PersonName::slug($name);
    }

    /** The name without leading initials, in Title Case. */
    public static function cleanName(string $name): string
    {
        return PersonName::parse($name)['name'];
    }

    /** The guest of that name and source, created when new. Null when there is no usable name. */
    public function ensure(string $name, string $source = 'google_sheet'): ?Guest
    {
        $p = PersonName::parse($name);
        $key = PersonName::slug($name);
        if (mb_strlen($key) < 2) {
            return null;
        }
        $this->known[$source] ??= Guest::where('source', $source)->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (Guest $g) => [PersonName::slug(trim($g->first_name . ' ' . $g->last_name)) => $g->id])->all();
        if (isset($this->known[$source][$key])) {
            $guest = Guest::find($this->known[$source][$key]);
            if ($guest && !$guest->initials && $p['initials'] !== '') {
                $guest->update(['initials' => $p['initials']]);
            }

            return $guest;
        }
        [$first, $last] = PersonName::split($p['name']);
        $guest = Guest::create(['initials' => $p['initials'], 'first_name' => mb_substr($first, 0, 120), 'last_name' => mb_substr($last, 0, 120), 'source' => $source]);
        $this->known[$source][$key] = $guest->id;
        $this->created++;

        return $guest;
    }

    /**
     * Guests that already hold this email or phone number (staff are asked whether to use them). Phone numbers match on their
     * digits, ignoring spaces, "+" and dashes: the last 9 digits when there are that many.
     *
     * @return \Illuminate\Support\Collection<int, array{guest: Guest, by: string}>
     */
    public function matches(?string $email, ?string $phone, ?int $exceptId = null): \Illuminate\Support\Collection
    {
        $found = collect();
        $email = trim((string) $email) === '' ? null : mb_strtolower(trim((string) $email));
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if ($email && ($g = Guest::where('email', $email)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->first())) {
            $found->put($g->id, ['guest' => $g, 'by' => 'email']);
        }
        if (strlen($digits) >= 7) {
            $tail = substr($digits, -9);
            Guest::whereNotNull('phone')->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
                ->whereRaw("RIGHT(REGEXP_REPLACE(phone, '[^0-9]', ''), ?) = ?", [strlen($tail), $tail])->limit(5)->get()
                ->each(function (Guest $g) use ($found) {
                    $found->put($g->id, ['guest' => $g, 'by' => $found->has($g->id) ? 'email and phone' : 'phone']);
                });
        }

        return $found->values();
    }

    /**
     * What a stay form puts on the stay (initials, name, email, phone, requests, guest id). `$d`: guest_initials, guest_name, email,
     * phone, special_requests, guest_id (an existing guest the staff chose to use).
     *
     * The stay keeps its own copy of these details; the guest list and the stay never change each other afterwards:
     *  - guest_id given ("Yes, use this guest"): that guest's details are copied onto the stay, replacing what was typed.
     *  - editing a stay (`$stay`): only the stay changes. A blank email / phone from staff who cannot see contacts keeps the stored one.
     *  - new check-in: the guest is saved in the guest list first (an email that already belongs to a guest must be chosen, emails are
     *    unique there), then the details are copied onto the stay.
     *
     * @return array<string, mixed> columns for cs_stays
     */
    public function forForm(array $d, ?Stay $stay = null): array
    {
        $typed = PersonName::fromForm($d['guest_initials'] ?? null, $d['guest_name'] ?? '');
        $blank = fn ($v) => trim((string) $v) === '' ? null : trim((string) $v);
        $email = $blank($d['email'] ?? null);
        $email = $email ? mb_strtolower($email) : null;
        $phone = $blank($d['phone'] ?? null);
        $requests = $blank($d['special_requests'] ?? null);

        if (!empty($d['guest_id']) && ($chosen = Guest::find($d['guest_id']))) {
            return [
                'guest_id' => $chosen->id, 'guest_initials' => $chosen->initials ?: null, 'guest_name' => trim($chosen->first_name . ' ' . $chosen->last_name),
                'guest_email' => $chosen->email, 'guest_phone' => $chosen->phone ? mb_substr($chosen->phone, 0, 40) : null,
                'special_requests' => $chosen->special_requests ? mb_substr($chosen->special_requests, 0, 500) : null,
            ];
        }

        if ($stay) {
            $masked = !\App\Support\Contact::visible();

            return [
                'guest_initials' => $typed['initials'] ?: null, 'guest_name' => $typed['name'],
                'guest_email' => $masked && !$email ? $stay->guest_email : $email,
                'guest_phone' => $masked && !$phone ? $stay->guest_phone : $phone,
                'special_requests' => $requests,
            ];
        }

        if ($email && ($other = Guest::where('email', $email)->first())) {
            throw ValidationException::withMessages(['email' => 'A guest with this email already exists (' . $other->displayName() . '). Use the existing guest, or change the email.']);
        }
        [$first, $last] = PersonName::split($typed['name']);
        $guest = Guest::create(['initials' => $typed['initials'], 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => $phone, 'special_requests' => $requests, 'source' => 'staff']);

        return ['guest_id' => $guest->id, 'guest_initials' => $typed['initials'] ?: null, 'guest_name' => $typed['name'], 'guest_email' => $email, 'guest_phone' => $phone, 'special_requests' => $requests];
    }

    /** Link every stay that has no guest yet (sheet rows from the sync, older stays). Returns how many guests were created. */
    public function linkStays(): int
    {
        Stay::whereNull('guest_id')->where('status', '!=', 'cancelled')->orderBy('id')->each(function (Stay $stay) {
            if ($guest = $this->ensure(PersonName::display($stay->guest_initials, $stay->guest_name))) {
                $stay->forceFill(['guest_id' => $guest->id])->saveQuietly();
                if (!$stay->guest_initials && $guest->initials) {
                    DB::table('cs_stays')->where('id', $stay->id)->update(['guest_initials' => $guest->initials]);
                }
            }
        });

        return $this->created;
    }
}
