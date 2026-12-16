<?php

namespace Tests\Support;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\InvoicePdf;
use App\Services\PaymentProofs;
use App\Services\TwoFactor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Guests on the daily sheet, their charges and payments, with Cloudinary faked. "Today" is 14 December 2026. */
trait SheetInvoiceFixtures
{
    protected function setUpSheetInvoices(): void
    {
        Cache::flush();
        Http::fake();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('tax_rate', '0');
        Carbon::setTestNow('2026-12-14 10:00:00');
        $this->app->instance(PaymentProofs::class, new class extends PaymentProofs {
            public function __construct() {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => 10]; }
            public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string { return 'https://api.cloudinary.test/proof/' . $publicId; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
        $this->app->instance(InvoicePdf::class, new class extends InvoicePdf {
            public function __construct() {}
            public function render(Invoice $invoice): string { return '%PDF-1.4 fake sheet invoice'; }
            protected function push(string $bytes, Invoice $invoice): array { return ['public_id' => 'test/invoices/' . $invoice->number, 'bytes' => 10]; }
            public function fetchStored(Invoice $invoice): ?string { return null; }
        });
    }

    protected function admin(): User
    {
        return User::create(['name' => 'Super ' . uniqid(), 'email' => uniqid('si') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
    }

    /** @param list<string> $permissions */
    protected function staff(array $permissions): User
    {
        return User::create(['name' => 'Staff ' . uniqid(), 'email' => uniqid('st') . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff', 'is_active' => true, 'permissions' => $permissions]);
    }

    protected function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    protected function company(string $type = 'individual', array $more = []): Company
    {
        return Company::create($more + ['name' => 'TMB ' . uniqid(), 'invoice_type' => $type, 'is_active' => true, 'email' => 'accounts@tmb.test', 'contact_name' => 'Joel Kabeya']);
    }

    /** A guest in a room of their own; rate 100 a day. */
    protected function stay(?Company $c = null, string $guest = 'Amani Bora', string $from = '2026-12-10', ?string $out = null, array $more = []): Stay
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => (string) random_int(100, 999)]);

        return Stay::create($more + ['room_id' => $room->id, 'guest_name' => $guest, 'company_id' => $c?->id, 'arrival_date' => $from, 'checked_out_on' => $out, 'planned_departure' => $out, 'rate' => 100, 'status' => $out ? 'checked_out' : 'in_house']);
    }

    protected function charge(Stay $s, float $amount, string $kind = 'resto', string $on = '2026-12-12', array $more = []): Charge
    {
        return $s->charges()->create($more + ['kind' => $kind, 'amount' => $amount, 'charged_on' => $on]);
    }

    /** Money received on one stay, straight into the tables. */
    protected function received(Stay $s, float $amount, ?Invoice $against = null): Payment
    {
        $p = Payment::create(['method' => 'cash', 'amount' => $amount, 'paid_on' => '2026-12-14', 'invoice_id' => $against?->id]);
        $p->allocations()->create(['stay_id' => $s->id, 'amount' => $amount]);

        return $p;
    }

    /** The payment dialog's fields. */
    protected function paymentForm(float $amount, array $more = []): array
    {
        return $more + ['method' => 'other', 'amount' => $amount, 'paid_at' => '2026-12-14', 'details' => ['reference' => 'R-' . uniqid(), 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg')];
    }
}
