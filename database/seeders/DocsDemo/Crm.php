<?php

namespace Database\Seeders\DocsDemo;

use App\Http\Controllers\Admin\BookingInvoiceController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\LeadController;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\BookingPerson;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadProposal;
use App\Models\RateType;
use App\Models\Setting;
use App\Services\LeadBooking;
use App\Services\Sheet\Refunds;
use Illuminate\Support\Str;

/** Leads in every stage: requirements, proformas, activities, proposals, bookings, an invoice with a payment, and a disparity. */
class Crm
{
    private int $no = 0;

    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $this->negotiation();
        $this->quoted();
        $this->wonWithInvoice();
        $this->wonWithBooking();
        $this->others();
    }

    /** The rich example: rooms and a conference, two proforma versions, activities, proposals. */
    private function negotiation(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');
        $companies = $d->get('companies');
        $types = $d->get('roomTypes');

        $lead = $this->lead([
            'contact_name' => 'Morgan Example', 'position' => 'Office Manager', 'organization' => $companies['mining']->name, 'organization_type' => 'corporate',
            'company_id' => $companies['mining']->id, 'phone' => '+000 000 0201', 'email' => 'morgan.example@sample-mining.example.test', 'source' => 'email',
            'enquiry_types' => ['rooms', 'conference'], 'check_in' => $d->date(24), 'check_out' => $d->date(27), 'adults' => 12, 'needs_conference' => true,
            'conference_pax' => 30, 'conference_days' => 2, 'conference_start_date' => $d->date(25), 'conference_start_time' => '09:00', 'conference_end_time' => '17:00',
            'seating_arrangement' => 'u_shape', 'conference_equipment' => 'Projector, two microphones, flip chart.',
            'special_requirements' => 'Vegetarian option at lunch. Quiet rooms for the speakers.', 'payment_mode' => 'bank_transfer',
            'priority' => 'hot', 'assigned_to' => $owner->id, 'expected_decision_date' => $d->date(5), 'next_follow_up_at' => $d->day(1)->setTime(10, 0),
            'estimated_value' => 9800, 'status' => 'contacted',
        ], -18);
        $this->items($lead, [
            ['room', 'Standard rooms for delegates', 8, 3, 80, $types['std']->id],
            ['room', 'Deluxe rooms for speakers', 2, 3, 120, $types['dlx']->id],
            ['hall', 'Conference Hall (Full Day)', 1, 2, 350],
            ['food', 'Buffet Lunch', 30, 2, 14],
            ['food', 'Morning Tea Break', 30, 2, 4],
            ['service', 'Projector & Screen', 1, 2, 40],
        ]);

        $this->activity($lead, 'email', 'Enquiry received by email: two training days and rooms for ten people.', -18, 'owner');
        $this->activity($lead, 'call', 'Called back. Dates confirmed, budget to be approved by their finance team.', -17, 'owner');
        $this->proforma($lead, -15, ['notes' => 'First offer (demo).']);
        $this->activity($lead, 'meeting', 'Site visit of the conference hall. They want a U-shape layout.', -9, 'owner');
        $this->activity($lead, 'whatsapp', 'Asked whether the coffee breaks can be served in the garden.', -6, 'front');

        // A second requirement version and a second proforma (corporate rate).
        $d->at(-5, '10:00', fn () => $d->as($owner, function () use ($lead, $types) {
            $lead->increment('requirement_version');
            $lead->items()->where('description', 'like', 'Standard rooms%')->update(['quantity' => 9, 'amount' => 9 * 3 * 80]);
            $lead->log('change', 'Requirements amended: one more delegate room.');
        }));
        $this->proforma($lead, -5, ['rate_type_id' => RateType::where('name', 'Corporate')->value('id'), 'notes' => 'Revised offer at the corporate rate (demo).']);
        $d->at(-4, '09:00', fn () => $d->as($owner, fn () => $lead->fresh()->update(['status' => 'negotiation', 'last_contacted_at' => now()])));
        $this->activity($lead, 'note', 'Waiting for their purchase order. Follow up this week.', -2, 'owner');

        $pf = $lead->proformas()->reorder()->latest('id')->first();
        $d->at(-5, '11:00', fn () => LeadProposal::create([
            'lead_id' => $lead->id, 'channel' => 'email', 'proforma_id' => $pf->id, 'reference' => 'PROP-DEMO-001', 'occurred_at' => now(),
            'valid_until' => $d->date(15), 'rooms' => ['Standard Room', 'Deluxe Room'], 'services' => ['Meeting hall', 'Catering', 'Wi-Fi', 'Parking'],
            'recipients' => [['name' => 'Morgan Example', 'title' => 'Office Manager', 'email' => 'morgan.example@sample-mining.example.test']],
            'status' => 'opened', 'status_at' => $d->moment(-4, '08:30'), 'summary' => 'Revised proforma sent with the hall layout (demo).', 'created_by' => $owner->id,
        ]));
        $d->at(-3, '15:00', fn () => LeadProposal::create([
            'lead_id' => $lead->id, 'channel' => 'physical', 'proforma_id' => $pf->id, 'reference' => 'PROP-DEMO-002', 'occurred_at' => now(),
            'valid_until' => $d->date(15), 'rooms' => ['Standard Room'], 'services' => ['Meeting hall', 'Restaurant'],
            'delivered_by' => 'Demo Front Desk', 'receiver_name' => 'Robin Sample', 'receiver_title' => 'Secretary',
            'summary' => 'Printed copy handed over at their office (demo).', 'created_by' => $owner->id,
        ]));
        $d->keep('richLead', $lead->fresh());
    }

    private function quoted(): void
    {
        $d = $this->demo;
        $companies = $d->get('companies');
        $types = $d->get('roomTypes');

        // Tax exempt: the company's certificate makes it possible.
        $ngo = $this->lead([
            'contact_name' => 'Noor Placeholder', 'position' => 'Programme Officer', 'organization' => $companies['ngo']->name, 'organization_type' => 'ngo',
            'company_id' => $companies['ngo']->id, 'phone' => '+000 000 0202', 'email' => 'noor.placeholder@example-ngo-partners.example.test', 'source' => 'referral',
            'enquiry_types' => ['conference'], 'conference_pax' => 45, 'conference_days' => 1, 'conference_start_date' => $d->date(12), 'seating_arrangement' => 'classroom',
            'tax_exempt' => true, 'tax_document_received' => true, 'priority' => 'warm', 'assigned_to' => $d->get('owner')->id, 'next_follow_up_at' => $d->day(-1)->setTime(9, 0),
            'estimated_value' => 1400, 'status' => 'contacted',
        ], -10);
        $this->items($ngo, [['hall', 'Conference Hall (Full Day)', 1, 1, 350], ['food', 'Buffet Lunch', 45, 1, 14], ['food', 'Afternoon Tea Break', 45, 1, 4]]);
        $this->activity($ngo, 'call', 'They need the invoice without VAT: certificate is on their company file.', -9, 'owner');
        $this->proforma($ngo, -8);
        $d->keep('exemptLead', $ngo->fresh());

        $casey = $this->lead([
            'contact_name' => 'Casey Placeholder', 'phone' => '+000 000 0301', 'email' => 'casey.placeholder@example.test', 'source' => 'phone',
            'enquiry_types' => ['rooms'], 'check_in' => $d->date(15), 'check_out' => $d->date(20), 'adults' => 2, 'priority' => 'warm',
            'assigned_to' => $d->get('front')->id, 'next_follow_up_at' => $d->day(3)->setTime(11, 0), 'status' => 'contacted', 'estimated_value' => 600,
        ], -6);
        $this->items($casey, [['room', 'Deluxe room', 1, 5, 120, $types['dlx']->id]]);
        $this->proforma($casey, -5);
    }

    /** Confirmed without a booking: invoiced from the proforma and paid in two parts. */
    private function wonWithInvoice(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');

        $lead = $this->lead([
            'contact_name' => 'Alex Fixture', 'position' => 'Events Lead', 'organization' => 'Sample Events Collective (demo)', 'organization_type' => 'corporate',
            'phone' => '+000 000 0302', 'email' => 'alex.fixture@sample-events.example.test', 'source' => 'website_conference',
            'enquiry_types' => ['conference', 'event'], 'conference_pax' => 60, 'conference_days' => 1, 'conference_start_date' => $d->date(-7),
            'seating_arrangement' => 'banquet', 'priority' => 'hot', 'assigned_to' => $owner->id, 'status' => 'contacted', 'estimated_value' => 2100,
        ], -28);
        $this->items($lead, [['hall', 'Conference Hall (Full Day)', 1, 1, 350], ['food', 'Buffet Dinner', 60, 1, 22], ['service', 'Sound System & Microphones', 1, 1, 90]]);
        $this->activity($lead, 'meeting', 'Agreed the menu and the room layout.', -25, 'owner');
        $this->proforma($lead, -24, ['discount' => 100]);
        $lead = $lead->fresh();
        $d->at(-20, '12:00', fn () => $d->as($owner, function () use ($lead) {
            $lead->update(['status' => 'won', 'closed_at' => now(), 'next_follow_up_at' => null]);
            $lead->log('status', 'Negotiation → Confirmed');
        }));
        $this->leadPayment($lead, 800, 'bank_transfer', -18, 'Alex Fixture');

        $pf = $lead->proformas()->reorder()->latest('id')->first();
        $invoice = $d->at(-6, '10:00', fn () => $d->as($owner, fn () => Invoice::create([
            'lead_id' => $lead->id, 'proforma_id' => $pf->id, 'issue_date' => today()->toDateString(), 'items' => $pf->items, 'subtotal' => $pf->subtotal,
            'discount' => $pf->discount, 'service_charge_rate' => $pf->service_charge_rate, 'service_charge' => $pf->service_charge, 'tax_rate' => $pf->tax_rate,
            'tax' => $pf->tax, 'tax_label' => $pf->tax_label, 'tax_exempt' => false, 'total' => $pf->total, 'terms' => Setting::get('invoice_terms'),
            'created_by' => $owner->id, 'lead_snapshot' => $lead->invoiceSnapshot($pf),
        ])));
        $d->as($owner, fn () => $lead->log('proforma', "Invoice {$invoice->number} issued from proforma {$pf->number}"));
        $this->leadPayment($lead, 500, 'cheque', -4, 'Alex Fixture');
        $d->keep('invoicedLead', $lead->fresh());
        $d->keep('leadInvoice', $invoice);
    }

    /** Confirmed and booked; the stay is invoiced with extras, so the invoice differs from the proforma (a disparity). */
    private function wonWithBooking(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');
        $types = $d->get('roomTypes');

        $lead = $this->lead([
            'contact_name' => 'Sasha Fixture', 'position' => 'Travel Consultant', 'organization' => $d->get('companies')['travel']->name, 'organization_type' => 'travel_agent',
            'company_id' => $d->get('companies')['travel']->id, 'phone' => '+000 000 0205', 'email' => 'sasha.fixture@demo-travel-agency.example.test', 'source' => 'travel_agent',
            'enquiry_types' => ['rooms'], 'check_in' => $d->date(-6), 'check_out' => $d->date(-3), 'adults' => 2, 'priority' => 'warm',
            'assigned_to' => $owner->id, 'status' => 'contacted', 'estimated_value' => 450,
        ], -21);
        $this->items($lead, [['room', 'Deluxe room for the client', 1, 3, 125, $types['dlx']->id]]);
        $this->proforma($lead, -19);
        $lead = $lead->fresh();

        $booking = $d->at(-12, '16:00', fn () => $d->as($owner, function () use ($lead) {
            $lead->update(['status' => 'won', 'closed_at' => now(), 'next_follow_up_at' => null]);
            $lead->log('status', 'Proforma Sent → Confirmed');

            return app(LeadBooking::class)->create($lead->fresh())->first();
        }));
        // The stay happens: checked in, checked out, invoiced with a minibar line.
        $booking->forceFill(['status' => 'checked_out', 'completed_at' => $d->moment(-3, '10:40')])->save();
        BookingPerson::where('booking_id', $booking->id)->update(['checked_in_at' => $d->moment(-6, '14:30'), 'checked_out_at' => $d->moment(-3, '10:40')]);
        $booking->recalculateGuestStats();
        $d->at(-3, '11:00', fn () => $d->call(BookingInvoiceController::class, 'store', ['booking' => $booking->fresh()], [
            'issue_date' => $d->date(-3), 'tax_rate' => 16, 'service_charge_rate' => 0, 'terms' => Setting::get('invoice_terms'),
            'items' => [['category' => 'food', 'description' => 'Minibar and room service', 'quantity' => 1, 'duration' => 1, 'unit_price' => 46]],
        ], $owner));
        $d->keep('bookedLead', $lead->fresh());
        $d->keep('leadBooking', $booking->fresh());
    }

    private function others(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');
        $front = $d->get('front');
        $types = $d->get('roomTypes');

        $robin = $this->lead([
            'contact_name' => 'Robin Specimen', 'organization' => $d->get('companies')['bank']->name, 'organization_type' => 'bank', 'company_id' => $d->get('companies')['bank']->id,
            'phone' => '+000 000 0203', 'email' => 'robin.specimen@placeholder-bank-ltd.example.test', 'source' => 'walk_in', 'enquiry_types' => ['rooms', 'restaurant'],
            'check_in' => $d->date(30), 'check_out' => $d->date(33), 'adults' => 4, 'priority' => 'warm', 'assigned_to' => $owner->id,
            'next_follow_up_at' => $d->day(-3)->setTime(9, 30), 'status' => 'contacted', 'estimated_value' => 1300,
        ], -12);
        $this->items($robin, [['room', 'Standard rooms', 4, 3, 80, $types['std']->id]]);
        $this->activity($robin, 'call', 'Interested, asked us to call back. Follow-up is overdue (demo).', -8, 'owner');

        $this->lead([
            'contact_name' => 'Dana Mockup', 'organization' => $d->get('companies')['embassy']->name, 'organization_type' => 'embassy', 'company_id' => $d->get('companies')['embassy']->id,
            'phone' => '+000 000 0204', 'email' => 'dana.mockup@fictional-embassy-services.example.test', 'source' => 'email', 'enquiry_types' => ['event'],
            'priority' => 'hot', 'assigned_to' => $owner->id, 'next_follow_up_at' => $d->day(0)->setTime(15, 0), 'status' => 'new', 'estimated_value' => 3200,
        ], 0);

        $this->lead([
            'contact_name' => 'Jordan Demo', 'phone' => '+000 000 0303', 'email' => 'jordan.demo@example.test', 'source' => 'website_contact',
            'enquiry_types' => ['rooms'], 'check_in' => $d->date(40), 'check_out' => $d->date(42), 'adults' => 2, 'priority' => 'cold', 'status' => 'new',
            'special_requirements' => 'Is airport pick-up available?', 'estimated_value' => 240,
        ], -1);

        $riley = $this->lead([
            'contact_name' => 'Riley Sample', 'phone' => '+000 000 0304', 'email' => 'riley.sample@example.test', 'source' => 'phone', 'enquiry_types' => ['restaurant'],
            'priority' => 'warm', 'assigned_to' => $front->id, 'next_follow_up_at' => $d->day(0)->setTime(12, 0), 'status' => 'contacted', 'estimated_value' => 350,
        ], -4);
        $this->activity($riley, 'call', 'Birthday dinner for fifteen people; wants a set menu price.', -3, 'front');

        $kim = $this->lead([
            'contact_name' => 'Kim Testcase', 'organization' => $d->get('companies')['builder']->name, 'company_id' => $d->get('companies')['builder']->id,
            'phone' => '+000 000 0206', 'email' => 'kim.testcase@testville-construction.example.test', 'source' => 'field', 'enquiry_types' => ['rooms'],
            'priority' => 'cold', 'assigned_to' => $owner->id, 'status' => 'contacted', 'estimated_value' => 5000,
        ], -40);
        $d->at(-30, '10:00', fn () => $d->as($owner, function () use ($kim) {
            $kim->update(['status' => 'lost', 'lost_reason' => 'price', 'closed_at' => now()]);
            $kim->log('status', 'Contacted → Lost (Price too high)');
        }));

        $spam = $this->lead([
            'contact_name' => 'Unsolicited Sender', 'email' => 'offers@spam.example.test', 'source' => 'website_contact', 'enquiry_types' => ['other'], 'status' => 'new', 'priority' => 'cold',
        ], -7);
        $spam->forceFill(['spam_at' => $d->moment(-6, '09:00'), 'spam_reason' => 'Advertising message, not an enquiry.', 'spam_by' => $owner->id])->save();

        // An older confirmed lead, sent to Normalisée after its payment (no invoice of our own yet).
        $taylor = $this->lead([
            'contact_name' => 'Taylor Example', 'organization' => 'Example Training Institute (demo)', 'organization_type' => 'education',
            'phone' => '+000 000 0305', 'email' => 'taylor.example@example-training.example.test', 'source' => 'repeat', 'enquiry_types' => ['conference'],
            'priority' => 'warm', 'assigned_to' => $owner->id, 'status' => 'contacted', 'estimated_value' => 500,
        ], -35);
        $this->items($taylor, [['hall', 'Conference Hall (Half Day)', 1, 1, 200], ['food', 'Morning Tea Break', 25, 1, 4]]);
        $this->proforma($taylor, -33);
        $taylor = $taylor->fresh();
        $d->at(-32, '10:00', fn () => $d->as($owner, fn () => $taylor->update(['status' => 'won', 'closed_at' => now()])));
        $this->leadPayment($taylor, (float) $taylor->proformas()->value('total'), 'cash', -30, 'Taylor Example');
        $d->at(-29, '10:00', fn () => $d->call(InvoiceController::class, 'leadNormalisee', ['lead' => $taylor->fresh()], [
            'normalisee_number' => 'DEMO-NRM-0003', 'normalisee_date' => $d->date(-29), 'amount' => (float) $taylor->proformas()->value('total'),
        ], $owner));
    }

    private function lead(array $attrs, int $created): Lead
    {
        $d = $this->demo;
        $n = ++$this->no;

        return $d->at($created, '08:' . str_pad((string) ($n * 3 % 60), 2, '0', STR_PAD_LEFT), fn () => $d->as($d->get('owner'), function () use ($attrs, $d) {
            $lead = Lead::create($attrs + ['created_by' => $d->get('owner')->id]);
            $lead->log('system', 'Lead created');

            return $lead->fresh();
        }));
    }

    /** [category, description, quantity, duration, unit price, room type id?] */
    private function items(Lead $lead, array $rows): void
    {
        foreach ($rows as $i => $row) {
            [$category, $description, $qty, $duration, $price] = $row;
            $lead->items()->create([
                'category' => $category, 'description' => $description, 'quantity' => $qty, 'duration' => $duration, 'unit_price' => $price,
                'amount' => round($qty * $duration * $price, 2), 'room_type_id' => $row[5] ?? null, 'sort_order' => $i,
            ]);
        }
    }

    private function proforma(Lead $lead, int $day, array $extra = []): void
    {
        $d = $this->demo;
        $d->at($day, '14:00', fn () => $d->call(LeadController::class, 'storeProforma', ['lead' => $lead->fresh()], $extra + [
            'issue_date' => $d->date($day), 'valid_until' => $d->date($day + 30), 'tax_rate' => 16, 'service_charge_rate' => 0,
            'terms' => Setting::get('proforma_terms'),
        ], $d->get('owner')));
    }

    private function activity(Lead $lead, string $type, string $body, int $day, string $by): void
    {
        $d = $this->demo;
        $d->at($day, '16:00', fn () => $d->as($d->get($by), function () use ($lead, $type, $body) {
            $lead->fresh()->log($type, $body);
            Lead::whereKey($lead->id)->update(['last_contacted_at' => now()]);
        }));
    }

    private function leadPayment(Lead $lead, float $amount, string $method, int $day, string $who): void
    {
        $d = $this->demo;
        $d->at($day, '11:30', fn () => $d->as($d->get('owner'), function () use ($d, $lead, $amount, $method, $day, $who) {
            $payment = BookingPayment::create([
                'lead_id' => $lead->id, 'amount' => round($amount, 2), 'paid_at' => today()->toDateString(), 'method' => $method, 'created_by' => $d->get('owner')->id,
            ] + Refunds::paymentFields($method, $d->paymentInput($method, $who, $d->date($day))));
            $lead->log('payment', "{$payment->methodLabel()} payment of $" . number_format((float) $payment->amount, 2) . ' recorded');
        }));
    }
}
