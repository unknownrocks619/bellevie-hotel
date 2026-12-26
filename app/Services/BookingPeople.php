<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPerson;
use App\Models\Guest;
use App\Models\Room;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Everything that changes the people on a booking (add, remove, contact details, room, dates, rate, primary contact).
 * Each change checks the room is free, rewrites the booking's summary (Booking::syncFromPeople) and reports the money
 * change to the super admin. Nothing here works on an invoiced booking: the invoice has to be deleted first.
 */
class BookingPeople
{
    /** Fail with a message on $field when the room is held by another booking on any of those nights. */
    public function assertFree(Booking $booking, int $roomId, $checkIn, $checkOut, string $field): void
    {
        if (in_array($booking->status, ['cancelled', 'no_show'], true)) {
            return;
        }
        $this->refuseClash($booking, $roomId, $checkIn, $checkOut, $field);
    }

    /**
     * A cancelled or no-show booking has let its rooms go, and they may have been booked since: before it comes back, every
     * person's room must still be free for their nights. Call inside the transaction that changes the status.
     */
    public function assertStillFree(Booking $booking, string $field): void
    {
        foreach ($booking->people()->get() as $p) {
            if ($p->room_id) {
                $this->refuseClash($booking, $p->room_id, $p->check_in, $p->check_out, $field, ' Change the room or dates of this booking first, then set the status again.');
            }
        }
    }

    private function refuseClash(Booking $booking, int $roomId, $checkIn, $checkOut, string $field, string $then = ''): void
    {
        // Locked so the room can't be booked for these nights at the same moment.
        Room::whereKey($roomId)->lockForUpdate()->first();
        $clash = BookingPerson::clashing($checkIn, $checkOut, [$roomId], $booking->id ?: null)->with('booking')->first();
        if ($clash) {
            throw ValidationException::withMessages([
                $field => "The room is not available: booking {$clash->booking->booking_reference} has it {$clash->check_in->format('d M Y')} – {$clash->check_out->format('d M Y')}.{$then}",
            ]);
        }
    }

    /** Link (or create) the CRM guest for a person that has an email, so past stays are counted. */
    public function guestFor(array $data): ?Guest
    {
        if (empty($data['email'])) {
            return null;
        }

        return Guest::firstOrCreate(['email' => $data['email']], [
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'] ?? '', 'phone' => $data['phone'] ?? null, 'source' => 'staff',
        ]);
    }

    /** Add a person: [first_name, last_name, email, phone, room_id, check_in, check_out, price_per_night?, adults?, children?]. */
    public function add(Booking $booking, array $data, bool $primary = false): BookingPerson
    {
        $booking->assertNotInvoiced();

        return DB::transaction(function () use ($booking, $data, $primary) {
            $room = Room::findOrFail($data['room_id']);
            $this->assertFree($booking, $room->id, $data['check_in'], $data['check_out'], 'check_in');
            $price = array_key_exists('price_per_night', $data) && $data['price_per_night'] !== null && $data['price_per_night'] !== ''
                ? (float) $data['price_per_night'] : (float) $room->price_per_night;

            $person = new BookingPerson([
                'booking_id' => $booking->id, 'guest_id' => $this->guestFor($data)?->id,
                'first_name' => $data['first_name'], 'last_name' => $data['last_name'] ?? '',
                'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null,
                'is_primary' => $primary, 'room_id' => $room->id,
                'check_in' => $data['check_in'], 'check_out' => $data['check_out'], 'price_per_night' => $price,
                'adults' => max(1, (int) ($data['adults'] ?? 1)), 'children' => (int) ($data['children'] ?? 0),
                'sort_order' => (int) $booking->people()->max('sort_order') + 1,
            ]);
            $person->save();
            $booking->unsetRelation('people');
            $booking->syncFromPeople($booking->people()->count() > 1 ? ["Person added — {$person->full_name}" => [null, $person->roomLabel() . ', ' . $person->nights . ' nights']] : []);
            $booking->recalculateGuestStats();

            return $person;
        });
    }

    /** Name, email, phone and head-count of one person. The primary contact's details are mirrored onto the booking. */
    public function updateDetails(Booking $booking, BookingPerson $person, array $data): void
    {
        $booking->assertNotInvoiced();
        DB::transaction(function () use ($booking, $person, $data) {
            $person->fill(array_intersect_key($data, array_flip(['first_name', 'last_name', 'email', 'phone', 'adults', 'children'])));
            if ($person->isDirty('email') || !$person->guest_id) {
                $person->guest_id = $this->guestFor(['email' => $person->email, 'first_name' => $person->first_name, 'last_name' => $person->last_name, 'phone' => $person->phone])?->id;
            }
            $person->save();
            $booking->unsetRelation('people');
            $booking->syncFromPeople();
            $booking->recalculateGuestStats();
        });
    }

    public function changeDates(Booking $booking, BookingPerson $person, string $checkIn, string $checkOut): bool
    {
        $booking->assertNotInvoiced();
        if ($person->check_in->toDateString() === $checkIn && $person->check_out->toDateString() === $checkOut) {
            return false;
        }
        DB::transaction(function () use ($booking, $person, $checkIn, $checkOut) {
            $this->assertFree($booking, (int) $person->room_id, $checkIn, $checkOut, 'check_in');
            $old = [$person->check_in->format('d M Y'), $person->check_out->format('d M Y'), $person->nights, (float) $person->subtotal];
            $person->fill(['check_in' => $checkIn, 'check_out' => $checkOut])->save();
            $this->summarise($booking, $person, [
                "Stay — {$person->full_name}" => [$old[0] . ' – ' . $old[1], $person->check_in->format('d M Y') . ' – ' . $person->check_out->format('d M Y')],
                "Subtotal — {$person->full_name}" => [$old[3], (float) $person->subtotal],
            ]);
        });

        return true;
    }

    /** Move a person to another room (must be free for their nights). The rate becomes the new room's list price unless given. */
    public function changeRoom(Booking $booking, BookingPerson $person, int $roomId, $price = null): bool
    {
        $booking->assertNotInvoiced();
        $price = ($price === null || $price === '') ? null : (float) $price;
        if ((int) $person->room_id === $roomId && $price === null) {
            return false;
        }
        DB::transaction(function () use ($booking, $person, $roomId, $price) {
            $room = Room::findOrFail($roomId);
            $this->assertFree($booking, $room->id, $person->check_in, $person->check_out, 'room_id');
            $oldRoom = $person->roomLabel();
            $oldPrice = (float) $person->price_per_night;
            $oldSubtotal = (float) $person->subtotal;
            $person->fill(['room_id' => $room->id, 'price_per_night' => $price ?? (float) $room->price_per_night])->save();
            $person->unsetRelation('room');
            $this->summarise($booking, $person, [
                "Room — {$person->full_name}" => [$oldRoom, $person->roomLabel()],
                "Rate — {$person->full_name}" => [$oldPrice, (float) $person->price_per_night],
                "Subtotal — {$person->full_name}" => [$oldSubtotal, (float) $person->subtotal],
            ]);
        });

        return true;
    }

    /**
     * Change a person's room, dates and rate in one go (the inline editor on the booking page). One availability check,
     * one recalculation and one amount alert for everything. Pass only the parts that may change; a new room without a
     * rate takes that room's list price. Returns the labels of what changed (empty = nothing).
     */
    public function changeStay(Booking $booking, BookingPerson $person, array $in): array
    {
        $booking->assertNotInvoiced();
        $roomId   = (int) ($in['room_id'] ?? $person->room_id);
        $checkIn  = (string) ($in['check_in'] ?? $person->check_in->toDateString());
        $checkOut = (string) ($in['check_out'] ?? $person->check_out->toDateString());
        $roomMoved  = $roomId !== (int) $person->room_id;
        $datesMoved = $checkIn !== $person->check_in->toDateString() || $checkOut !== $person->check_out->toDateString();
        $price = array_key_exists('price_per_night', $in) && $in['price_per_night'] !== null && $in['price_per_night'] !== '' ? (float) $in['price_per_night'] : null;
        $rateMoved = $price !== null && $price !== (float) $person->price_per_night;
        if ($roomMoved && $price === null) {
            $rateMoved = true;   // follows the new room's list price
        }
        if (!$roomMoved && !$datesMoved && !$rateMoved) {
            return [];
        }

        return DB::transaction(function () use ($booking, $person, $roomId, $checkIn, $checkOut, $price, $roomMoved, $datesMoved, $rateMoved) {
            $room = Room::findOrFail($roomId);
            if ($roomMoved || $datesMoved) {
                $this->assertFree($booking, $room->id, $checkIn, $checkOut, $roomMoved ? 'room_id' : 'check_in');
            }
            $oldRoom = $person->roomLabel();
            $oldStay = $person->check_in->format('d M Y') . ' – ' . $person->check_out->format('d M Y');
            $oldPrice = (float) $person->price_per_night;
            $oldSubtotal = (float) $person->subtotal;
            $person->fill([
                'room_id' => $room->id, 'check_in' => $checkIn, 'check_out' => $checkOut,
                'price_per_night' => $price ?? ($roomMoved ? (float) $room->price_per_night : $oldPrice),
            ])->save();
            $person->unsetRelation('room');
            $changes = [];
            $done = [];
            if ($roomMoved) { $changes["Room — {$person->full_name}"] = [$oldRoom, $person->roomLabel()]; $done[] = 'room'; }
            if ($datesMoved) { $changes["Stay — {$person->full_name}"] = [$oldStay, $person->check_in->format('d M Y') . ' – ' . $person->check_out->format('d M Y')]; $done[] = 'dates'; }
            if ($rateMoved) { $changes["Rate — {$person->full_name}"] = [$oldPrice, (float) $person->price_per_night]; $done[] = 'rate'; }
            $changes["Subtotal — {$person->full_name}"] = [$oldSubtotal, (float) $person->subtotal];
            $this->summarise($booking, $person, $changes);

            return $done;
        });
    }

    public function changePrice(Booking $booking, BookingPerson $person, float $price): bool
    {
        $booking->assertNotInvoiced();
        if ((float) $person->price_per_night === $price) {
            return false;
        }
        DB::transaction(function () use ($booking, $person, $price) {
            $oldPrice = (float) $person->price_per_night;
            $oldSubtotal = (float) $person->subtotal;
            $person->fill(['price_per_night' => $price])->save();
            $this->summarise($booking, $person, [
                "Rate — {$person->full_name}" => [$oldPrice, $price],
                "Subtotal — {$person->full_name}" => [$oldSubtotal, (float) $person->subtotal],
            ]);
        });

        return true;
    }

    /** Remove a person. The primary contact can't be removed until someone else is made primary. */
    public function remove(Booking $booking, BookingPerson $person): void
    {
        $booking->assertNotInvoiced();
        if ($booking->people()->count() <= 1) {
            throw ValidationException::withMessages(['person' => 'A booking needs at least one person.']);
        }
        if ($person->is_primary) {
            throw ValidationException::withMessages(['person' => 'Make someone else the primary contact before removing ' . $person->full_name . '.']);
        }
        DB::transaction(function () use ($booking, $person) {
            $label = "Person removed — {$person->full_name}";
            $value = [$person->roomLabel() . ', ' . $person->nights . ' nights', null];
            $person->delete();
            $booking->unsetRelation('people');
            $booking->syncFromPeople([$label => $value]);
        });
    }

    /** Rewrite the booking summary after a change; the per-person lines are only added to the alert on multi-person bookings. */
    private function summarise(Booking $booking, BookingPerson $person, array $changes): void
    {
        $booking->unsetRelation('people');
        $booking->syncFromPeople($booking->people()->count() > 1 ? $changes : []);
        $booking->recalculateGuestStats();
    }

    // ---- Check-in / check-out: per person, or everyone at once ----

    /** A person can only be checked in or out while the booking is going ahead and not invoiced. */
    private function assertCanCheck(Booking $booking, string $what): void
    {
        $booking->assertNotInvoiced();
        if (!in_array($booking->status, ['confirmed', 'checked_in'], true)) {
            $why = match ($booking->status) {
                'pending'     => 'Confirm the booking first.',
                'checked_out' => 'This stay is already complete.',
                default       => 'A ' . strtolower(Booking::STATUSES[$booking->status] ?? $booking->status) . ' booking can\'t be checked ' . $what . '.',
            };
            throw ValidationException::withMessages(['person' => $why]);
        }
    }

    /**
     * After a person (or everyone) was checked in / out: checked out when every person is out, checked in once anyone
     * is in. Returns true when this completed the stay (the page then offers the review / thank-you prompt).
     */
    private function settle(Booking $booking): bool
    {
        $booking->unsetRelation('people');
        $p = $booking->stayProgress();
        $old = $booking->status;
        $new = $p['out'] === $p['total'] ? 'checked_out' : ($p['in'] + $p['out'] > 0 ? 'checked_in' : $old);
        if ($new === $old) {
            return false;
        }
        $booking->setStatusFromPeople($new);
        if ($new === 'checked_out') {
            $booking->onCheckedOut();

            return true;
        }

        return false;
    }

    public function checkIn(Booking $booking, BookingPerson $person): bool
    {
        $this->assertCanCheck($booking, 'in');
        if ($person->checked_in_at) {
            throw ValidationException::withMessages(['person' => $person->full_name . ' is already checked in.']);
        }

        return DB::transaction(function () use ($booking, $person) {
            $person->forceFill(['checked_in_at' => now(), 'checked_in_by' => auth()->id()])->save();
            $booking->logToLeads('stay', "{$person->full_name} checked in — {$booking->booking_reference} ({$person->roomLabel()})");

            return $this->settle($booking);
        });
    }

    public function checkOut(Booking $booking, BookingPerson $person): bool
    {
        $this->assertCanCheck($booking, 'out');
        if (!$person->checked_in_at) {
            throw ValidationException::withMessages(['person' => 'Check ' . $person->full_name . ' in first.']);
        }
        if ($person->checked_out_at) {
            throw ValidationException::withMessages(['person' => $person->full_name . ' is already checked out.']);
        }

        return DB::transaction(function () use ($booking, $person) {
            $person->forceFill(['checked_out_at' => now(), 'checked_out_by' => auth()->id()])->save();
            $booking->logToLeads('stay', "{$person->full_name} checked out — {$booking->booking_reference} ({$person->roomLabel()})");

            return $this->settle($booking);
        });
    }

    /** Check in everyone who hasn't arrived yet. Returns [people checked in, stay completed]. */
    public function checkInAll(Booking $booking): array
    {
        $this->assertCanCheck($booking, 'in');
        $waiting = $booking->people()->whereNull('checked_in_at')->get();
        if ($waiting->isEmpty()) {
            throw ValidationException::withMessages(['person' => 'Everyone is already checked in.']);
        }

        return DB::transaction(function () use ($booking, $waiting) {
            foreach ($waiting as $p) {
                $p->forceFill(['checked_in_at' => now(), 'checked_in_by' => auth()->id()])->save();
            }
            $booking->logToLeads('stay', 'Checked in: ' . $waiting->pluck('full_name')->join(', ') . " — {$booking->booking_reference}");

            return [$waiting->count(), $this->settle($booking)];
        });
    }

    /** Check out everyone who is in house (people who never arrived are checked in at the same time, so the stay can close). */
    public function checkOutAll(Booking $booking): array
    {
        $this->assertCanCheck($booking, 'out');
        $open = $booking->people()->whereNull('checked_out_at')->get();
        if ($open->isEmpty()) {
            throw ValidationException::withMessages(['person' => 'Everyone is already checked out.']);
        }

        return DB::transaction(function () use ($booking, $open) {
            foreach ($open as $p) {
                $p->forceFill([
                    'checked_in_at' => $p->checked_in_at ?? now(), 'checked_in_by' => $p->checked_in_at ? $p->checked_in_by : auth()->id(),
                    'checked_out_at' => now(), 'checked_out_by' => auth()->id(),
                ])->save();
            }
            $booking->logToLeads('stay', 'Checked out: ' . $open->pluck('full_name')->join(', ') . " — {$booking->booking_reference}");

            return [$open->count(), $this->settle($booking)];
        });
    }
}
