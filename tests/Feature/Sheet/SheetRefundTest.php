<?php

namespace Tests\Feature\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Refund;
use App\Models\Sheet\RefundSource;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use App\Models\User;
use App\Services\PaymentProofs;
use App\Services\Sheet\SheetService;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Daily Sheet payment statuses with triggers (record payment / refund), custom payment statuses, and refunds (money paid back). */
class SheetRefundTest extends TestCase
{
    use DatabaseTransactions;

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
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('rf') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function refunder(): User
    {
        return $this->user('staff', ['sheet.view', 'sheet.payments', 'sheet.refund']);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function stay(): Stay
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => '101']);

        return Stay::create(['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => '2026-11-14', 'rate' => 95, 'status' => 'in_house']);
    }

    /** A payment of the guest, the way the sheet stores it. */
    private function paid(Stay $stay, float $amount, string $method = 'cash', string $on = '2026-12-10', string $ref = null): Payment
    {
        $p = Payment::create(['amount' => $amount, 'paid_on' => $on, 'method' => $method, 'reference' => $ref ?? 'V-' . uniqid()]);
        $p->allocations()->create(['stay_id' => $stay->id, 'amount' => $amount]);

        return $p;
    }

    private function paidNow(Stay $stay): float
    {
        return $stay->fresh(['allocations.payment'])->paidTotal(today());
    }

    /** A 1x1 PNG: what the signature pad sends (a PNG data URL). */
    private const SIGNED = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** What the dialogue posts: cash with a voucher number, the person who took the money and their signature. */
    private function refundData(array $more = []): array
    {
        return $more + [
            'amount' => 20, 'method' => 'cash', 'refunded_on' => '2026-12-14', 'reason' => 'Left a day early',
            'details' => ['voucher_number' => 'RV-' . uniqid()], 'received_by' => 'Guest', 'signature' => self::SIGNED,
        ];
    }

    private function menu(Stay $stay, bool $pay = true, bool $refund = true, bool $label = true): array
    {
        $stay = $stay->fresh(['charges', 'allocations.payment']);

        return collect(app(SheetService::class)->payMenu(['stay' => $stay, 'fig' => $stay->figures(today())], $pay, $refund, $label))->keyBy('name')->all();
    }

    // ── The statuses and their triggers ──────────────────────────

    public function test_paid_opens_the_payment_dialogue_and_refund_is_a_status_with_the_refund_trigger(): void
    {
        $this->assertSame('record_payment', Status::key('payment', 'paid')->trigger_key);
        $this->assertNull(Status::key('payment', 'due')->trigger_key);
        $refund = Status::key('payment', 'refund');
        $this->assertSame('REFUND', $refund->name);
        $this->assertSame('refund', $refund->trigger_key);
        $this->assertTrue($refund->isSystem());
        $this->assertSame(['record_payment', 'refund'], array_keys(Status::TRIGGERS));
    }

    public function test_the_payment_menu_follows_the_triggers_and_the_permissions(): void
    {
        $stay = $this->stay();   // owes money: nothing paid

        $m = $this->menu($stay);
        $this->assertSame('pay', $m['PAID']['act']);
        $this->assertSame('ok', $m['PAID']['state']);
        $this->assertSame('current', $m['DUE']['state']);   // the amounts say DUE
        $this->assertSame('refund', $m['REFUND']['act']);
        $this->assertSame('ok', $m['REFUND']['state']);

        // without the refund extra the REFUND status is there but greyed out; without payments PAID is too
        $m = $this->menu($stay, pay: false, refund: false);
        $this->assertSame('off', $m['REFUND']['state']);
        $this->assertSame('You cannot refund payments', $m['REFUND']['why']);
        $this->assertSame('off', $m['PAID']['state']);

        // a status without a trigger is a label; one that moved its trigger away from PAID loses the dialogue
        $custom = Status::create(['kind' => 'payment', 'name' => 'DEPOSIT PAID', 'color' => '#0E7490', 'sort_order' => 9]);
        Status::flush();
        $this->assertSame('post', $this->menu($stay)['DEPOSIT PAID']['act']);
        Status::where('id', Status::key('payment', 'paid')->id)->update(['trigger_key' => null]);
        Status::flush();
        $this->assertSame('off', $this->menu($stay)['PAID']['state']);
        $this->assertNull($custom->trigger_key);
    }

    public function test_refund_is_an_opt_in_extra_and_the_routes_need_it(): void
    {
        $this->assertArrayHasKey('refund', Permissions::EXTRAS['sheet']);
        $this->assertSame(['sheet', 'refund'], Permissions::forRoute('admin.sheet.refunds.store'));
        $this->assertSame(['sheet', 'refund'], Permissions::forRoute('admin.sheet.refunds.config'));
        $this->assertSame(['sheet', 'payments'], Permissions::forRoute('admin.sheet.stays.payment-status'));

        $stay = $this->stay();
        $this->paid($stay, 100);
        $payer = $this->user('staff', ['sheet.view', 'sheet.payments']);   // may record payments, has not been given Refund payments
        $this->act($payer)->post(route('admin.sheet.refunds.store', $stay), $this->refundData())->assertForbidden();
        $this->act($payer)->getJson(route('admin.sheet.refunds.config', $stay))->assertForbidden();
        $this->assertSame(0, Refund::count());

        // super admin always has it
        $this->act($this->user())->post(route('admin.sheet.refunds.store', $stay), $this->refundData())->assertRedirect();
        $this->assertSame(1, Refund::count());
    }

    public function test_the_sheet_only_carries_the_refund_button_for_those_who_may_refund(): void
    {
        $stay = $this->stay();
        $this->paid($stay, 100);
        $url = route('admin.sheet.index', ['building' => 'all']);

        // the ledger has no payment-status column (the REFUND status was picked there): the Refund button is on the guest's drawer, the dialogue on the sheet
        $drawer = $this->act($this->refunder())->get(route('admin.sheet.stays.show', $stay))->assertOk()->getContent();
        $this->assertStringContainsString('data-refund=', $drawer);
        $this->assertStringContainsString(route('admin.sheet.refunds.config', $stay), str_replace('\\/', '/', html_entity_decode($drawer)));
        $html = $this->act($this->refunder())->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('id="refundModal"', $html);
        // each method asks for what Record payment asks for, worded for money going out, and the handover is signed for
        foreach (['name="details[voucher_number]"', 'Receipt / expense voucher number', 'name="details[cheque_number]"', 'Issued to (name on the cheque)', 'name="details[cheque_date]"', 'name="received_by"', 'id="rfPad"', 'name="signature"'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertMatchesRegularExpression('/<fieldset class="rf-det" data-method="cheque"\s+hidden disabled\s*>/', $html);   // only the chosen method's box is live

        $staff = $this->user('staff', ['sheet.view', 'sheet.payments']);
        $this->assertStringNotContainsString('data-refund=', $this->act($staff)->get(route('admin.sheet.stays.show', $stay))->assertOk()->getContent());
        $this->assertStringNotContainsString('id="refundModal"', $this->act($staff)->get($url)->assertOk()->getContent());
    }

    // ── Settings → Statuses ──────────────────────────────────────

    public function test_the_settings_page_shows_triggers_and_adds_payment_statuses(): void
    {
        $admin = $this->user();
        $this->act($admin)->get(route('admin.settings.index'))->assertOk()
            ->assertSee('Daily Sheet · Payment status')->assertSee('Add a payment status')->assertSee('Record payment')->assertSee('REFUND');

        // add one with a trigger
        $this->act($admin)->post(route('admin.sheet-setup.statuses.store'), ['kind' => 'payment', 'name' => 'CHEQUE PENDING', 'color' => '#0E7490', 'trigger' => 'record_payment'])->assertRedirect();
        $st = Status::where('kind', 'payment')->where('name', 'CHEQUE PENDING')->first();
        $this->assertNotNull($st);
        $this->assertNull($st->key);
        $this->assertSame('record_payment', $st->trigger_key);

        // a room status added the old way is unchanged, and an unknown trigger is refused
        $this->act($admin)->post(route('admin.sheet-setup.statuses.store'), ['name' => 'LATE ONE', 'color' => '#7C3AED'])->assertRedirect();
        $this->assertSame('room', Status::where('name', 'LATE ONE')->value('kind'));
        $this->act($admin)->post(route('admin.sheet-setup.statuses.store'), ['kind' => 'payment', 'name' => 'ODD', 'color' => '#0E7490', 'trigger' => 'explode'])->assertSessionHasErrors('trigger', null, 'sheetStatuses');
        $this->assertSame(0, Status::where('name', 'ODD')->count());
        // names stay different within a kind
        $this->act($admin)->post(route('admin.sheet-setup.statuses.store'), ['kind' => 'payment', 'name' => 'paid', 'color' => '#0E7490'])->assertSessionHasErrors('name', null, 'sheetStatuses');
    }

    public function test_a_trigger_can_be_moved_but_due_never_takes_one(): void
    {
        $admin = $this->user();
        $all = Status::where('kind', 'payment')->get()->keyBy('key');
        $room = Status::where('kind', 'room')->orderBy('sort_order')->get();
        $post = function (array $statuses) use ($admin, $room) {
            $default = $room->firstWhere('is_default', true)?->id ?? $room->first()->id;
            return $this->act($admin)->put(route('admin.sheet-setup.statuses.update'), ['statuses' => $statuses, 'default' => $default]);
        };
        $rows = fn (array $triggers) => $all->mapWithKeys(fn ($s) => [$s->id => ['name' => $s->name, 'color' => $s->color] + (array_key_exists($s->key, $triggers) ? ['trigger' => $triggers[$s->key]] : [])])->all();

        $post($rows(['paid' => '', 'refund' => 'refund', 'due' => 'refund']))->assertRedirect();
        Status::flush();
        $this->assertNull(Status::key('payment', 'paid')->trigger_key);          // taken off PAID
        $this->assertNull(Status::key('payment', 'due')->trigger_key);           // DUE is worked out: its trigger is ignored
        $this->assertSame('refund', Status::key('payment', 'refund')->trigger_key);

        $post($rows(['paid' => 'record_payment']))->assertRedirect();
        Status::flush();
        $this->assertSame('record_payment', Status::key('payment', 'paid')->trigger_key);
    }

    public function test_deleting_a_custom_payment_status_puts_its_guests_back_to_automatic(): void
    {
        $stay = $this->stay();
        $st = Status::create(['kind' => 'payment', 'name' => 'ON HOLD', 'color' => '#0E7490', 'sort_order' => 9]);
        Status::flush();
        $stay->update(['payment_status_id' => $st->id]);

        $this->act($this->user())->delete(route('admin.sheet-setup.statuses.destroy', $st))->assertRedirect();
        $this->assertNull($stay->fresh()->payment_status_id);
        $this->assertNull(Status::find($st->id));

        // the system ones cannot be deleted
        $this->act($this->user())->delete(route('admin.sheet-setup.statuses.destroy', Status::key('payment', 'refund')))->assertRedirect();
        $this->assertNotNull(Status::key('payment', 'refund')->id);
    }

    // ── Labels on a guest's payment status (stored; the ledger no longer has a column for them) ──────────────────────

    public function test_a_status_without_a_trigger_is_a_label_that_replaces_due_and_can_be_taken_off(): void
    {
        $stay = $this->stay();
        $hold = Status::create(['kind' => 'payment', 'name' => 'ON HOLD', 'color' => '#0E7490', 'sort_order' => 9]);
        Status::flush();
        $payer = $this->user('staff', ['sheet.view', 'sheet.payments']);

        $this->act($payer)->postJson(route('admin.sheet.stays.payment-status', $stay), ['status_id' => $hold->id])->assertOk();
        $this->assertSame($hold->id, $stay->fresh()->payment_status_id);

        // picking what the amounts say (DUE) takes the label off
        $this->act($payer)->postJson(route('admin.sheet.stays.payment-status', $stay), ['status_id' => Status::key('payment', 'due')->id])->assertOk();
        $this->assertNull($stay->fresh()->payment_status_id);

        // a status with a trigger works through its dialogue, never through this route; nor can a room status or a stranger without the right
        $this->act($payer)->postJson(route('admin.sheet.stays.payment-status', $stay), ['status_id' => Status::key('payment', 'refund')->id])->assertUnprocessable();
        $this->act($payer)->postJson(route('admin.sheet.stays.payment-status', $stay), ['status_id' => Status::key('room', 'continue')->id])->assertUnprocessable();
        $this->act($this->user('staff', ['sheet.view']))->postJson(route('admin.sheet.stays.payment-status', $stay), ['status_id' => $hold->id])->assertForbidden();
    }

    /** The payment status pill on the drawer's header (the ledger no longer has a Payment status column): its name, or null when there is none. */
    private function drawerPayStatus(User $u, Stay $stay): ?string
    {
        $html = $this->act($u)->get(route('admin.sheet.stays.show', $stay))->assertOk()->getContent();

        return preg_match('/title="Payment status"><i class="bi bi-cash-coin me-1"><\/i>([^<]+)<\/span>/', $html, $m) ? trim($m[1]) : null;
    }

    public function test_the_drawer_shows_the_payment_status_that_the_ledger_column_used_to(): void
    {
        $admin = $this->user();
        $stay = $this->stay();

        $this->assertSame('DUE', $this->drawerPayStatus($admin, $stay), 'what is owed says DUE');
        $this->paid($stay, $stay->fresh(['charges', 'allocations.payment'])->figures(today())['total']);
        $this->assertSame('PAID', $this->drawerPayStatus($admin, $stay), 'settled says PAID');

        // a label put on the guest replaces what the amounts say, REFUND included
        $hold = Status::create(['kind' => 'payment', 'name' => 'ON HOLD', 'color' => '#0E7490', 'sort_order' => 9]);
        Status::flush();
        $stay->update(['payment_status_id' => $hold->id]);
        $this->assertSame('ON HOLD', $this->drawerPayStatus($admin, $stay));
        $stay->update(['payment_status_id' => Status::key('payment', 'refund')->id]);
        $this->assertSame('REFUND', $this->drawerPayStatus($admin, $stay));

        // nothing billed yet and no label: no pill (the balance block already says "Nothing billed yet")
        $later = Stay::create(['room_id' => $stay->room_id, 'guest_name' => 'Later', 'arrival_date' => '2026-12-20', 'rate' => 95, 'status' => 'reserved']);
        $this->assertNull($this->drawerPayStatus($admin, $later));
    }

    public function test_a_payment_takes_the_label_off_unless_it_was_made_under_a_custom_record_payment_status(): void
    {
        $stay = $this->stay();
        $stay->update(['payment_status_id' => Status::key('payment', 'refund')->id]);
        $admin = $this->user();
        $body = fn (array $more = []) => $more + ['method' => 'other', 'amount' => 10, 'paid_at' => '2026-12-13', 'details' => ['reference' => 'R-' . uniqid(), 'note' => 'x'], 'proof' => UploadedFile::fake()->image('slip.jpg')];

        $this->act($admin)->post(route('admin.sheet.payments.store', $stay), $body())->assertRedirect();
        $this->assertNull($stay->fresh()->payment_status_id, 'REFUND goes away with the next payment');

        // recorded under a custom status that carries the "record payment" trigger, the guest carries that status
        $deposit = Status::create(['kind' => 'payment', 'name' => 'DEPOSIT PAID', 'color' => '#0E7490', 'trigger_key' => 'record_payment', 'sort_order' => 9]);
        Status::flush();
        $this->act($admin)->post(route('admin.sheet.payments.store', $stay), $body(['pay_status' => $deposit->id]))->assertRedirect();
        $this->assertSame($deposit->id, $stay->fresh()->payment_status_id);

        // under PAID (a system status) or a label without the trigger: nothing is carried
        $this->act($admin)->post(route('admin.sheet.payments.store', $stay), $body(['pay_status' => Status::key('payment', 'paid')->id]))->assertRedirect();
        $this->assertNull($stay->fresh()->payment_status_id);
    }

    // ── The refund itself ────────────────────────────────────────

    public function test_the_dialogue_is_given_the_payments_with_what_is_left_on_each(): void
    {
        $stay = $this->stay();
        $a = $this->paid($stay, 100, 'cash', '2026-12-10');
        $b = $this->paid($stay, 50, 'cheque', '2026-12-12');
        $this->act($this->refunder())->post(route('admin.sheet.refunds.store', $stay), $this->refundData(['amount' => 30, 'payments' => [$a->id]]))->assertRedirect();

        $j = $this->act($this->refunder())->getJson(route('admin.sheet.refunds.config', $stay))->assertOk()->json();
        $this->assertSame(route('admin.sheet.refunds.store', $stay), $j['action']);
        $this->assertSame('Guest', $j['guest']);   // "Received by" starts with the guest's name
        $rows = collect($j['payments'])->keyBy('id');
        $this->assertCount(2, $rows);                       // the refund's own negative payment is not offered
        $this->assertEquals(['paid' => 100, 'refunded' => 30, 'left' => 70], collect($rows[$a->id])->only(['paid', 'refunded', 'left'])->all());
        $this->assertEquals(['paid' => 50, 'refunded' => 0, 'left' => 50], collect($rows[$b->id])->only(['paid', 'refunded', 'left'])->all());
        $this->assertSame('cheque', $rows[$b->id]['method']);
        $this->assertSame('Cheque', $rows[$b->id]['method_label']);
    }

    public function test_a_refund_over_two_payments_lowers_paid_and_is_split_oldest_first(): void
    {
        $stay = $this->stay();
        $a = $this->paid($stay, 100, 'cash', '2026-12-10');
        $b = $this->paid($stay, 50, 'cheque', '2026-12-12');
        $before = $stay->fresh(['charges', 'allocations.payment'])->figures(today());
        $this->assertSame(150.0, $before['paid']);

        $this->act($this->refunder())->post(route('admin.sheet.refunds.store', $stay), $this->refundData([
            'amount' => 120, 'payments' => [$b->id, $a->id], 'reason' => 'Left early', 'method' => 'cash', 'proof' => UploadedFile::fake()->image('slip.jpg'),
        ]))->assertRedirect()->assertSessionHas('success');

        $refund = Refund::first();
        $this->assertSame(120.0, (float) $refund->amount);
        $this->assertSame('Left early', $refund->reason);
        $this->assertSame($stay->id, $refund->stay_id);
        $this->assertNotNull($refund->created_by);

        // the money is a negative payment on the stay, so every total follows
        $money = $refund->payment;
        $this->assertTrue($money->isRefund());
        $this->assertSame(-120.0, (float) $money->amount);
        $this->assertTrue($money->hasProof());
        $this->assertSame(-120.0, (float) PaymentAllocation::where('payment_id', $money->id)->sum('amount'));
        $after = $stay->fresh(['charges', 'allocations.payment'])->figures(today());
        $this->assertSame(30.0, $after['paid']);
        $this->assertEqualsWithDelta($before['due'] + 120, $after['due'], 0.001);

        // taken from the older payment first
        $src = RefundSource::where('refund_id', $refund->id)->orderBy('payment_id')->get()->pluck('amount', 'payment_id')->map(fn ($v) => (float) $v)->all();
        $this->assertSame([$a->id => 100.0, $b->id => 20.0], $src);

        // the guest carries REFUND now (the ledger has no payment-status column to show it in)
        $this->assertSame(Status::key('payment', 'refund')->id, $stay->fresh()->payment_status_id);
    }

    public function test_the_amount_cannot_exceed_the_chosen_payments_but_is_free_when_none_is_chosen(): void
    {
        $stay = $this->stay();
        $a = $this->paid($stay, 100, 'cash', '2026-12-10');
        $b = $this->paid($stay, 50, 'cheque', '2026-12-12');
        $u = $this->refunder();
        $url = route('admin.sheet.refunds.store', $stay);

        // two chosen: together 150
        $this->act($u)->post($url, $this->refundData(['amount' => 150.01, 'payments' => [$a->id, $b->id]]))->assertSessionHasErrors('amount', null, 'refund');
        // one chosen: its own 100
        $this->act($u)->post($url, $this->refundData(['amount' => 100.5, 'payments' => [$a->id]]))->assertSessionHasErrors('amount', null, 'refund');
        $this->assertSame(0, Refund::count());

        $this->act($u)->post($url, $this->refundData(['amount' => 100, 'payments' => [$a->id]]))->assertSessionHasNoErrors();
        // that payment has nothing left now
        $this->act($u)->post($url, $this->refundData(['amount' => 1, 'payments' => [$a->id]]))->assertSessionHasErrors('payments', null, 'refund');
        // the other still gives 50, no more
        $this->act($u)->post($url, $this->refundData(['amount' => 50.5, 'payments' => [$b->id]]))->assertSessionHasErrors('amount', null, 'refund');
        $this->assertSame(1, Refund::count());

        // nothing chosen: any amount may be typed, and it has no source payment
        $this->act($u)->post($url, $this->refundData(['amount' => 999]))->assertSessionHasNoErrors();
        $free = Refund::orderByDesc('id')->first();
        $this->assertSame(999.0, (float) $free->amount);
        $this->assertSame(0, $free->sources()->count());
    }

    public function test_a_refund_needs_a_reason_a_sane_date_and_payments_of_this_guest(): void
    {
        $stay = $this->stay();
        $mine = $this->paid($stay, 100);
        $other = $this->paid($this->stay(), 100);
        $u = $this->refunder();
        $url = route('admin.sheet.refunds.store', $stay);

        $this->act($u)->post($url, $this->refundData(['reason' => '']))->assertSessionHasErrors('reason', null, 'refund');
        $this->act($u)->post($url, $this->refundData(['amount' => 0]))->assertSessionHasErrors('amount', null, 'refund');
        $this->act($u)->post($url, $this->refundData(['amount' => '']))->assertSessionHasErrors('amount', null, 'refund');
        $this->act($u)->post($url, $this->refundData(['refunded_on' => '2026-12-20']))->assertSessionHasErrors('refunded_on', null, 'refund');
        $this->act($u)->post($url, $this->refundData(['method' => 'barter']))->assertSessionHasErrors('method', null, 'refund');
        $this->act($u)->post($url, $this->refundData(['payments' => [$other->id]]))->assertSessionHasErrors('payments', null, 'refund');
        $this->act($u)->post($url, $this->refundData(['proof' => UploadedFile::fake()->create('x.exe', 10)]))->assertSessionHasErrors('proof', null, 'refund');
        $this->assertSame(0, Refund::count());

        // the proof is optional
        $this->act($u)->post($url, $this->refundData(['payments' => [$mine->id]]))->assertSessionHasNoErrors();
        $this->assertFalse(Refund::first()->payment->hasProof());
    }

    public function test_a_failed_refund_goes_back_with_what_was_typed_and_reopens_the_dialogue(): void
    {
        $stay = $this->stay();
        $this->paid($stay, 100);
        $u = $this->refunder();

        $this->act($u)->from(route('admin.sheet.index'))->post(route('admin.sheet.refunds.store', $stay), $this->refundData(['amount' => 5, 'reason' => '', '_refund_stay' => $stay->id, '_back' => '/admin/sheet?building=all']));
        $html = $this->act($u)->get(route('admin.sheet.index', ['building' => 'all']))->assertOk()->getContent();
        $this->assertStringContainsString('id="rfReopen"', $html);
        $this->assertStringContainsString('The refund was not saved.', $html);
        $this->assertStringContainsString('base64,iVBOR', $html);   // the signature that was drawn comes back with the dialogue
    }

    public function test_a_payment_with_refunds_cannot_be_removed_until_the_refund_is_and_removing_a_refund_clears_the_label(): void
    {
        $stay = $this->stay();
        $pay = $this->paid($stay, 100);
        $admin = $this->user();
        $this->act($admin)->post(route('admin.sheet.refunds.store', $stay), $this->refundData(['amount' => 40, 'payments' => [$pay->id]]))->assertRedirect();
        $refund = Refund::first();
        $this->assertSame(60.0, $this->paidNow($stay));

        // the paid-in payment is protected while money was paid back from it
        $this->act($admin)->delete(route('admin.sheet.payments.destroy', $pay))->assertRedirect()->assertSessionHas('error');
        $this->assertNotNull(Payment::find($pay->id));

        // the refund goes: the money counts as paid again, the label goes, its records go with it
        $this->act($admin)->delete(route('admin.sheet.payments.destroy', $refund->payment))->assertRedirect();
        $this->assertSame(100.0, $this->paidNow($stay));
        $this->assertNull($stay->fresh()->payment_status_id);
        $this->assertSame(0, Refund::count());
        $this->assertSame(0, RefundSource::count());

        $this->act($admin)->delete(route('admin.sheet.payments.destroy', $pay))->assertRedirect();
        $this->assertNull(Payment::find($pay->id));
    }

    // ── What the method asks for (as in Record payment) and the handover ─────────

    public function test_cash_needs_the_receipt_or_expense_voucher_number_and_it_can_be_used_once(): void
    {
        $stay = $this->stay();
        $pay = $this->paid($stay, 100, 'cash', '2026-12-10', 'RCPT-1');
        $u = $this->refunder();
        $url = route('admin.sheet.refunds.store', $stay);

        $this->act($u)->post($url, $this->refundData(['details' => ['voucher_number' => '']]))->assertSessionHasErrors('details.voucher_number', null, 'refund');
        $this->act($u)->post($url, $this->refundData(['details' => []]))->assertSessionHasErrors('details.voucher_number', null, 'refund');
        // a number already on a payment (case and spaces ignored) cannot be given again
        $this->act($u)->post($url, $this->refundData(['details' => ['voucher_number' => ' rcpt-1 ']]))->assertSessionHasErrors('details.voucher_number', null, 'refund');
        $this->assertSame(0, Refund::count());

        $this->act($u)->post($url, $this->refundData(['details' => ['voucher_number' => 'EXP-77'], 'payments' => [$pay->id]]))->assertSessionHasNoErrors();
        $money = Refund::first()->payment;
        $this->assertSame('EXP-77', $money->reference);
        $this->assertSame('EXP-77', $money->details['voucher_number']);

        $this->act($u)->post($url, $this->refundData(['details' => ['voucher_number' => 'EXP-77']]))->assertSessionHasErrors('details.voucher_number', null, 'refund');
        $this->assertSame(1, Refund::count());
    }

    public function test_a_cheque_refund_needs_its_number_the_bank_who_it_was_issued_to_and_its_date(): void
    {
        $stay = $this->stay();
        $this->paid($stay, 100);
        $u = $this->refunder();
        $url = route('admin.sheet.refunds.store', $stay);
        $cheque = ['cheque_number' => '000417', 'bank_name' => 'Rawbank', 'account_owner' => 'Aino Virtanen', 'cheque_date' => '2026-12-14'];

        foreach (array_keys($cheque) as $missing) {
            $d = $cheque;
            unset($d[$missing]);
            $this->act($u)->post($url, $this->refundData(['method' => 'cheque', 'details' => $d]))->assertSessionHasErrors("details.$missing", null, 'refund');
        }
        $this->assertSame(0, Refund::count());

        $this->act($u)->post($url, $this->refundData(['method' => 'cheque', 'details' => $cheque]))->assertSessionHasNoErrors();
        $money = Refund::first()->payment;
        $this->assertSame('cheque', $money->method);
        $this->assertSame('000417', $money->reference);
        $this->assertSame('Rawbank', $money->bank_name);
        $this->assertSame('Aino Virtanen', $money->account_holder);   // who it was issued to
        $this->assertSame('2026-12-14', $money->details['cheque_date']);
    }

    public function test_the_other_methods_ask_for_their_own_fields_and_ignore_the_rest(): void
    {
        $stay = $this->stay();
        $this->paid($stay, 100);
        $u = $this->refunder();
        $url = route('admin.sheet.refunds.store', $stay);
        Setting::set('payment_banks', json_encode([['name' => 'Rawbank', 'account_number' => '0012']]));

        $transfer = ['received_into' => 'Rawbank · 0012', 'sender_name' => 'Aino Virtanen', 'sender_bank' => 'Equity', 'transfer_reference' => 'TRF-9', 'transfer_date' => '2026-12-14'];
        $this->act($u)->post($url, $this->refundData(['method' => 'bank_transfer', 'details' => ['received_into' => 'Nowhere'] + $transfer]))->assertSessionHasErrors('details.received_into', null, 'refund');
        $this->act($u)->post($url, $this->refundData(['method' => 'bank_transfer', 'details' => $transfer + ['voucher_number' => 'ignored']]))->assertSessionHasNoErrors();
        $money = Refund::first()->payment;
        $this->assertSame('TRF-9', $money->reference);
        $this->assertSame('Rawbank · 0012', $money->bank_name);
        $this->assertArrayNotHasKey('voucher_number', $money->details);

        // "Other" says how it was paid back
        $this->act($u)->post($url, $this->refundData(['method' => 'other', 'details' => ['reference' => 'MM-1']]))->assertSessionHasErrors('details.note', null, 'refund');
        $this->act($u)->post($url, $this->refundData(['method' => 'other', 'details' => ['reference' => 'MM-1', 'note' => 'Mobile money']]))->assertSessionHasNoErrors();
        $this->assertSame(2, Refund::count());
    }

    public function test_the_money_is_signed_for_by_the_person_who_took_it_or_the_signed_receipt_is_attached(): void
    {
        $stay = $this->stay();
        $this->paid($stay, 100);
        $u = $this->refunder();
        $url = route('admin.sheet.refunds.store', $stay);

        // who took it is always named
        $this->act($u)->post($url, $this->refundData(['received_by' => '']))->assertSessionHasErrors('received_by', null, 'refund');
        // neither a signature nor a proof: refused
        $this->act($u)->post($url, $this->refundData(['signature' => '']))->assertSessionHasErrors('signature', null, 'refund');
        // a signature that is not a real PNG is refused (and so is anything that is not a PNG data URL)
        foreach (['data:image/png;base64,AAAA', 'hello', 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=', 'data:image/png;base64,' . str_repeat('A', 450100)] as $bad) {
            $this->act($u)->post($url, $this->refundData(['signature' => $bad]))->assertSessionHasErrors('signature', null, 'refund');
        }
        $this->assertSame(0, Refund::count());

        // the signed paper receipt as the proof is enough
        $this->act($u)->post($url, $this->refundData(['signature' => '', 'received_by' => 'Aino V', 'proof' => UploadedFile::fake()->image('receipt.jpg')]))->assertSessionHasNoErrors();
        $one = Refund::first();
        $this->assertSame('Aino V', $one->received_by);
        $this->assertNull($one->signature);
        $this->assertTrue($one->payment->hasProof());

        // so is a signature drawn on the screen
        $this->act($u)->post($url, $this->refundData(['received_by' => 'Guest']))->assertSessionHasNoErrors();
        $two = Refund::orderByDesc('id')->first();
        $this->assertSame(self::SIGNED, $two->signature);
        $this->assertSame('Guest', $two->received_by);
        $this->assertArrayNotHasKey('signature', $two->toArray(), 'the signature is not dumped with the model');
    }

    public function test_a_refund_is_money_paid_back_so_the_day_close_collects_less_and_still_balances(): void
    {
        Setting::set('sheet_eod_enabled', '0');
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Setting::set('sheet_google_id', '');
        $stay = $this->stay();
        $pay = $this->paid($stay, 100, 'cash', '2026-12-14');
        $this->act($this->refunder())->post(route('admin.sheet.refunds.store', $stay), $this->refundData(['amount' => 40, 'payments' => [$pay->id], 'refunded_on' => '2026-12-14']))->assertRedirect();

        $close = app(\App\Services\Sheet\DayCloser::class)->close(Carbon::parse('2026-12-14'));
        $this->assertEquals(60.0, (float) $close->collected);
        $this->assertEquals(0.0, (float) $close->difference);
        $this->assertEquals(60.0, (float) ($close->payments_by_method['cash'] ?? 0));
    }

    public function test_the_guest_panel_lists_refunds_apart_and_has_the_refund_button(): void
    {
        $stay = $this->stay();
        $pay = $this->paid($stay, 100);
        $this->act($this->refunder())->post(route('admin.sheet.refunds.store', $stay), $this->refundData(['amount' => 25, 'reason' => 'Rate was lower', 'payments' => [$pay->id], 'received_by' => 'Aino V', 'details' => ['voucher_number' => 'EXP-5']]));

        $html = $this->act($this->user())->get(route('admin.sheet.stays.show', $stay))->assertOk()->getContent();   // super admin: may also delete payments
        $this->assertStringContainsString('Refund</span>', $html);
        $this->assertStringContainsString('Rate was lower', $html);
        $this->assertStringContainsString('EXP-5', $html);                          // the voucher number
        $this->assertStringContainsString('Received by Aino V', $html);             // who took the money
        $this->assertStringContainsString('<img class="cp-sig" src="' . self::SIGNED, $html);   // and their signature
        $this->assertStringContainsString('data-refund=', $html);
        $this->assertStringContainsString('Remove this refund?', $html);

        $html = $this->act($this->user('staff', ['sheet.view', 'sheet.payments']))->get(route('admin.sheet.stays.show', $stay))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-refund=', $html);
    }
}
