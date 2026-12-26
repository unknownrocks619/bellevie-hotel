<?php

namespace Database\Seeders\DocsDemo;

use App\Models\RateType;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Support\Facades\DB;

/** Hotel settings, exchange rates and the staff accounts (all invented; the passwords are throwaway values for a localhost demo). */
class CoreData
{
    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $this->settings();
        $this->exchangeRates();
        $this->users();
    }

    private function settings(): void
    {
        $d = $this->demo;
        $general = [
            'hotel_name' => 'Bellevie Demo Hotel',
            'hotel_tagline' => 'A fictional hotel used for documentation',
            'hotel_description' => 'Bellevie Demo Hotel is an invented property. All guests, companies and figures shown here are fictional.',
            'hotel_email' => 'hello@demo-hotel.example.test',
            'hotel_phone' => '+000 000 0100',
            'hotel_address' => '1 Example Avenue',
            'hotel_city' => 'Sampleville',
            'hotel_country' => 'Demoland',
            'hotel_pan_number' => 'DEMO-TAX-0001',
            'currency' => 'USD',
            'currency_symbol' => '$',
            'tax_rate' => '16',
            'vat_label' => 'VAT',
            'service_charge_rate' => '0',
            'check_in_time' => '14:00',
            'check_out_time' => '11:00',
            'analytics_enabled' => '1',
            'proforma_bank_details' => "Demo Bank\nAccount name: Bellevie Demo Hotel\nAccount number: DEMO-0001 (fictional)",
            'proforma_terms' => 'Prices are valid until the date shown. 50% is due on confirmation. This is demonstration text.',
            'invoice_terms' => 'Thank you for staying with us. (Demonstration text.)',
            'facebook_url' => 'https://social.example.test/bellevie-demo',
            'instagram_url' => 'https://photos.example.test/bellevie-demo',
        ];
        foreach ($general as $key => $value) {
            Setting::set($key, $value, 'general');
        }

        Setting::set('no_show_reasons', json_encode(['Flight delayed', 'Cancelled by phone', 'No contact from guest', 'Booked twice by mistake']), 'bookings');
        Setting::set('document_categories', json_encode(['Conference contract', 'Event agreement', 'Supplier agreement', 'Tax exemption', 'Other']), 'documents');
        Setting::set('payment_banks', json_encode([
            ['name' => 'Demo Bank', 'account_name' => 'Bellevie Demo Hotel', 'account_number' => 'DEMO-0001', 'swift' => 'DEMOXXXX'],
            ['name' => 'Sample Credit Union', 'account_name' => 'Bellevie Demo Hotel', 'account_number' => 'DEMO-0002', 'swift' => 'SMPLXXXX'],
        ]), 'payments');

        // Daily Sheet: shift names; what was typed before this moment belongs to no shift.
        Setting::set('sheet_shifts', json_encode(['Morning', 'Afternoon', 'Night']), 'sheet');
        Setting::set('sheet_shift_since', $d->day(-3)->toDateTimeString(), 'sheet');

        // Door cards (enabled for the demo by DOORCARDS_ENABLED): stay "connected" for a day after seeding.
        Setting::set('doorcards_silent_minutes', '1440', 'sheet');
        Setting::set('doorcards_grace_minutes', '90', 'sheet');
        Setting::set('doorcards_shared_issuers', 'frontdesk', 'sheet');

        Setting::set('inventory_po_approval_limit', '1500', 'inventory');
        Setting::set('inventory_wastage_approval_value', '40', 'inventory');
        Setting::set('inventory_variance_alert_value', '20', 'inventory');
        Setting::set('inventory_price_alert_pct', '10', 'inventory');
        Setting::set('inventory_tax_rates', '0,8,16', 'inventory');

        RateType::firstOrCreate(['name' => 'Government'], ['discount_percent' => 12, 'sort_order' => 9]);
    }

    private function exchangeRates(): void
    {
        $rows = [];
        foreach ([-120 => [2780, 3010], -60 => [2805, 3040], -30 => [2820, 3065], -7 => [2835, 3090], 0 => [2840, 3100]] as $offset => [$usd, $eur]) {
            foreach (['USD' => $usd, 'EUR' => $eur] as $code => $cdf) {
                $rows[] = [
                    'rate_date' => $this->demo->date($offset), 'currency' => $code, 'cdf_per_unit' => $cdf, 'buy' => $cdf - 10, 'sell' => $cdf + 10,
                    'source' => 'manual', 'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }
        DB::table('exchange_rates')->insert($rows);
    }

    private function users(): void
    {
        $d = $this->demo;

        $d->keep('owner', $this->user('Demo Owner', 'demo.owner@example.test', 'super_admin', 'General Manager', '+000 000 0001', [], -200));

        $d->keep('front', $this->user('Demo Front Desk', 'front.desk@example.test', 'staff', 'Receptionist', '+000 000 0002', [
            'dashboard.view',
            'sheet.view', 'sheet.create', 'sheet.edit', 'sheet.status', 'sheet.charges', 'sheet.factures', 'sheet.payments', 'sheet.move', 'sheet.handover',
            'sheet_companies.view', 'sheet_shifts.view', 'sheet_shifts.create',
            'bookings.view', 'bookings.create', 'bookings.edit',
            'guests.view', 'leads.view',
        ], -150));

        $d->keep('store', $this->user('Demo Store Keeper', 'store@example.test', 'staff', 'Store keeper', '+000 000 0003', [
            'inventory_stock.view', 'inventory_items.view',
            'inventory_entries.view', 'inventory_entries.new_issue', 'inventory_entries.new_transfer', 'inventory_entries.new_wastage', 'inventory_entries.new_count', 'inventory_entries.new_bar_sheet',
            'inventory_purchases.view', 'inventory_purchases.create', 'inventory_purchases.receive',
            'inventory_issues.view', 'inventory_issues.create', 'inventory_issues.edit', 'inventory_issues.post',
            'inventory_wastage.view', 'inventory_wastage.create', 'inventory_wastage.post',
            'inventory_counts.view', 'inventory_counts.create', 'inventory_counts.edit', 'inventory_counts.post',
        ], -120));

        $d->keep('accounts', $this->user('Demo Accountant', 'accounts@example.test', 'staff', 'Accountant', '+000 000 0004', [
            'dashboard.view', 'transactions.view', 'transactions.export',
            'invoices.view', 'invoices.print', 'invoices.email', 'invoices.export', 'invoices.collate', 'invoices.normalisee',
            'companies.view', 'companies.create', 'companies.edit', 'companies.financial_status',
            'sheet_companies.view', 'sheet_companies.payments', 'sheet_companies.export', 'sheet_companies.print',
        ], -90));

        $d->keep('auditor', $this->user('Demo Night Auditor', 'night.audit@example.test', 'staff', 'Night auditor', '+000 000 0005', [
            'sheet.view', 'sheet_audit.view', 'sheet_audit.insights', 'sheet_audit.review', 'sheet_audit.export', 'analytics_sheet.view',
        ], -60));

        $former = $this->user('Demo Former Staff', 'former.staff@example.test', 'staff', 'Receptionist (left)', '+000 000 0006', ['dashboard.view'], -300);
        $former->forceFill(['is_active' => false, 'last_login_at' => $d->moment(-45, '17:00')])->save();

        // A username account waiting for a device to be approved.
        $hk = $d->at(-2, '09:00', fn () => User::create([
            'name' => 'Demo Housekeeping', 'username' => 'housekeeping.demo', 'login_type' => 'username', 'login_code' => '000000', 'login_code_set_at' => now(),
            'password' => Demo::PASSWORD, 'role' => 'staff', 'job_title' => 'Housekeeping supervisor', 'phone' => '+000 000 0007',
            'permissions' => ['sheet.view', 'sheet.handover'], 'is_active' => true,
        ]));
        UserDevice::create([
            'user_id' => $hk->id, 'device_hash' => hash('sha256', 'demo-device-housekeeping'), 'status' => 'pending',
            'requested_at' => $d->moment(0, '07:40'), 'expires_at' => now()->addDays(3), 'requests' => 1, 'last_ip' => '127.0.0.1', 'last_seen_at' => $d->moment(0, '07:40'),
            'info' => [
                'browser' => 'Chrome', 'os' => 'Android', 'kind' => 'Phone', 'user_agent' => 'Mozilla/5.0 (Linux; Android 14) Demo browser', 'ip' => '192.0.2.20',
                'client' => ['timezone' => 'Africa/Kinshasa', 'screen' => '390 x 844', 'pixel_ratio' => 3, 'platform' => 'Android', 'language' => 'fr-CD', 'cores' => 8, 'memory_gb' => 4],
            ],
        ]);
        UserDevice::create([
            'user_id' => $hk->id, 'device_hash' => hash('sha256', 'demo-device-office-pc'), 'label' => 'Office PC', 'status' => 'approved',
            'requested_at' => $d->moment(-20, '08:00'), 'decided_at' => $d->moment(-20, '08:05'), 'decided_by' => $d->get('owner')->id,
            'requests' => 1, 'last_ip' => '127.0.0.1', 'last_seen_at' => $d->moment(-1, '16:20'),
            'info' => ['browser' => 'Firefox', 'os' => 'Windows', 'kind' => 'Computer'],
        ]);
        $d->keep('housekeeping', $hk);
    }

    private function user(string $name, string $email, string $role, string $job, string $phone, array $permissions, int $since): User
    {
        $user = $this->demo->at($since, '09:00', fn () => User::create([
            'name' => $name, 'email' => $email, 'login_type' => 'email', 'password' => Demo::PASSWORD, 'role' => $role,
            'job_title' => $job, 'phone' => $phone, 'permissions' => $permissions ?: null, 'is_active' => true,
        ]));
        $user->forceFill(['last_login_at' => $this->demo->moment(-1, '08:15')])->save();

        return $user;
    }
}
