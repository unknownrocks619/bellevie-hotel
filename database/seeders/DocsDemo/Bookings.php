<?php

namespace Database\Seeders\DocsDemo;

use App\Http\Controllers\Admin\BookingInvoiceController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Models\Booking;
use App\Models\BookingAlert;
use App\Models\BookingEmail;
use App\Models\BookingPayment;
use App\Models\BookingPerson;
use App\Models\Review;
use App\Models\Setting;
use App\Services\BookingPeople;
use App\Services\CollatedInvoice;
use App\Services\Sheet\Refunds;
use Illuminate\Support\Carbon;

/** Website bookings in every status, their payments, invoices, amount alerts and reviews. */
class Bookings
{
    private int $no = 0;

    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $this->earlierMonths();
        $this->pastStays();
        $this->todayAndFuture();
        $this->changes();
        $this->reviews();
    }

    /** Company stays of the two months before this one: one collated invoice, and stays still waiting (overdue). */
    private function earlierMonths(): void
    {
        $d = $this->demo;
        $offset = fn (Carbon $date) => (int) $d->today->diffInDays($date, false);
        $last = $offset($d->today->copy()->subMonthNoOverflow()->startOfMonth());
        $before = $offset($d->today->copy()->subMonthsNoOverflow(2)->startOfMonth());

        $t1 = $this->booking('ulric', '104', $before + 2, $before + 5, 'checked_out', ['company' => 'travel', 'source' => 'staff']);
        $t2 = $this->booking('vera', '203', $before + 8, $before + 10, 'checked_out', ['company' => 'travel', 'source' => 'staff']);
        $companies = $d->get('companies');
        $d->at($last + 2, '11:00', fn () => $d->as($d->get('owner'), function () use ($d, $companies, $t1, $t2, $before) {
            $from = $d->day($before);
            $invoice = app(CollatedInvoice::class)->create($companies['travel'], $from, $from->copy()->endOfMonth(), 'A', [$t1->id, $t2->id], [
                'issue_date' => today()->toDateString(), 'terms' => Setting::get('invoice_terms'), 'notes' => 'Monthly statement (demo).',
            ]);
            $d->keep('collatedInvoice', $invoice);
        }));
        $invoice = $d->get('collatedInvoice');
        $this->pay($t1->fresh(), (float) $t1->total_amount, 'bank_transfer', $last + 9, 'accounts');
        $this->pay($t2->fresh(), round((float) $t2->total_amount / 2, 2), 'bank_transfer', $last + 9, 'accounts');
        $d->keep('travelInvoice', $invoice);

        // Last month's company stays: not collated yet.
        $m1 = $this->booking('yara', '102', $last + 3, $last + 6, 'checked_out', ['company' => 'mining', 'source' => 'staff']);
        $m2 = $this->booking('zane', '103', $last + 10, $last + 12, 'checked_out', ['company' => 'mining', 'source' => 'staff']);
        $m1->forceFill(['collate_queued_at' => $d->moment($last + 7), 'collate_queued_by' => $d->get('accounts')->id])->save();
        $d->keep('queuedBooking', $m1);
    }

    private function pastStays(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');

        // Invoiced, with its Normalisée number.
        $alice = $this->booking('alice', '201', -30, -27, 'checked_out', ['special' => 'Late arrival, around 22:00.']);
        $this->pay($alice, (float) $alice->total_amount, 'card', -30, 'front');
        $this->invoice($alice, -27, ['normalisee_number' => 'DEMO-NRM-0001', 'normalisee_date' => $d->date(-27), 'items' => [
            ['category' => 'food', 'description' => 'Dinner (demo)', 'quantity' => 2, 'duration' => 1, 'unit_price' => 18],
            ['category' => 'service', 'description' => 'Airport transfer', 'quantity' => 1, 'duration' => 1, 'unit_price' => 25],
        ]]);
        $d->keep('invoicedBooking', $alice->fresh());

        // Invoiced, still waiting for its Normalisée number.
        $ben = $this->booking('benjamin', '204', -24, -22, 'checked_out', ['source' => 'staff']);
        $this->pay($ben, (float) $ben->total_amount, 'cash', -22, 'front');
        $this->invoice($ben, -22);
        $d->keep('unnumberedBooking', $ben->fresh());

        // Sent straight to Normalisée: only the official number.
        $sam = $this->booking('samuel', '102', -18, -15, 'checked_out');
        $this->pay($sam, (float) $sam->total_amount, 'virtual_card', -18, 'front');
        $d->at(-15, '12:00', fn () => $d->call(InvoiceController::class, 'bookingNormalisee', ['booking' => $sam->fresh()], [
            'normalisee_number' => 'DEMO-NRM-0002', 'normalisee_date' => $d->date(-15), 'amount' => (float) $sam->total_amount,
        ], $owner));

        // Checked out, part paid, not invoiced yet.
        $grace = $this->booking('grace', '301', -14, -11, 'checked_out', ['notes' => 'Balance to be paid by bank transfer.']);
        $this->pay($grace, 300, 'card', -14, 'front');
        $d->keep('partPaidBooking', $grace->fresh());

        // Invoiced with a discount that was not agreed: shows on Amount changes.
        $wendy = $this->booking('wendy', '302', -12, -7, 'checked_out');
        $this->pay($wendy, (float) $wendy->total_amount - 50, 'bank_transfer', -8, 'accounts');
        $this->invoice($wendy, -7, ['discount' => 50, 'notes' => 'Goodwill discount (demo).']);

        // Invoice issued and then deleted.
        $xavier = $this->booking('xavier', '202', -9, -6, 'checked_out');
        $this->pay($xavier, (float) $xavier->total_amount, 'cheque', -6, 'front');
        $this->invoice($xavier, -6);
        $d->at(-5, '09:30', fn () => $d->call(BookingInvoiceController::class, 'destroy', ['booking' => $xavier->fresh()], [], $owner));

        // Cancelled and refunded; and a no-show.
        $felix = $this->booking('felix', '103', 5, 8, 'cancelled', ['created' => -12]);
        $felix->forceFill(['cancelled_at' => $d->moment(-3, '10:20'), 'cancellation_reason' => 'Trip postponed by the guest.'])->save();
        $this->pay($felix, 80, 'card', -12, 'front');
        $felix->forceFill(['payment_status' => 'refunded'])->save();

        $hugo = $this->booking('hugo', '104', -2, 1, 'no_show', ['created' => -10]);
        $hugo->forceFill(['no_show_reason' => 'No contact from guest', 'no_show_at' => $d->moment(-1, '09:00'), 'no_show_by' => $d->get('front')->id])->save();
        $d->keep('noShowBooking', $hugo);

        $this->booking('dana', '105', -45, -43, 'cancelled', ['created' => -60, 'guest' => ['Ms', 'Dana', 'Mockup']]);
    }

    private function todayAndFuture(): void
    {
        $d = $this->demo;

        // Arriving today.
        $alice = $this->booking('alice', '201', 0, 3, 'confirmed', ['created' => -8, 'special' => 'Quiet room on a high floor.']);
        $this->pay($alice, (float) $alice->total_amount, 'virtual_card', -8, 'front');
        $this->booking('kira', '202', 0, 2, 'confirmed', ['created' => -4]);
        $this->booking('dana', '203', 0, 4, 'confirmed', ['created' => -6, 'company' => 'ngo', 'source' => 'staff', 'exempt' => true, 'guest' => ['Ms', 'Noor', 'Placeholder']]);

        // Leaving today.
        $leon = $this->booking('leon', '204', -3, 0, 'checked_in');
        $this->pay($leon, 150, 'cash', -3, 'front');
        $mira = $this->booking('mira', '101', -2, 0, 'checked_in');
        $this->pay($mira, (float) $mira->total_amount, 'card', -2, 'front');

        // In house: the "rich" booking with two people in two rooms.
        $rich = $this->booking('chloe', '301', -1, 3, 'checked_in', [
            'created' => -15, 'company' => 'mining', 'source' => 'website', 'with' => ['daniel', '302'],
            'special' => 'Two rooms next to each other if possible. Breakfast at 07:00.', 'notes' => 'Company pays the rooms; extras are paid by the guests.',
        ]);
        $this->pay($rich, 400, 'bank_transfer', -10, 'accounts');
        $this->pay($rich, 250, 'card', -1, 'front');
        $d->keep('richBooking', $rich->fresh());

        $olive = $this->booking('olive', '102', -2, 2, 'checked_in');
        $this->pay($olive, (float) $olive->total_amount, 'other', -2, 'front');

        // Future: website requests awaiting confirmation, and confirmed stays (some rooms busy, one empty).
        $this->booking('nolan', '103', 4, 7, 'pending', ['created' => -1]);
        $this->booking('tara', '104', 9, 11, 'pending', ['created' => 0]);
        $this->booking('zane', '302', 10, 13, 'pending', ['created' => 0, 'children' => 2]);
        $q = $this->booking('quinn', '201', 6, 9, 'confirmed', ['created' => -5]);
        $this->pay($q, 100, 'card', -5, 'front');
        $this->booking('rosa', '202', 12, 16, 'confirmed', ['created' => -3]);
        $yara = $this->booking('yara', '204', 5, 12, 'confirmed', ['created' => -7, 'source' => 'staff']);
        $d->keep('datesBooking', $yara);
        $this->booking('pascal', '101', 3, 10, 'confirmed', ['created' => -9]);
        $this->booking('irene', '101', 12, 20, 'confirmed', ['created' => -9]);
        $this->booking('julian', '101', 20, 29, 'confirmed', ['created' => -9]);
        $this->booking('vera', '102', 8, 15, 'confirmed', ['created' => -2]);
    }

    /** Changes that put rows on the Amount changes page (some already reviewed), and an email on the rich booking. */
    private function changes(): void
    {
        $d = $this->demo;
        $people = app(BookingPeople::class);

        $rich = $d->get('richBooking');
        $d->at(0, '08:30', fn () => $d->as($d->get('front'), fn () => $people->changePrice($rich, $rich->people()->get()->last(), 165.0)));

        $yara = $d->get('datesBooking');
        $d->at(-4, '14:00', fn () => $d->as($d->get('front'), fn () => $people->changeDates($yara, $yara->people()->first(), $d->date(5), $d->date(11))));
        BookingAlert::where('booking_id', $yara->id)->update(['reviewed_at' => $d->moment(-3, '09:00'), 'reviewed_by' => $d->get('owner')->id]);

        $part = $d->get('partPaidBooking');
        $d->at(-11, '12:00', fn () => $d->as($d->get('front'), fn () => BookingAlert::raise($part, 'payment', ['Payment status' => ['pending', 'partial']])));

        $hotel = Setting::get('hotel_name');
        $d->at(-14, '10:00', fn () => BookingEmail::create([
            'booking_id' => $rich->id, 'user_id' => $d->get('front')->id, 'kind' => 'confirmation',
            'from_address' => 'hello@demo-hotel.example.test', 'to_address' => $rich->guest_email, 'subject' => "Your booking {$rich->booking_reference} at {$hotel}",
            'body' => 'Dear Chloe, your two rooms are confirmed. We look forward to welcoming you. (Demonstration message.)',
            'html' => "<p>Dear Chloe,</p><p>Your two rooms are confirmed. We look forward to welcoming you.</p><p>{$hotel} (demonstration message)</p>",
        ]));
    }

    private function reviews(): void
    {
        $d = $this->demo;
        $rooms = $d->get('rooms');
        $guests = $d->get('guests');
        $list = [
            ['alice', '201', 5, 'approved', 'email', -26, 'Lovely quiet stay', 'The room was spotless and the staff remembered my preferences.'],
            ['benjamin', '204', 4, 'approved', 'email', -20, 'Good for work', 'Good desk and fast Wi-Fi. Breakfast could start earlier.'],
            ['samuel', '102', 3, 'approved', 'website', -13, 'Fine but noisy', 'Comfortable bed. The corridor was noisy one evening.'],
            ['grace', '301', 5, 'pending', 'email', -9, 'Superb suite', 'The view from the suite is wonderful. We will be back.'],
            ['wendy', '302', 4, 'pending', 'email', -5, 'Great for the family', 'Plenty of space for the children. Kitchenette was handy.'],
            ['xavier', '202', 1, 'hidden', 'website', -4, 'Not about this hotel', 'This review was posted about a different place (demo of a hidden review).'],
            ['yara', '102', 5, 'approved', 'manual', -16, 'Friendly team', 'Warm welcome at any hour.'],
        ];
        foreach ($list as [$g, $room, $rating, $status, $via, $offset, $title, $text]) {
            $guest = $guests[$g];
            $booking = Booking::where('guest_id', $guest->id)->where('status', 'checked_out')->latest('id')->first();
            $d->at($offset, '18:00', fn () => Review::create([
                'booking_id' => $booking?->id, 'room_id' => $rooms[$room]->id, 'guest_id' => $guest->id, 'guest_name' => trim($guest->first_name . ' ' . $guest->last_name),
                'guest_email' => $guest->email, 'rating' => $rating, 'title' => $title, 'comment' => $text, 'status' => $status, 'via' => $via,
            ]));
        }
    }

    /**
     * One booking with its person (or two). Options: created (day offset), company, source, exempt, special, notes, children,
     * with [guest, room], guest [title, first, last] for somebody who is not in the guest list yet.
     */
    private function booking(string $guestKey, string $roomNo, int $in, int $out, string $status, array $o = []): Booking
    {
        $d = $this->demo;
        $rooms = $d->get('rooms');
        $room = $rooms[$roomNo];
        $source = $o['source'] ?? 'website';
        $created = $o['created'] ?? min(0, $in - 7);
        $n = str_pad((string) ++$this->no, 4, '0', STR_PAD_LEFT);

        return $d->at($created, '11:' . str_pad((string) ($this->no % 60), 2, '0', STR_PAD_LEFT), function () use ($d, $guestKey, $room, $rooms, $in, $out, $status, $o, $source, $n) {
            $guest = isset($o['guest']) ? \App\Models\Guest::firstOrCreate(
                ['email' => strtolower($o['guest'][1] . '.' . $o['guest'][2]) . '@example.test'],
                ['initials' => $o['guest'][0], 'first_name' => $o['guest'][1], 'last_name' => $o['guest'][2], 'phone' => '+000 000 1900', 'source' => 'staff']
            ) : $d->get('guests')[$guestKey];
            $nights = $out - $in;
            $price = (float) $room->price_per_night;
            $subtotal = round($nights * $price, 2);
            $tax = $source === 'website' && empty($o['exempt']) ? round($subtotal * 0.16, 2) : 0.0;

            $booking = new Booking([
                'booking_reference' => 'BLV-DEMO' . $n, 'cancellation_token' => 'demo-cancel-' . $n, 'review_token' => 'demo-review-' . $n,
                'room_id' => $room->id, 'guest_id' => $guest->id, 'guest_first_name' => $guest->first_name, 'guest_last_name' => $guest->last_name,
                'guest_email' => $guest->email, 'guest_phone' => $guest->phone, 'check_in' => $d->date($in), 'check_out' => $d->date($out),
                'nights' => $nights, 'adults' => 1, 'children' => $o['children'] ?? 0, 'price_per_night' => $price, 'subtotal' => $subtotal,
                'tax_amount' => $tax, 'discount_amount' => 0, 'total_amount' => $subtotal + $tax, 'status' => $status, 'payment_status' => 'pending',
                'special_requests' => $o['special'] ?? null, 'internal_notes' => $o['notes'] ?? null, 'source' => $source,
                'company_id' => isset($o['company']) ? $d->get('companies')[$o['company']]->id : null, 'tax_exempt' => !empty($o['exempt']),
                'tax_amount_prev' => !empty($o['exempt']) ? round($subtotal * 0.16, 2) : null,
            ]);
            $booking->skipDefaultPerson = isset($o['with']);
            $booking->save();

            if (isset($o['with'])) {
                [$otherKey, $otherRoom] = $o['with'];
                $other = $d->get('guests')[$otherKey];
                foreach ([[$guest, $room, true], [$other, $rooms[$otherRoom], false]] as $i => [$g, $r, $primary]) {
                    BookingPerson::create([
                        'booking_id' => $booking->id, 'guest_id' => $g->id, 'first_name' => $g->first_name, 'last_name' => $g->last_name, 'email' => $g->email,
                        'phone' => $g->phone, 'is_primary' => $primary, 'room_id' => $r->id, 'check_in' => $d->date($in), 'check_out' => $d->date($out),
                        'price_per_night' => $r->price_per_night, 'adults' => 1, 'children' => 0, 'sort_order' => $i,
                    ]);
                }
                // Tax was worked out on the first room only: restate it, then let the booking sum its people.
                $booking->skipAlert = true;
                $sum = (float) $booking->people()->sum('subtotal');
                $booking->forceFill(['tax_amount' => $source === 'website' ? round($sum * 0.16, 2) : 0, 'subtotal' => $sum])->save();
                $booking->unsetRelation('people');
                $booking->syncFromPeople();
                $booking->skipAlert = false;
            }

            // Who checked in / out and when.
            if (in_array($status, ['checked_in', 'checked_out'], true)) {
                $front = $d->get('front')->id;
                BookingPerson::where('booking_id', $booking->id)->update([
                    'checked_in_at' => $d->moment($in, '15:05'), 'checked_in_by' => $front,
                    'checked_out_at' => $status === 'checked_out' ? $d->moment($out, '10:20') : null,
                    'checked_out_by' => $status === 'checked_out' ? $front : null,
                ]);
                if ($status === 'checked_out') {
                    Booking::whereKey($booking->id)->update(['completed_at' => $d->moment($out, '10:20')]);
                    $booking->recalculateGuestStats();
                }
            }

            return $booking->fresh();
        });
    }

    private function pay(Booking $booking, float $amount, string $method, int $day, string $by): BookingPayment
    {
        $d = $this->demo;

        return $d->at($day, '13:15', function () use ($d, $booking, $amount, $method, $day, $by) {
            $input = $d->paymentInput($method, $booking->guest_name, $d->date($day));
            $payment = BookingPayment::create([
                'booking_id' => $booking->id, 'amount' => round($amount, 2), 'paid_at' => today()->toDateString(), 'method' => $method, 'created_by' => $d->get($by)->id,
            ] + Refunds::paymentFields($method, $input));
            $booking->refresh()->refreshPaymentStatus();

            return $payment;
        });
    }

    private function invoice(Booking $booking, int $day, array $extra = []): void
    {
        $d = $this->demo;
        $d->at($day, '11:00', fn () => $d->call(BookingInvoiceController::class, 'store', ['booking' => $booking->fresh()], $extra + [
            'issue_date' => $d->date($day), 'tax_rate' => 16, 'service_charge_rate' => 0, 'terms' => Setting::get('invoice_terms'),
        ], $d->get('owner')));
    }
}
