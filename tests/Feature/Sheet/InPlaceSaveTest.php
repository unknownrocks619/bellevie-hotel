<?php

namespace Tests\Feature\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\PaymentProofs;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The guest panel (and the dialogs opened over it: Record payment, Refund, Split) post their forms from the page without leaving it, asking
 * for JSON. The same controllers answer: {ok, message, errors, stay, focus, flash}; a plain form post still redirects as before.
 */
class InPlaceSaveTest extends TestCase
{
    use DatabaseTransactions;

    private const SIGNED = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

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
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('ip') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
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

    private function pay(float $amount, array $more = []): array
    {
        return $more + ['method' => 'other', 'amount' => $amount, 'paid_at' => '2026-12-13', 'details' => ['reference' => 'R-' . uniqid(), 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg')];
    }

    private function paid(Stay $stay, float $amount): Payment
    {
        $p = Payment::create(['amount' => $amount, 'paid_on' => '2026-12-10', 'method' => 'cash', 'reference' => 'V-' . uniqid()]);
        $p->allocations()->create(['stay_id' => $stay->id, 'amount' => $amount]);

        return $p;
    }

    public function test_a_payment_posted_for_json_is_answered_with_json_and_the_stay_to_refresh(): void
    {
        $stay = $this->stay();

        $this->act($this->user())->postJson(route('admin.sheet.payments.store', $stay), $this->pay(100, ['_back' => '/admin/sheet']))
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('stay', $stay->id)->assertJsonPath('message', fn ($m) => str_contains((string) $m, 'Payment recorded'));

        $this->assertSame(1, $stay->fresh()->allocations()->count());
    }

    public function test_a_refused_payment_comes_back_as_422_with_the_errors_and_saves_nothing(): void
    {
        $stay = $this->stay();

        $r = $this->act($this->user())->postJson(route('admin.sheet.payments.store', $stay), $this->pay(0, ['_back' => '/admin/sheet']))
            ->assertStatus(422)->assertJsonPath('ok', false);
        $this->assertNotEmpty((array) $r->json('errors'));
        $this->assertNotEmpty($r->json('message'));
        $this->assertSame(0, $stay->fresh()->allocations()->count());
    }

    public function test_a_plain_form_post_still_redirects(): void
    {
        $stay = $this->stay();

        $this->act($this->user())->post(route('admin.sheet.payments.store', $stay), $this->pay(100, ['_back' => '/admin/sheet']))->assertRedirect();
        $this->act($this->user())->post(route('admin.sheet.payments.store', $stay), $this->pay(0, ['_back' => '/admin/sheet']))->assertRedirect()->assertSessionHasErrors(null, 'payment');
    }

    public function test_a_refund_posted_for_json_is_answered_with_json(): void
    {
        $stay = $this->stay();
        $this->paid($stay, 100);

        $this->act($this->user())->postJson(route('admin.sheet.refunds.store', $stay), [
            'amount' => 20, 'method' => 'cash', 'refunded_on' => '2026-12-14', 'reason' => 'Left a day early',
            'details' => ['voucher_number' => 'RV-' . uniqid()], 'received_by' => 'Guest', 'signature' => self::SIGNED, '_back' => '/admin/sheet',
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('stay', $stay->id)->assertJsonPath('message', fn ($m) => str_contains((string) $m, 'Refund of'));
    }

    public function test_a_charge_removal_and_a_charge_for_json_answer_without_a_redirect(): void
    {
        $stay = $this->stay();
        $u = $this->user();

        $this->act($u)->postJson(route('admin.sheet.charges.store', $stay), ['kind' => 'resto', 'amount' => 37, 'charged_on' => '2026-12-12', 'description' => 'Dinner', '_back' => '/admin/sheet'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('stay', $stay->id);
        $charge = $stay->fresh()->charges()->firstOrFail();

        $this->act($u)->deleteJson(route('admin.sheet.charges.destroy', $charge), ['_back' => '/admin/sheet'])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(0, $stay->fresh()->charges()->count());
    }

    public function test_every_payment_refund_and_charge_in_the_panel_says_who_recorded_it(): void
    {
        $stay = $this->stay();
        $rita = $this->user();
        $rita->update(['name' => 'Rita Cashier']);

        $this->act($rita)->postJson(route('admin.sheet.charges.store', $stay), ['kind' => 'laundry', 'amount' => 14, 'charged_on' => '2026-12-12', 'description' => 'Shirts'])->assertOk();
        $this->act($rita)->postJson(route('admin.sheet.payments.store', $stay), $this->pay(100))->assertOk();
        $this->act($rita)->postJson(route('admin.sheet.refunds.store', $stay), [
            'amount' => 20, 'method' => 'cash', 'refunded_on' => '2026-12-14', 'reason' => 'Left a day early',
            'details' => ['voucher_number' => 'RV-' . uniqid()], 'received_by' => 'Guest', 'signature' => self::SIGNED,
        ])->assertOk();
        // what the Google Sheet brought in says so instead of naming anyone
        $sheetPay = Payment::create(['from_sheet' => true, 'amount' => 5, 'paid_on' => '2026-12-10', 'method' => 'other', 'reference' => 'Google Sheet']);
        $sheetPay->allocations()->create(['stay_id' => $stay->id, 'amount' => 5]);

        $html = $this->act($rita)->get(route('admin.sheet.stays.show', $stay))->assertOk()->getContent();
        $this->assertStringContainsString('Added by Rita Cashier · 14/12', $html);
        $this->assertStringContainsString('Recorded by Rita Cashier · 14/12', $html);
        $this->assertStringContainsString('Refund recorded by Rita Cashier · 14/12', $html);
        $this->assertStringContainsString('From the Google Sheet', $html);
    }

    public function test_someone_without_the_permission_gets_403_for_json_too(): void
    {
        $stay = $this->stay();

        $this->act($this->user('staff', ['sheet.view']))->postJson(route('admin.sheet.payments.store', $stay), $this->pay(100))->assertForbidden();
        $this->assertSame(0, $stay->fresh()->allocations()->count());
    }
}
