<?php

namespace Tests\Feature\Sheet;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\PaymentProofs;
use App\Services\Sheet\PaymentSplits;
use App\Services\Sheet\Refunds;
use App\Services\Transactions;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** One payment shared between rooms: room 101 paid 850 and 50 of it belongs to room 202 (one voucher, 800 + 50). */
class SplitPaymentTest extends TestCase
{
    use DatabaseTransactions;

    private Building $building;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-14 10:00:00');
        $this->app->instance(PaymentProofs::class, new class extends PaymentProofs {
            public function __construct() {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => 10]; }
            public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string { return 'https://api.cloudinary.test/proof/' . $publicId; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
        $this->building = Building::create(['name' => 'BV' . uniqid()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('sp') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    /** Staff who may record payments and were given "Split payments between rooms". */
    private function splitter(): User
    {
        return $this->user('staff', ['sheet.view', 'sheet.payments', 'sheet.payment_split']);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function stay(string $room, string $guest = 'Guest'): Stay
    {
        $floor = $this->building->floors()->first() ?? $this->building->floors()->create(['number' => 1]);
        $r = $floor->rooms()->create(['building_id' => $this->building->id, 'number' => $room]);

        return Stay::create(['room_id' => $r->id, 'guest_name' => $guest . ' ' . $room, 'arrival_date' => '2026-11-14', 'rate' => 95, 'status' => 'in_house']);
    }

    private function paid(Stay $stay, float $amount, string $method = 'cash', string $ref = 'RCPT-1'): Payment
    {
        $p = Payment::create(['amount' => $amount, 'paid_on' => '2026-12-10', 'method' => $method, 'reference' => $ref]);
        $p->allocations()->create(['stay_id' => $stay->id, 'amount' => $amount]);

        return $p;
    }

    private function share(Payment $p): array
    {
        return PaymentAllocation::where('payment_id', $p->id)->orderBy('id')->pluck('amount', 'stay_id')->map(fn ($v) => round((float) $v, 2))->all();
    }

    private function paidNow(Stay $s): float
    {
        return round($s->fresh(['allocations.payment'])->paidTotal(today()), 2);
    }

    // ── Splitting a payment afterwards ──────────────────────────

    public function test_a_payment_is_shared_between_rooms_and_stays_one_payment(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $p = $this->paid($a, 850);

        $this->act($this->user())->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 800, $b->id => 50]])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame([$a->id => 800.0, $b->id => 50.0], $this->share($p));
        $this->assertSame(1, Payment::count());
        $this->assertSame(850.0, round((float) $p->fresh()->amount, 2));   // the voucher is still 850
        $this->assertSame(800.0, $this->paidNow($a));
        $this->assertSame(50.0, $this->paidNow($b));
    }

    public function test_giving_the_whole_payment_to_another_room_and_taking_a_room_off_again(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $p = $this->paid($a, 100);
        $u = $this->user();

        // the money was booked on the wrong room: all of it goes to 202 (room 101's part is 0)
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 0, $b->id => 100]])->assertRedirect();
        $this->assertSame([$b->id => 100.0], $this->share($p));
        $this->assertSame(0.0, $this->paidNow($a));

        // and back: 202 off, 101 holds it all
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $b->id, 'shares' => [$a->id => 100, $b->id => 0]])->assertRedirect();
        $this->assertSame([$a->id => 100.0], $this->share($p));
        $this->assertSame(0.0, $this->paidNow($b));
    }

    public function test_the_shares_must_add_up_to_the_payment_and_name_rooms_on_the_sheet(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $p = $this->paid($a, 850);
        $u = $this->user();

        foreach ([
            [$a->id => 800, $b->id => 60],      // 860: more than the payment
            [$a->id => 700, $b->id => 50],      // 750: less than the payment
            [$a->id => 0, $b->id => 0],         // nobody
            [$a->id => 850, 999999 => 0.01],    // a room that is not there (and 850.01)
        ] as $shares) {
            $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => $shares])->assertRedirect()->assertSessionHas('error');
            $this->assertSame([$a->id => 850.0], $this->share($p), 'unchanged after ' . json_encode($shares));
        }

        // a negative share and a missing "shares" are validation errors, not a crash
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 900, $b->id => -50]])->assertSessionHasErrors();
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id])->assertSessionHasErrors('shares');
        // the same split again is not an error and changes nothing
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 850]])->assertSessionHas('success');
    }

    public function test_only_money_received_from_a_guest_and_recorded_in_the_app_can_be_split(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $u = $this->user();

        $company = Payment::create(['amount' => 100, 'paid_on' => '2026-12-10', 'method' => 'cash', 'company_id' => \App\Models\Company::create(['name' => 'Acme ' . uniqid()])->id]);
        $company->allocations()->create(['stay_id' => $a->id, 'amount' => 100]);
        $sheet = $this->paid($a, 100);
        $sheet->update(['from_sheet' => true]);
        $refund = Payment::create(['amount' => -20, 'paid_on' => '2026-12-11', 'method' => 'cash']);
        $refund->allocations()->create(['stay_id' => $a->id, 'amount' => -20]);

        foreach ([$company, $sheet, $refund] as $p) {
            $this->assertFalse(PaymentSplits::canSplit($p->fresh()));
            $this->act($u)->getJson(route('admin.sheet.payments.split-config', $p))->assertNotFound();
            $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$b->id => 1]])->assertRedirect()->assertSessionHas('error');
        }
        $this->assertSame([$a->id => 100.0], $this->share($company));
        $this->assertTrue(PaymentSplits::canSplit($this->paid($a, 10)));
    }

    public function test_the_config_lists_who_holds_what_and_what_was_paid_back(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $p = $this->paid($a, 850);
        $u = $this->user();
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 800, $b->id => 50]]);

        $j = $this->act($u)->getJson(route('admin.sheet.payments.split-config', $p))->assertOk()->json();
        $this->assertSame(850.0, (float) $j['payment']['amount']);
        $this->assertSame(['101', '202'], array_column($j['shares'], 'room'));
        $this->assertSame([800.0, 50.0], array_map('floatval', array_column($j['shares'], 'amount')));
        $this->assertSame([0.0, 0.0], array_map('floatval', array_column($j['shares'], 'floor')));

        // the rooms the payment can be shared with: guests on the sheet
        $rooms = $this->act($u)->getJson(route('admin.sheet.payments.stays'))->assertOk()->json('stays');
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($rooms, 'id'));
    }

    public function test_the_split_dialogs_room_search_finds_by_room_or_guest_in_building_and_floor_groups(): void
    {
        $other = Building::create(['name' => 'AA' . uniqid()]);
        $ground = $this->building->floors()->create(['number' => 0]);
        $first = $this->building->floors()->create(['number' => 1]);
        $mk = fn ($floor, $b, $num, $guest) => Stay::create(['room_id' => $floor->rooms()->create(['building_id' => $b->id, 'number' => $num])->id, 'guest_name' => $guest, 'arrival_date' => '2026-11-14', 'rate' => 95, 'status' => 'in_house']);
        $s10 = $mk($first, $this->building, '10', 'Kisoka David');
        $s2 = $mk($first, $this->building, '2', 'Amuri Moro');
        $s101 = $mk($ground, $this->building, '101', 'Ntaboba Eric');
        $sA = $mk($other->floors()->create(['number' => 3]), $other, '301', 'Kisoka Junior');
        $u = $this->user();
        $url = route('admin.sheet.payments.stays', ['select2' => 1]);

        // everything, in building (A…), floor and natural room order: "AA… · Floor 3" first, then the ground floor, then floor 1 (2 before 10)
        $all = $this->act($u)->getJson($url)->assertOk();
        $labels = array_column($all->json('results'), 'text');
        $this->assertSame([$other->name . ' · Floor 3', $this->building->name . ' · Ground floor', $this->building->name . ' · Floor 1'], $labels);
        $this->assertSame([$s2->id, $s10->id], array_column($all->json('results.2.children'), 'id'));
        $this->assertFalse($all->json('pagination.more'));
        $row = $all->json('results.2.children.0');
        $this->assertSame('2', $row['room']);
        $this->assertSame('Amuri Moro', $row['guest']);
        $this->assertStringStartsWith('Room 2 · Amuri Moro · owes ', $row['text']);

        // by guest name (any case) and by room number
        $byName = $this->act($u)->getJson($url . '&q=kisoka')->json('results');
        $this->assertEqualsCanonicalizing([$s10->id, $sA->id], collect($byName)->pluck('children')->flatten(1)->pluck('id')->all());
        $this->assertSame([$s101->id, $s10->id], collect($this->act($u)->getJson($url . '&q=10')->json('results'))->pluck('children')->flatten(1)->pluck('id')->all());
        $this->assertSame([], $this->act($u)->getJson($url . '&q=nobody-by-that-name')->json('results'));

        // rooms already listed are left out; the list pages
        $left = collect($this->act($u)->getJson($url . '&exclude[]=' . $s2->id . '&exclude[]=' . $s10->id)->json('results'))->pluck('children')->flatten(1)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$s101->id, $sA->id], $left);
        for ($i = 0; $i < 41; $i++) {
            $mk($first, $this->building, '9' . $i . 'x', 'Many ' . $i);
        }
        $page1 = $this->act($u)->getJson($url)->assertOk();
        $this->assertTrue($page1->json('pagination.more'));
        $page2 = collect($this->act($u)->getJson($url . '&page=2')->json('results'))->pluck('children')->flatten(1);
        $this->assertSame(5, $page2->count());   // 45 rooms: 40 on the first page
    }

    public function test_the_room_search_needs_the_same_permission_as_the_split(): void
    {
        $payer = $this->user('staff', ['sheet.view', 'sheet.payments']);
        $this->act($payer)->getJson(route('admin.sheet.payments.stays', ['select2' => 1, 'q' => 'a']))->assertForbidden();
        $this->act($this->splitter())->getJson(route('admin.sheet.payments.stays', ['select2' => 1]))->assertOk();
    }

    public function test_a_room_can_not_end_below_what_was_already_paid_back_from_its_part(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $p = $this->paid($a, 100);
        $u = $this->user();
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 60, $b->id => 40]]);

        // 25 of the 40 goes back to room 202's guest
        $this->act($u)->post(route('admin.sheet.refunds.store', $b), [
            'amount' => 25, 'method' => 'cash', 'refunded_on' => '2026-12-14', 'reason' => 'Left early', 'payments' => [$p->id],
            'details' => ['voucher_number' => 'RV-1'], 'received_by' => 'Guest', 'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
        ])->assertRedirect();
        $this->assertSame(25.0, round((float) \App\Models\Sheet\RefundSource::where('payment_id', $p->id)->sum('amount'), 2));

        $cfg = $this->act($u)->getJson(route('admin.sheet.payments.split-config', $p))->json('shares');
        $this->assertSame(25.0, (float) collect($cfg)->firstWhere('stay_id', $b->id)['floor']);

        // 202 may not drop to 20: 25 already went back from it
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 80, $b->id => 20]])->assertSessionHas('error');
        $this->assertSame(40.0, $this->share($p)[$b->id]);
        // nor be taken off the payment
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 100]])->assertSessionHas('error');
        // but it can grow, and room 101 may give up part of its own share
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 50, $b->id => 50]])->assertSessionHas('success');
        $this->assertSame(50.0, $this->share($p)[$b->id]);

        // the refund dialogue of 202 lists this payment with the part 202 holds (50), less the 25 already paid back
        $row = app(Refunds::class)->refundable($b->fresh())->firstWhere('id', $p->id);
        $this->assertSame(50.0, $row['paid']);
        $this->assertSame(25.0, $row['left']);
    }

    // ── The permission ──────────────────────────────────────────

    public function test_splitting_is_an_opt_in_extra_with_its_own_routes(): void
    {
        $this->assertArrayHasKey('payment_split', Permissions::EXTRAS['sheet']);
        foreach (['admin.sheet.payments.split', 'admin.sheet.payments.split-config', 'admin.sheet.payments.stays'] as $route) {
            $this->assertSame(['sheet', 'payment_split'], Permissions::forRoute($route), $route);
        }

        $a = $this->stay('101');
        $b = $this->stay('202');
        $p = $this->paid($a, 100);
        $payer = $this->user('staff', ['sheet.view', 'sheet.payments']);   // records payments, was not given Split payments
        $this->act($payer)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 60, $b->id => 40]])->assertForbidden();
        $this->act($payer)->getJson(route('admin.sheet.payments.split-config', $p))->assertForbidden();
        $this->act($payer)->getJson(route('admin.sheet.payments.stays'))->assertForbidden();
        $this->assertSame([$a->id => 100.0], $this->share($p));

        $this->act($this->splitter())->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 60, $b->id => 40]])->assertRedirect()->assertSessionHas('success');
        $this->assertSame([$a->id => 60.0, $b->id => 40.0], $this->share($p));
    }

    // ── While recording ─────────────────────────────────────────

    private function recordData(float $amount, array $more = []): array
    {
        return $more + ['method' => 'other', 'amount' => $amount, 'paid_at' => '2026-12-13', 'details' => ['reference' => 'R-' . uniqid(), 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg')];
    }

    public function test_a_payment_can_be_recorded_with_a_part_for_another_room(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');

        $this->act($this->splitter())->from(route('admin.sheet.index'))->post(route('admin.sheet.payments.store', $a), $this->recordData(850, ['_stay' => $a->id, 'share' => [$b->id => 50]]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $p = Payment::firstOrFail();
        $this->assertSame(1, Payment::count());
        $this->assertSame(850.0, round((float) $p->amount, 2));
        $this->assertSame([$a->id => 800.0, $b->id => 50.0], $this->share($p));
        $this->assertSame(800.0, $this->paidNow($a));
        $this->assertSame(50.0, $this->paidNow($b));
        // both rooms say it in their History
        foreach ([$a, $b] as $s) {
            $this->assertTrue(ActivityLog::where('subject_type', Stay::class)->where('subject_id', $s->id)->where('description', 'like', '%850.00%')->exists(), 'history of ' . $s->guest_name);
        }
    }

    public function test_recording_with_no_share_is_as_before(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $this->act($this->splitter())->post(route('admin.sheet.payments.store', $a), $this->recordData(100, ['_stay' => $a->id, 'share' => [$b->id => '']]))->assertSessionHasNoErrors();
        $this->assertSame([$a->id => 100.0], $this->share(Payment::firstOrFail()));
    }

    public function test_a_share_that_is_not_allowed_or_not_possible_records_nothing(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $go = fn (User $u, array $share, float $amount = 100) => $this->act($u)->from(route('admin.sheet.index'))->post(route('admin.sheet.payments.store', $a), $this->recordData($amount, ['_stay' => $a->id, 'share' => $share]));

        // without the extra
        $go($this->user('staff', ['sheet.view', 'sheet.payments']), [$b->id => 10])->assertSessionHasErrors('share', null, 'payment');
        // more than the payment, the paying room itself, a room that is not there
        $go($this->splitter(), [$b->id => 150])->assertSessionHasErrors('share', null, 'payment');
        $go($this->splitter(), [$a->id => 10])->assertSessionHasErrors('share', null, 'payment');
        $go($this->splitter(), [999999 => 10])->assertSessionHasErrors('share', null, 'payment');
        $this->assertSame(0, Payment::count());

        // all of it to the other room is allowed (the paying room keeps nothing)
        $go($this->splitter(), [$b->id => 100])->assertSessionHasNoErrors();
        $this->assertSame([$b->id => 100.0], $this->share(Payment::firstOrFail()));
    }

    public function test_the_record_payment_dialogue_carries_the_share_block_only_for_those_who_may_split(): void
    {
        $this->stay('101');
        $url = route('admin.sheet.index', ['building' => 'all']);

        $html = $this->act($this->splitter())->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('id="psBox"', $html);
        $this->assertStringContainsString('Share with other rooms', $html);
        $this->assertStringContainsString('id="splitModal"', $html);

        $plain = $this->act($this->user('staff', ['sheet.view', 'sheet.payments']))->get($url)->assertOk()->getContent();
        $this->assertStringNotContainsString('id="psBox"', $plain);
        $this->assertStringNotContainsString('id="splitModal"', $plain);
        $this->assertStringContainsString('id="paymentModal"', $plain);   // the normal dialogue is untouched
    }

    // ── Everywhere else it shows ────────────────────────────────

    public function test_the_guest_panel_shows_each_rooms_part_and_the_split_button(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $p = $this->paid($a, 850);
        $this->act($this->user())->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 800, $b->id => 50]]);

        $mine = $this->act($this->user())->get(route('admin.sheet.stays.show', $a))->assertOk()->getContent();
        $this->assertStringContainsString('$800.00', $mine);
        $this->assertStringContainsString('share of $850.00, with room 202 $50.00', $mine);
        $this->assertStringContainsString('data-split=', $mine);
        $this->assertStringContainsString('It is shared with room 202 ($50.00), so it comes off that room too.', html_entity_decode($mine, ENT_QUOTES));   // the delete warning

        $other = $this->act($this->user())->get(route('admin.sheet.stays.show', $b))->assertOk()->getContent();
        $this->assertStringContainsString('$50.00', $other);
        $this->assertStringContainsString('share of $850.00, with room 101 $800.00', $other);

        // no Split button without the extra, and none on a payment that cannot be split
        $plain = $this->act($this->user('staff', ['sheet.view', 'sheet.payments', 'sheet.payment_delete']))->get(route('admin.sheet.stays.show', $a))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-split=', $plain);
        $this->assertStringContainsString('share of $850.00', $plain);   // everyone sees how it is shared
    }

    public function test_removing_a_shared_payment_takes_it_off_every_room(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $p = $this->paid($a, 850);
        $u = $this->user();
        $this->act($u)->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 800, $b->id => 50]]);

        $this->act($u)->delete(route('admin.sheet.payments.destroy', $p), ['_back' => '/admin/sheet'])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(0, Payment::count());
        $this->assertSame(0, PaymentAllocation::count());
        $this->assertSame(0.0, $this->paidNow($a));
        $this->assertSame(0.0, $this->paidNow($b));
        foreach ([$a, $b] as $s) {   // both rooms say it in their History
            $this->assertTrue(ActivityLog::where('subject_type', Stay::class)->where('subject_id', $s->id)->where('description', 'like', 'Removed a payment of 850.00%')->exists(), 'history of ' . $s->guest_name);
        }
    }

    public function test_transactions_counts_a_shared_payment_once_and_names_every_room(): void
    {
        $a = $this->stay('101');
        $b = $this->stay('202');
        $p = $this->paid($a, 850);
        $this->act($this->user())->post(route('admin.sheet.payments.split', $p), ['_stay' => $a->id, 'shares' => [$a->id => 800, $b->id => 50]]);

        $svc = app(Transactions::class);
        $all = fn () => $svc->filtered($svc->filters(new \Illuminate\Http\Request()))->get();
        $rows = $all()->where('id', $p->id)->where('kind', 'sheet_guest');
        $this->assertCount(1, $rows);
        $row = $rows->first();
        $this->assertSame(850.0, round((float) $row->amount, 2));
        $this->assertSame('Rooms 101, 202', $row->party_ref);
        $this->assertSame('Guest 101', $row->party);   // the room that paid comes first
        $names = $svc->appliedTo([$row])[$p->id] ?? [];
        $this->assertSame(['Guest 101', 'Guest 202'], array_column($names, 'name'));
        $this->assertSame([800.0, 50.0], array_column($names, 'amount'));

        // a payment held by one room has nothing extra to list
        $solo = $this->paid($b, 30, 'cash', 'SOLO');
        $soloRow = $all()->where('id', $solo->id)->where('kind', 'sheet_guest')->first();
        $this->assertSame('Room 202', $soloRow->party_ref);
        $this->assertSame([], $svc->appliedTo([$soloRow]));

        $html = $this->act($this->user())->get(route('admin.transactions.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Rooms 101, 202', $html);
    }
}
