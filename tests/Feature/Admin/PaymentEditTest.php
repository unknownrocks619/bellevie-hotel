<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\ActivityLog;
use App\Models\Lead;
use App\Models\Proforma;
use App\Models\Room as WebRoom;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\PaymentProofs;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Correcting a payment that was recorded: the "Edit payments" tick of each place (opt-in; a super admin always has it). */
class PaymentEditTest extends TestCase
{
    use DatabaseTransactions;

    /** Proof files asked to be removed from storage: editing never removes one. */
    public array $removed = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-14 10:00:00');
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('tax_rate', '0');
        Setting::set('service_charge_rate', '0');
        Setting::set('payment_banks', json_encode([['name' => 'Rawbank', 'account_name' => 'Bellevie', 'account_number' => '0012', 'swift' => '']]), 'payments');
        $test = $this;
        $this->app->instance(PaymentProofs::class, new class($test) extends PaymentProofs {
            public function __construct(private $test) {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => 10]; }
            public function signedUrl(BookingPayment $p): string { return 'https://api.cloudinary.test/proof/' . $p->proof_public_id; }
            public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string { return 'https://api.cloudinary.test/proof/' . $publicId; }
            protected function remove(string $publicId, string $resourceType): void { $this->test->removed[] = $publicId; }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    private function user(array $perms = [], string $role = 'staff'): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('pe') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function boss(): User
    {
        return $this->user([], 'super_admin');
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function booking(): Booking
    {
        $room = WebRoom::query()->first() ?? WebRoom::create([
            'room_type_id' => RoomType::create(['name' => 'Test type', 'slug' => uniqid('tt-'), 'is_active' => true])->id,
            'name' => 'Test room', 'description' => 'Test', 'slug' => uniqid('tr-'), 'room_number' => '901', 'price_per_night' => 100, 'is_active' => true,
        ]);

        return Booking::create([
            'room_id' => $room->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Test', 'guest_email' => 'ana@example.test',
            'check_in' => today()->subDays(3), 'check_out' => today()->subDay(), 'nights' => 2, 'adults' => 1, 'children' => 0,
            'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 200,
            'status' => 'checked_out', 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    private function bookingCash(Booking $b, float $amount, string $voucher, array $more = []): BookingPayment
    {
        $p = $b->payments()->create($more + ['amount' => $amount, 'paid_at' => '2026-12-12', 'method' => 'cash', 'reference' => $voucher, 'details' => ['voucher_number' => $voucher]]);
        $b->refreshPaymentStatus();

        return $p;
    }

    /** What the edit form sends for a cash payment. */
    private function cash(float $amount, string $voucher, array $more = []): array
    {
        return $more + ['method' => 'cash', 'amount' => $amount, 'paid_at' => '2026-12-12', 'details' => ['voucher_number' => $voucher]];
    }

    private function lead(): Lead
    {
        $lead = Lead::create(['contact_name' => 'Asha Rai', 'organization' => 'Acme NGO', 'email' => 'asha@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'won', 'priority' => 'warm']);
        Proforma::create([
            'lead_id' => $lead->id, 'requirement_version' => 1, 'issue_date' => today(),
            'items' => [['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 1000, 'amount' => 1000]],
            'subtotal' => 1000, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 0, 'tax' => 0, 'tax_label' => 'VAT', 'total' => 1000, 'tax_exempt' => false,
        ]);

        return $lead;
    }

    /** In house since 10/12, 100 a night. */
    private function stay(array $over = []): Stay
    {
        $building = Building::create(['name' => 'PE ' . uniqid()]);
        $room = $building->floors()->create(['number' => 1])->rooms()->create(['building_id' => $building->id, 'number' => (string) random_int(100, 999)]);

        return Stay::create($over + ['room_id' => $room->id, 'guest_name' => 'Guest ' . uniqid(), 'arrival_date' => '2026-12-10', 'planned_departure' => '2026-12-20', 'rate' => 100, 'pax' => 1, 'status' => 'in_house']);
    }

    /** @param array<int, float> $shares stay id => amount */
    private function sheetPayment(array $shares, array $more = []): Payment
    {
        $p = Payment::create($more + ['amount' => array_sum($shares), 'paid_on' => '2026-12-12', 'method' => 'cash', 'reference' => 'V-' . uniqid(), 'details' => ['voucher_number' => 'x']]);
        foreach ($shares as $stayId => $amount) {
            $p->allocations()->create(['stay_id' => $stayId, 'amount' => $amount]);
        }

        return $p;
    }

    private function shares(Payment $p): array
    {
        return $p->allocations()->orderBy('stay_id')->get()->mapWithKeys(fn ($a) => [$a->stay_id => (float) $a->amount])->all();
    }

    private function company(): Company
    {
        return Company::create(['name' => 'Acme ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
    }

    // ── who may edit ────────────────────────────────────────────────────────

    public function test_edit_payments_is_a_tick_of_its_own_in_each_place(): void
    {
        foreach (['bookings', 'leads', 'sheet', 'sheet_companies'] as $module) {
            $this->assertArrayHasKey('payment_edit', Permissions::EXTRAS[$module]);
        }
        foreach ([
            'admin.bookings.payments' => 'bookings', 'admin.leads.payments' => 'leads',
            'admin.sheet.payments' => 'sheet', 'admin.sheet.companies.payments' => 'sheet_companies',
        ] as $route => $module) {
            $this->assertSame([$module, 'payment_edit'], Permissions::forRoute("$route.edit"));
            $this->assertSame([$module, 'payment_edit'], Permissions::forRoute("$route.update"));
        }
    }

    public function test_without_the_tick_no_payment_can_be_opened_or_changed(): void
    {
        $staff = $this->user(['bookings.view', 'bookings.payment_record', 'bookings.payment_delete', 'leads.view', 'leads.payment_record', 'leads.payment_delete',
            'sheet.view', 'sheet.payments', 'sheet.payment_delete', 'sheet_companies.view', 'sheet_companies.payments', 'sheet_companies.payment_delete']);
        $b = $this->booking();
        $bp = $this->bookingCash($b, 50, 'B-1');
        $lead = $this->lead();
        $lp = $lead->payments()->create(['amount' => 50, 'paid_at' => '2026-12-12', 'method' => 'cash', 'reference' => 'L-1', 'details' => ['voucher_number' => 'L-1']]);
        $sp = $this->sheetPayment([$this->stay()->id => 50]);
        $co = $this->company();
        $cp = $this->sheetPayment([$this->stay(['company_id' => $co->id])->id => 50], ['company_id' => $co->id]);

        foreach ([
            ['admin.bookings.payments', [$b, $bp]], ['admin.leads.payments', [$lead, $lp]],
            ['admin.sheet.payments', [$sp]], ['admin.sheet.companies.payments', [$co, $cp]],
        ] as [$route, $args]) {
            $this->act($staff)->get(route("$route.edit", $args))->assertForbidden();
            $this->act($staff)->put(route("$route.update", $args), $this->cash(1, 'NEW-1'))->assertForbidden();
            $this->act($this->boss())->get(route("$route.edit", $args))->assertOk()->assertSee('Edit payment');
        }
        $this->assertEquals(50, $bp->fresh()->amount);
    }

    public function test_the_edit_button_shows_only_to_those_with_the_tick(): void
    {
        $b = $this->booking();
        $p = $this->bookingCash($b, 50, 'B-2');
        $url = route('admin.bookings.payments.edit', [$b, $p]);

        $this->act($this->boss())->get(route('admin.bookings.show', $b))->assertSee($url, false);
        $this->act($this->user(['bookings.view', 'bookings.payment_record']))->get(route('admin.bookings.show', $b))->assertDontSee($url, false);
        $this->act($this->user(['bookings.view', 'bookings.payment_edit']))->get(route('admin.bookings.show', $b))->assertSee($url, false);

        $co = $this->company();
        $cp = $this->sheetPayment([$this->stay(['company_id' => $co->id])->id => 50], ['company_id' => $co->id]);
        $this->act($this->boss())->get(route('admin.sheet.companies.show', [$co, 'view' => 'payments']))->assertSee(route('admin.sheet.companies.payments.edit', [$co, $cp]), false);

        $stay = $this->stay();
        $sp = $this->sheetPayment([$stay->id => 50]);
        $this->act($this->boss())->get(route('admin.sheet.stays.show', $stay))->assertSee(route('admin.sheet.payments.edit', $sp), false);
    }

    // ── booking payments ────────────────────────────────────────────────────

    public function test_a_booking_payment_can_be_corrected_and_history_keeps_the_old_value(): void
    {
        $boss = $this->boss();
        $b = $this->booking();
        $p = $this->bookingCash($b, 200, 'B-3', ['created_by' => $boss->id]);
        $this->assertSame('paid', $b->fresh()->payment_status);

        $this->act($this->user(['bookings.view', 'bookings.payment_edit']))
            ->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(120, 'B-3A', ['paid_at' => '2026-12-11']))
            ->assertSessionHas('success')->assertRedirect(route('admin.bookings.show', $b) . '#payments');

        $p->refresh();
        $this->assertEquals(120, $p->amount);
        $this->assertSame('B-3A', $p->reference);
        $this->assertSame('B-3A', $p->details['voucher_number']);
        $this->assertSame('2026-12-11', $p->paid_at->toDateString());
        $this->assertSame($boss->id, $p->created_by);   // who recorded it stays
        $this->assertSame('partial', $b->fresh()->payment_status);

        $row = ActivityLog::latest('id')->first();
        $this->assertStringContainsString('200', json_encode($row->changes));
        $this->assertStringContainsString('120', json_encode($row->changes));
    }

    public function test_an_edit_cannot_go_over_what_is_due_but_may_keep_the_same_money(): void
    {
        $b = $this->booking();   // 200 due
        $this->bookingCash($b, 150, 'B-4');
        $p = $this->bookingCash($b, 50, 'B-5');

        $this->act($this->boss())->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(50.5, 'B-5'))
            ->assertSessionHasErrorsIn('payment', ['amount']);
        $this->assertEquals(50, $p->fresh()->amount);
        $this->act($this->boss())->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(50, 'B-5'))->assertSessionHas('success');
    }

    public function test_a_voucher_number_stays_unique_but_a_payment_does_not_clash_with_itself(): void
    {
        $b = $this->booking();
        $this->bookingCash($b, 10, 'B-6');
        $p = $this->bookingCash($b, 10, 'B-7');

        $this->act($this->boss())->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(11, 'B-7'))->assertSessionHas('success');
        $this->act($this->boss())->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(11, 'b-6 '))
            ->assertSessionHasErrorsIn('payment', ['details.voucher_number']);
        $this->assertSame('B-7', $p->fresh()->reference);
    }

    public function test_the_proof_stays_unless_a_new_one_is_chosen_and_the_old_file_is_never_deleted(): void
    {
        $b = $this->booking();
        $p = $this->bookingCash($b, 10, 'B-8', ['proof_public_id' => 'test/proofs/old', 'proof_resource_type' => 'image', 'proof_format' => 'jpg', 'proof_name' => 'old.jpg', 'proof_bytes' => 10]);

        $this->act($this->boss())->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(12, 'B-8'))->assertSessionHas('success');
        $this->assertSame('test/proofs/old', $p->fresh()->proof_public_id);

        $this->act($this->boss())->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(12, 'B-8', ['proof' => UploadedFile::fake()->image('new.jpg')]))->assertSessionHas('success');
        $this->assertNotSame('test/proofs/old', $p->fresh()->proof_public_id);
        $this->assertSame('new.jpg', $p->fresh()->proof_name);
        $this->assertSame([], $this->removed);
    }

    public function test_someone_who_must_attach_proof_attaches_it_only_when_there_is_none(): void
    {
        $must = $this->user(['bookings.view', 'bookings.payment_edit', 'bookings.payment_proof_required']);
        $b = $this->booking();
        $p = $this->bookingCash($b, 10, 'B-9');

        $this->act($must)->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(12, 'B-9'))->assertSessionHasErrorsIn('payment', ['proof']);
        $this->act($must)->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(12, 'B-9', ['proof' => UploadedFile::fake()->image('s.jpg')]))->assertSessionHas('success');
        $this->act($must)->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(13, 'B-9'))->assertSessionHas('success');
    }

    public function test_on_an_invoiced_booking_only_a_super_admin_edits_a_payment(): void
    {
        $b = $this->booking();
        $p = $this->bookingCash($b, 10, 'B-10');
        \App\Models\Invoice::create(['booking_id' => $b->id, 'type' => 'individual', 'status' => 'issued', 'issue_date' => today()->toDateString(), 'items' => [], 'subtotal' => 200, 'tax' => 0, 'total' => 200]);
        $ticked = $this->user(['bookings.view', 'bookings.payment_edit']);
        $this->assertTrue($b->fresh()->isInvoiced());

        $this->act($ticked)->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(12, 'B-10'))->assertSessionHas('error');
        $this->assertEquals(10, $p->fresh()->amount);
        $this->act($ticked)->get(route('admin.bookings.show', $b))->assertDontSee(route('admin.bookings.payments.edit', [$b, $p]), false);
        $this->act($this->boss())->put(route('admin.bookings.payments.update', [$b, $p]), $this->cash(12, 'B-10'))->assertSessionHas('success');
    }

    // ── lead payments ───────────────────────────────────────────────────────

    public function test_a_lead_payment_can_be_corrected_up_to_the_balance(): void
    {
        $lead = $this->lead();   // 1000 due
        $p = $lead->payments()->create(['amount' => 400, 'paid_at' => '2026-12-12', 'method' => 'cash', 'reference' => 'L-2', 'details' => ['voucher_number' => 'L-2']]);
        $url = route('admin.leads.payments.update', [$lead, $p]);

        $this->act($this->boss())->put($url, $this->cash(1001, 'L-2'))->assertSessionHasErrorsIn('payment', ['amount']);
        $this->act($this->boss())->put($url, $this->cash(1000, 'L-2'))->assertSessionHas('success');
        $this->assertEquals(0, $lead->fresh()->balance());
        $this->assertTrue($lead->activities()->where('type', 'payment')->where('body', 'like', '%edited%')->exists());
    }

    // ── Daily Sheet guest payments ──────────────────────────────────────────

    public function test_a_guest_payment_moves_its_one_room_with_the_amount(): void
    {
        $stay = $this->stay();
        $p = $this->sheetPayment([$stay->id => 500]);

        $this->act($this->boss())->put(route('admin.sheet.payments.update', $p), $this->cash(350, 'S-1', ['_back' => '/admin/sheet?date=2026-12-14', '_stay' => $stay->id]))
            ->assertSessionHas('success')->assertRedirect('/admin/sheet?date=2026-12-14&open=' . $stay->id . '&focus=payment');

        $this->assertEquals(350, $p->fresh()->amount);
        $this->assertSame([$stay->id => 350.0], $this->shares($p));
        $this->assertSame('2026-12-12', $p->fresh()->paid_on->toDateString());
    }

    public function test_a_payment_shared_between_rooms_needs_shares_that_add_up(): void
    {
        $a = $this->stay();
        $b = $this->stay();
        $p = $this->sheetPayment([$a->id => 300, $b->id => 100]);
        $url = route('admin.sheet.payments.update', $p);

        $this->act($this->boss())->put($url, $this->cash(500, 'S-2', ['apply' => [$a->id => 300, $b->id => 100]]))->assertSessionHasErrorsIn('payment', ['apply']);
        $this->assertEquals(400, $p->fresh()->amount);

        $this->act($this->boss())->put($url, $this->cash(500, 'S-2', ['apply' => [$a->id => 450, $b->id => 50]]))->assertSessionHas('success');
        $this->assertSame([$a->id => 450.0, $b->id => 50.0], $this->shares($p));

        // a room given nothing drops out of the payment; a room that was not on it cannot be added here
        $this->act($this->boss())->put($url, $this->cash(500, 'S-2', ['apply' => [$a->id => 500, $b->id => 0]]))->assertSessionHas('success');
        $this->assertSame([$a->id => 500.0], $this->shares($p));
        $this->act($this->boss())->put($url, $this->cash(500, 'S-2', ['apply' => [$b->id => 500]]))->assertSessionHas('success');
        $this->assertSame([$a->id => 500.0], $this->shares($p));
    }

    public function test_a_payment_cannot_drop_below_what_was_refunded_from_it(): void
    {
        $stay = $this->stay();
        $p = $this->sheetPayment([$stay->id => 500]);
        $refund = app(\App\Services\Sheet\Refunds::class)->record($stay, 200, [$p->id], 'cash', '2026-12-13', 'Left early');
        $url = route('admin.sheet.payments.update', $p);

        $this->act($this->boss())->put($url, $this->cash(150, 'S-3'))->assertSessionHasErrorsIn('payment', ['amount']);
        $this->act($this->boss())->put($url, $this->cash(250, 'S-3'))->assertSessionHas('success');

        // the refund itself is not a payment to edit
        $this->act($this->boss())->get(route('admin.sheet.payments.edit', $refund->payment_id))->assertNotFound();
        $this->act($this->boss())->put(route('admin.sheet.payments.update', $refund->payment_id), $this->cash(1, 'S-3'))->assertNotFound();
    }

    public function test_an_imported_payment_without_details_can_be_corrected_without_inventing_them(): void
    {
        $stay = $this->stay();
        $p = Payment::create(['amount' => 90, 'paid_on' => '2026-12-12', 'method' => 'other', 'reference' => 'Google Sheet', 'from_sheet' => true]);
        $p->allocations()->create(['stay_id' => $stay->id, 'amount' => 90]);

        $this->act($this->boss())->put(route('admin.sheet.payments.update', $p), ['method' => 'other', 'amount' => 80, 'paid_at' => '2026-12-11', 'details' => ['reference' => '', 'note' => '']])
            ->assertSessionHas('success');
        $p->refresh();
        $this->assertEquals(80, $p->amount);
        $this->assertSame('Google Sheet', $p->reference);
        $this->assertTrue((bool) $p->from_sheet);

        // changing the method is recording it anew: that method's details are asked for
        $this->act($this->boss())->put(route('admin.sheet.payments.update', $p), ['method' => 'cash', 'amount' => 80, 'paid_at' => '2026-12-11'])
            ->assertSessionHasErrorsIn('payment', ['details.voucher_number']);
    }

    public function test_a_share_cannot_be_negative(): void
    {
        $a = $this->stay();
        $b = $this->stay();
        $p = $this->sheetPayment([$a->id => 300, $b->id => 100]);

        $this->act($this->boss())->put(route('admin.sheet.payments.update', $p), $this->cash(400, 'N-1', ['apply' => [$a->id => 450, $b->id => -50]]))
            ->assertSessionHasErrorsIn('payment', ['apply']);
        $this->assertSame([$a->id => 300.0, $b->id => 100.0], $this->shares($p));
    }

    public function test_money_not_on_any_stay_is_never_moved_without_being_shown(): void
    {
        $stay = $this->stay();
        $p = $this->sheetPayment([$stay->id => 300]);
        $p->update(['amount' => 500]);   // 200 of it sits on no stay

        $this->act($this->boss())->get(route('admin.sheet.payments.edit', $p))->assertSee('name="apply[' . $stay->id . ']"', false);
        $this->act($this->boss())->put(route('admin.sheet.payments.update', $p), $this->cash(500, 'N-2'))->assertSessionHasErrorsIn('payment', ['apply']);
        $this->assertSame([$stay->id => 300.0], $this->shares($p));
    }

    public function test_history_says_what_each_stay_had_before(): void
    {
        $co = $this->company();
        $first = $this->stay(['company_id' => $co->id]);
        $second = $this->stay(['company_id' => $co->id]);
        $p = $this->sheetPayment([$first->id => 300], ['company_id' => $co->id, 'method' => 'cash']);

        $this->act($this->boss())->put(route('admin.sheet.companies.payments.update', [$co, $p]), $this->cash(300, 'H-1', ['apply' => [$first->id => 0, $second->id => 300]]))->assertSessionHas('success');

        $said = fn (Stay $s) => ActivityLog::where('subject_type', Stay::class)->where('subject_id', $s->id)->latest('id')->value('description');
        $this->assertStringContainsString('$300.00 → $0.00', $said($first));
        $this->assertStringContainsString('$0.00 → $300.00', $said($second));
        $main = ActivityLog::where('subject_type', Company::class)->where('subject_id', $co->id)->latest('id')->value('description');
        $this->assertStringContainsString($second->guest_name, $main);
        $this->assertStringNotContainsString('$300.00 → $300.00', $main);   // the same money is not written as a change
    }

    public function test_the_edit_page_shows_the_guests_history_and_says_the_most_it_can_be(): void
    {
        $stay = $this->stay();
        $p = $this->sheetPayment([$stay->id => 100]);
        $this->act($this->boss())->get(route('admin.sheet.payments.edit', $p))->assertSee('subject_type=' . urlencode(Stay::class), false);

        $b = $this->booking();   // 200 due
        $bp = $this->bookingCash($b, 50, 'H-2');
        $this->act($this->boss())->put(route('admin.bookings.payments.update', [$b, $bp]), $this->cash(201, 'H-2'))->assertSessionHasErrorsIn('payment', ['amount']);
        $this->assertStringContainsString('at most', session('errors')->getBag('payment')->first('amount'));
    }

    // ── company payments ────────────────────────────────────────────────────

    public function test_a_company_payment_can_be_spread_again(): void
    {
        $co = $this->company();
        $first = $this->stay(['company_id' => $co->id]);    // in house since 10/12: 500 owed so far
        $second = $this->stay(['company_id' => $co->id]);
        $p = $this->sheetPayment([$first->id => 300], ['company_id' => $co->id, 'method' => 'cash']);
        $url = route('admin.sheet.companies.payments.update', [$co, $p]);

        $this->act($this->boss())->get(route('admin.sheet.companies.payments.edit', [$co, $p]))->assertSee($first->guest_name)->assertSee($second->guest_name);
        $this->act($this->boss())->put($url, $this->cash(400, 'C-1', ['apply' => [$first->id => 300]]))->assertSessionHasErrorsIn('payment', ['apply']);
        $this->act($this->boss())->put($url, $this->cash(600, 'C-1', ['apply' => [$first->id => 600]]))->assertSessionHasErrorsIn('payment', ['apply']);   // owes no more than 500

        $this->act($this->boss())->put($url, $this->cash(400, 'C-1', ['apply' => [$first->id => 0, $second->id => 400]]))->assertSessionHas('success');
        $this->assertSame([$second->id => 400.0], $this->shares($p));
        $this->assertEquals(400, $p->fresh()->amount);
    }

    public function test_one_company_cannot_reach_another_companys_payment_or_stays(): void
    {
        $co = $this->company();
        $other = $this->company();
        $mine = $this->stay(['company_id' => $co->id]);
        $theirs = $this->stay(['company_id' => $other->id]);
        $p = $this->sheetPayment([$mine->id => 100], ['company_id' => $co->id]);

        $this->act($this->boss())->get(route('admin.sheet.companies.payments.edit', [$other, $p]))->assertNotFound();
        $this->act($this->boss())->put(route('admin.sheet.companies.payments.update', [$co, $p]), $this->cash(100, 'C-2', ['apply' => [$theirs->id => 100]]))
            ->assertSessionHasErrorsIn('payment', ['apply']);
        $this->assertSame([$mine->id => 100.0], $this->shares($p));
    }
}
