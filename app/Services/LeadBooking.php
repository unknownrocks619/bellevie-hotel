<?php
namespace App\Services;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Lead;
use App\Models\LeadItem;
use App\Models\Room;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Turns the room requirements of a confirmed lead into confirmed bookings. All or nothing: if any room
 * is missing or taken, a ValidationException lists why and nothing is created. Call it inside a
 * transaction, so the lead is not marked won either.
 */
class LeadBooking
{
    public function create(Lead $lead): Collection
    {
        $lead->load('items');

        if (!auth()->user()?->canRoute('admin.bookings.store')) {
            $this->fail(['You don\'t have permission to create bookings.']);
        }
        if ($existing = $lead->activeBookings()->pluck('booking_reference')->join(', ')) {
            $this->fail(["This lead already has a booking ({$existing})."]);
        }
        // A lead that was invoiced directly (from its proforma, before any booking) can still get its booking, as a record of the stay:
        // the invoice is attached to it and the stay is marked checked out, so nothing is invoiced twice.
        $invoices = $lead->invoices()->get();
        $record = $invoices->isNotEmpty();

        if ($why = $lead->taxDocumentBlocker()) {
            $this->fail([$why]);
        }
        if (!$record && $lead->payments()->exists()) {
            $this->fail(['Payments were recorded on this lead. Remove them before creating a booking, so they are not left behind.']);
        }

        $problems = [];
        if (!$lead->email) {
            $problems[] = 'Add an email address to the lead: a booking needs one.';
        }
        $lines = $lead->items->where('category', 'room');
        $undated = $lines->contains(function ($line) use ($lead) {
            [$in, $out] = $line->stay($lead);

            return !$in || !$out || $out->lte($in);
        });
        if ($undated || ($lines->isEmpty() && (!$lead->check_in || !$lead->check_out))) {
            $problems[] = 'Set the check-in and check-out dates on the lead, or on each room line.';
        }
        if ($lines->isEmpty()) {
            $problems[] = 'Add the room to the lead\'s requirements first.';
        }
        if ($problems) {
            $this->fail($problems);
        }

        $plan = $this->plan($lead, $lines);
        if ($record && count($plan) > 1 && $lead->payments()->exists()) {
            $this->fail(['Payments were recorded on this lead and it would become ' . count($plan) . ' separate bookings: a payment can\'t be split between them. Remove the payments or book the rooms together first.']);
        }

        $parts = preg_split('/\s+/', trim($lead->contact_name), 2);
        $guest = $lead->guest ?? Guest::firstOrCreate(['email' => $lead->email], [
            'first_name' => $parts[0],
            'last_name'  => $parts[1] ?? '',
            'phone'      => $lead->phone,
            'source'     => 'staff',
        ]);

        $notes = $this->notes($lead);
        $adults = $this->share(max((int) $lead->adults, count($plan)), count($plan));
        $children = $this->share((int) $lead->children, count($plan));

        $bookings = collect($plan)->map(function (array $p, int $i) use ($lead, $guest, $parts, $notes, $adults, $children, $record) {
            [$room, $price, $in, $out] = $p;
            $nights = (int) $in->diffInDays($out);
            $subtotal = round($nights * $price, 2);

            $booking = new Booking([
                'room_id'          => $room->id,
                'guest_id'         => $guest->id,
                'guest_first_name' => $parts[0],
                'guest_last_name'  => $parts[1] ?? '',
                'guest_email'      => $lead->email,
                'guest_phone'      => $lead->phone,
                'check_in'         => $in->toDateString(),
                'check_out'        => $out->toDateString(),
                'nights'           => $nights,
                'adults'           => $adults[$i],
                'children'         => $children[$i],
                'price_per_night'  => $price,
                'subtotal'         => $subtotal,
                'tax_amount'       => 0,
                'total_amount'     => $subtotal,
                'status'           => $record ? 'checked_out' : 'confirmed',   // an invoiced lead's stay is already over: the booking is a record
                'payment_status'   => 'pending',
                'special_requests' => $lead->special_requirements,
                'internal_notes'   => $notes,
                'source'           => 'admin',
            ]);
            $booking->lead_id = $lead->id;
            if ($lead->tax_exempt) {
                $booking->fill($booking->exempted()); // an exempt lead's stay carries no tax (an inclusive room price has it taken out)
            }
            $booking->save();
            if ($record) {
                $booking->onCheckedOut(); // completed_at, guest stats; before the invoice is attached, because an invoiced booking is frozen
            }

            return $booking;
        });

        if ($record) {
            $this->attachInvoices($lead, $bookings, $invoices);
        }

        $lead->update(['guest_id' => $guest->id, 'booking_id' => $lead->booking_id ?? $bookings->first()->id]);
        $lead->log('system', 'Booked: ' . $bookings->map(fn (Booking $b) => "{$b->booking_reference} ({$b->room->name}"
            . ', ' . LeadItem::stayText($b->check_in, $b->check_out) . ')')->join(', ')
            . ($record ? "\nAlready invoiced ({$invoices->map->displayNumber()->join(', ')}): the invoice is attached and the stay is recorded as checked out." : ''));

        return $bookings;
    }

    /**
     * The lead's own invoice(s) now cover the new booking(s) (the same link a collated invoice uses, so the bookings are frozen
     * like any invoiced stay), the payments recorded on the lead move to the booking, and the payment status is recalculated.
     */
    private function attachInvoices(Lead $lead, Collection $bookings, Collection $invoices): void
    {
        foreach ($invoices as $invoice) {
            $weights = $bookings->map(fn (Booking $b) => (float) $b->subtotal);
            $sum = $weights->sum();
            $left = round((float) $invoice->total, 2);
            foreach ($bookings->values() as $i => $b) {
                $last = $i === $bookings->count() - 1;
                $share = $last ? $left : round((float) $invoice->total * ($sum > 0 ? $weights[$i] / $sum : 1 / $bookings->count()), 2);
                $left = round($left - $share, 2);
                $invoice->bookings()->syncWithoutDetaching([$b->id => ['amount' => $share]]);
            }
        }

        $first = $bookings->first();
        \App\Models\BookingPayment::withTrashed()->where('lead_id', $lead->id)->update(['booking_id' => $first->id, 'lead_id' => null]);

        foreach ($bookings as $b) {
            $b->refresh()->refreshPaymentStatus();
            $b->recalculateGuestStats();
        }
    }

    /** One [room, nightly price, check-in, check-out] per room needed. Rooms asked for by number are taken first. */
    private function plan(Lead $lead, Collection $lines): array
    {
        $plan = [];
        $taken = [];
        $problems = [];
        foreach ($lines->sortBy(fn ($l) => $l->room_id ? 0 : 1) as $line) {
            $wanted = max(1, (int) ceil((float) $line->quantity));
            $name = $line->description ?: 'Room';
            [$in, $out] = $line->stay($lead);
            $range = LeadItem::stayText($in, $out);
            // Rooms already planned for overlapping nights; the same room can serve two separate stays.
            $busy = collect($taken)->filter(fn (array $t) => $t[1]->lt($out) && $t[2]->gt($in))->pluck(0)->all();

            if ($line->room_id) {
                if ($wanted > 1) {
                    $problems[] = "{$name}: one room can't be booked {$wanted} times. Set its quantity to 1 and add the other rooms as their own lines.";
                    continue;
                }
                $candidates = Room::whereKey($line->room_id);
            } elseif ($line->room_type_id) {
                $candidates = Room::where('room_type_id', $line->room_type_id)->orderBy('sort_order')->orderBy('room_number');
            } else {
                $problems[] = "{$name}: choose a room or room type on this requirement line.";
                continue;
            }

            // Locked so two people can't book the same room at the same moment.
            $rooms = $candidates->active()->lockForUpdate()->get()->whereNotIn('id', $busy);
            $clashes = \App\Models\BookingPerson::clashing($in, $out, $rooms->modelKeys())->with('booking')->get()->groupBy('room_id');
            $free = $rooms->reject(fn (Room $r) => $clashes->has($r->id))->take($wanted);

            if ($free->count() < $wanted) {
                if ($line->room_id) {
                    $why = $clashes->flatten()->map(fn (\App\Models\BookingPerson $p) => "{$p->booking->booking_reference}, {$p->check_in->format('d M')} – {$p->check_out->format('d M')}")->join('; ');
                    $problems[] = "{$name} is not available {$range}" . ($why ? " (booked: {$why})." : (in_array($line->room_id, $busy) ? ' (listed twice).' : ' (room is inactive).'));
                } else {
                    $problems[] = "{$name}: {$free->count()} of {$wanted} " . ($wanted === 1 ? 'room' : 'rooms') . " free {$range}.";
                }
                continue;
            }

            foreach ($free as $room) {
                $taken[] = [$room->id, $in, $out];
                // The rate quoted on the lead wins over the room's list price.
                $plan[] = [$room, (float) $line->unit_price > 0 ? (float) $line->unit_price : (float) $room->price_per_night, $in, $out];
            }
        }

        if ($problems) {
            $this->fail($problems);
        }

        return $plan;
    }

    /** What the booking itself can't hold: other requirement lines and the quoted terms. */
    private function notes(Lead $lead): string
    {
        $notes = ["From lead {$lead->reference}" . ($lead->organization ? " ({$lead->organization})" : '') . '.'];
        $others = $lead->items->where('category', '!=', 'room');
        if ($others->isNotEmpty()) {
            $notes[] = 'Also agreed (add on the invoice): ' . $others->map->summary->join('; ');
        }
        if ($pf = $lead->currentProformas()->first()) {
            $notes[] = "Quoted on proforma {$pf->number}"
                . ((float) $pf->discount > 0 ? ', discount ' . number_format((float) $pf->discount, 2) : '') . '.';
        }

        return implode("\n", $notes);
    }

    /** Split people over the rooms as evenly as possible. */
    private function share(int $people, int $rooms): array
    {
        return array_map(fn ($i) => intdiv($people, $rooms) + ($i < $people % $rooms ? 1 : 0), range(0, $rooms - 1));
    }

    private function fail(array $problems): never
    {
        throw ValidationException::withMessages(['booking' => $problems]);
    }
}
