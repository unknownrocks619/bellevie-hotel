<?php

namespace Database\Seeders\DocsDemo;

use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\DocumentEmail;
use App\Models\DocumentRequest;
use App\Models\DocumentSignature;
use App\Models\InvoiceEmail;
use App\Models\LeadEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Documents in every state, email logs, outlet sales, website visitors and History. */
class Extras
{
    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $this->documents();
        $this->emails();
        $this->outletSales();
        $this->visitors();
        $this->history();
    }

    private function documents(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');
        $companies = $d->get('companies');
        $rich = $d->get('richLead');
        $invoiced = $d->get('invoicedLead');

        $make = function (string $title, string $category, int $day, array $attrs, bool $file = true) use ($d, $owner) {
            return $d->at($day, '12:00', fn () => $d->as($owner, function () use ($title, $category, $attrs, $file, $owner) {
                $doc = Document::create($attrs + ['title' => $title, 'category' => $category, 'status' => 'draft', 'created_by' => $owner->id, 'description' => 'Invented document for the demo.']);
                if ($file) {
                    $v = $doc->versions()->create([
                        'version' => 1, 'original_filename' => Str::slug($title) . '.pdf', 'public_id' => 'demo/documents/' . Str::slug($title), 'bytes' => 91234,
                        'sha256' => hash('sha256', $title), 'page_sizes' => [[595.28, 841.89], [595.28, 841.89]],
                        'fields' => [['id' => 'f1', 'page' => 2, 'x' => 0.1, 'y' => 0.72, 'w' => 0.32, 'h' => 0.09]], 'uploaded_by' => $owner->id,
                    ]);
                    $doc->update(['current_version_id' => $v->id]);
                }

                return $doc->fresh();
            }));
        };

        $make('Standard conference contract', 'Conference contract', -90, ['description' => 'Master text copied onto each lead (invented).']);
        $draft = $make('Supplier agreement · Placeholder Fresh Market', 'Supplier agreement', -4, ['signer_name' => 'Jo Specimen', 'signer_company' => 'Placeholder Fresh Market (demo)', 'signer_title' => 'Manager', 'signer_email' => 'orders3@supplier.example.test']);

        $sent = $make('Conference contract · Sample Mining training days', 'Conference contract', -5, [
            'lead_id' => $rich->id, 'company_id' => $companies['mining']->id, 'status' => 'sent', 'signer_name' => 'Morgan Example', 'signer_company' => $companies['mining']->name,
            'signer_title' => 'Office Manager', 'signer_email' => $rich->email,
        ]);
        $request = $d->at(-4, '10:00', fn () => DocumentRequest::create([
            'document_id' => $sent->id, 'version_id' => $sent->current_version_id, 'method' => 'link', 'to_email' => $rich->email, 'sent_by' => $owner->id,
            'token_hash' => hash('sha256', 'demo-sign-link'), 'code' => '000000', 'expires_at' => now()->addDays(14), 'viewed_at' => $d->moment(-3, '08:20'), 'status' => 'active',
        ]));
        $d->at(-4, '10:00', fn () => DocumentEmail::create([
            'document_id' => $sent->id, 'request_id' => $request->id, 'kind' => 'sign_link', 'from_address' => 'hello@demo-hotel.example.test', 'from_name' => 'Bellevie Demo Hotel',
            'to_address' => $rich->email, 'subject' => 'Please sign: conference contract', 'body' => 'Dear Morgan, please read and sign the contract. (Demonstration message.)',
            'html' => '<p>Dear Morgan,</p><p>Please read and sign the contract. (Demonstration message.)</p>', 'user_id' => $owner->id,
        ]));

        $signed = $make('Event agreement · Sample Events Collective dinner', 'Event agreement', -16, [
            'lead_id' => $invoiced->id, 'status' => 'signed', 'signer_name' => 'Alex Fixture', 'signer_company' => 'Sample Events Collective (demo)', 'signer_title' => 'Events Lead', 'signer_email' => $invoiced->email,
        ]);
        $d->at(-15, '09:40', function () use ($d, $signed, $invoiced, $owner) {
            $r = DocumentRequest::create([
                'document_id' => $signed->id, 'version_id' => $signed->current_version_id, 'method' => 'link', 'to_email' => $invoiced->email, 'sent_by' => $owner->id,
                'token_hash' => hash('sha256', 'demo-signed-link'), 'code' => '000000', 'expires_at' => now()->addDays(14), 'viewed_at' => now(), 'verified_at' => now(), 'status' => 'signed',
            ]);
            $png = $d->signature();
            DocumentSignature::create([
                'document_id' => $signed->id, 'version_id' => $signed->current_version_id, 'request_id' => $r->id, 'method' => 'online', 'signer_name' => 'Alex Fixture',
                'signer_company' => 'Sample Events Collective (demo)', 'signer_title' => 'Events Lead', 'signed_date' => today()->toDateString(), 'signer_email' => $invoiced->email,
                'signature_png' => $png ? Str::after($png, 'base64,') : null, 'ip' => '192.0.2.10', 'user_agent' => 'Demo browser', 'code_verified_at' => now(), 'signed_at' => now(),
                'signed_public_id' => 'demo/documents/signed-event-agreement', 'signed_sha256' => hash('sha256', 'signed-demo'), 'signed_bytes' => 98000, 'source_sha256' => hash('sha256', $signed->title),
            ]);
            $signed->update(['signed_at' => now()]);
        });

        $expired = $make('Event agreement · Birthday dinner', 'Event agreement', -30, ['status' => 'sent', 'signer_name' => 'Riley Sample', 'signer_email' => 'riley.sample@example.test']);
        $d->at(-29, '10:00', fn () => DocumentRequest::create([
            'document_id' => $expired->id, 'version_id' => $expired->current_version_id, 'method' => 'link', 'to_email' => 'riley.sample@example.test', 'sent_by' => $owner->id,
            'token_hash' => hash('sha256', 'demo-expired-link'), 'code' => '000000', 'expires_at' => now()->addDays(14), 'status' => 'active',
        ]));
        $make('Supplier agreement · Fictional Linen Supplies (replaced)', 'Supplier agreement', -60, ['status' => 'cancelled']);
        $make('Note to file without attachment', 'Other', -2, [], false);

        $d->keep('sentDocument', $sent);
        $d->keep('signedDocument', $signed);
        $d->keep('draftDocument', $draft);
    }

    private function emails(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');
        $rich = $d->get('richLead');
        $booking = $d->get('invoicedBooking');

        $d->at(-5, '14:10', function () use ($rich, $owner) {
            $body = "Dear Morgan,\n\nPlease find our revised proforma attached.\n\nKind regards,\nDemo Owner (demonstration message)";
            $activity = $rich->activities()->create(['user_id' => $owner->id, 'type' => 'email', 'body' => 'Emailed the revised proforma to ' . $rich->email]);
            LeadEmail::create([
                'lead_id' => $rich->id, 'user_id' => $owner->id, 'lead_activity_id' => $activity->id, 'from_address' => 'hello@demo-hotel.example.test', 'from_name' => 'Bellevie Demo Hotel',
                'to_address' => $rich->email, 'subject' => 'Your revised proforma (demo)', 'body' => $body, 'html' => '<p>' . nl2br(e($body)) . '</p>',
            ]);
        });

        $invoice = $booking->invoices()->first() ?? $booking->invoice;
        if ($invoice) {
            $d->at(-27, '12:30', fn () => InvoiceEmail::create([
                'invoice_id' => $invoice->id, 'user_id' => $owner->id, 'from_address' => 'hello@demo-hotel.example.test', 'from_name' => 'Bellevie Demo Hotel',
                'to_address' => $booking->guest_email, 'subject' => 'Your invoice (demo)', 'body' => 'Thank you for your stay. (Demonstration message.)',
                'html' => '<p>Thank you for your stay. (Demonstration message.)</p>', 'attachment_name' => 'invoice.pdf',
            ]));
        }
    }

    private function outletSales(): void
    {
        $month = $this->demo->today->copy()->startOfMonth();
        foreach ([[0, 4200, 1800], [1, 6900, 3100], [2, 6400, 2900]] as [$back, $food, $drink]) {
            DB::table('inv_outlet_sales')->insert([
                'month' => $month->copy()->subMonthsNoOverflow($back)->toDateString(), 'food_sales' => $food, 'beverage_sales' => $drink,
                'created_by' => $this->demo->get('owner')->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** About five weeks of website visitors, generated from a fixed seed. */
    private function visitors(): void
    {
        $d = $this->demo;
        mt_srand(20260101);
        DB::table('page_views')->delete();
        DB::table('visitor_sessions')->delete();
        $pick = function (array $weighted) {
            $roll = mt_rand(1, array_sum($weighted));
            foreach ($weighted as $value => $weight) {
                if (($roll -= $weight) <= 0) {
                    return $value;
                }
            }

            return array_key_first($weighted);
        };
        $uuid = fn (string $seed) => preg_replace('/^(.{8})(.{4})(.{4})(.{4})(.{12})$/', '$1-$2-$3-$4-$5', md5($seed));
        $pages = ['/' => 30, '/rooms' => 22, '/restaurant' => 9, '/conference' => 9, '/gallery' => 8, '/contact' => 7, '/blog' => 6, '/page/about-us' => 4, '/page/weddings' => 3];
        $rooms = array_values(array_map(fn ($r) => '/rooms/' . $r->slug, $d->get('rooms')));
        $referrers = ['organic' => ['search.example.test', null], 'social' => ['social.example.test', null], 'referral' => ['travel-guide.example.test', null]];

        $visitors = [];
        $rows = [];
        $views = [];
        $id = 0;
        for ($day = -42; $day <= 0; $day++) {
            $count = 4 + mt_rand(0, 6) + ($day > -14 ? 2 : 0);
            for ($i = 0; $i < $count; $i++) {
                $id++;
                $start = $d->moment($day, sprintf('%02d:%02d', mt_rand(5, 22), mt_rand(0, 59)));
                $returning = $visitors && mt_rand(1, 100) <= 22;
                $key = $returning ? $visitors[mt_rand(0, count($visitors) - 1)] : $uuid('visitor-' . $id);
                if (!$returning) {
                    $visitors[] = $key;
                }
                $source = $pick(['direct' => 34, 'organic' => 32, 'social' => 12, 'referral' => 9, 'campaign' => 7, 'email' => 4, 'paid' => 2]);
                $device = $pick(['mobile' => 55, 'desktop' => 38, 'tablet' => 7]);
                $browser = $pick(['Chrome' => 60, 'Safari' => 22, 'Firefox' => 9, 'Edge' => 9]);
                $os = $device === 'desktop' ? $pick(['Windows' => 70, 'macOS' => 22, 'Linux' => 8]) : $pick(['Android' => 65, 'iOS' => 35]);
                $host = $referrers[$source][0] ?? null;
                $path = [mt_rand(1, 100) <= 70 ? '/' : $pick($pages)];
                for ($p = mt_rand(0, 5); $p > 0; $p--) {
                    $path[] = mt_rand(1, 100) <= 30 ? $rooms[mt_rand(0, count($rooms) - 1)] : $pick($pages);
                }
                $at = $start->copy();
                foreach ($path as $url) {
                    $seconds = mt_rand(8, 160);
                    $views[] = ['visitor_session_id' => $id, 'path' => $url, 'full_url' => 'http://demo-hotel.example.test' . $url, 'route_name' => null, 'seconds_on_page' => $seconds, 'viewed_at' => $at->toDateTimeString()];
                    $at->addSeconds($seconds);
                }
                $rows[] = [
                    'id' => $id, 'session_key' => $uuid('session-' . $id), 'visitor_key' => $key, 'is_new_visitor' => $returning ? 0 : 1, 'source' => $source,
                    'referrer' => $host ? "https://{$host}/results" : null, 'referrer_host' => $host,
                    'utm_source' => $source === 'campaign' ? 'newsletter' : ($source === 'paid' ? 'ads-demo' : null), 'utm_medium' => $source === 'campaign' ? 'email' : null,
                    'utm_campaign' => $source === 'campaign' || $source === 'paid' ? 'holiday-offer-demo' : null,
                    'landing_page' => $path[0], 'exit_page' => end($path), 'page_views' => count($path), 'ip_address' => '192.0.2.' . mt_rand(1, 250),
                    'user_agent' => "Demo {$browser} on {$os}", 'device_type' => $device, 'browser' => $browser, 'os' => $os, 'language' => $pick(['en' => 6, 'fr' => 4]),
                    'lead_id' => null, 'booking_id' => null, 'started_at' => $start->toDateTimeString(), 'last_activity_at' => $at->toDateTimeString(),
                    'created_at' => $start->toDateTimeString(), 'updated_at' => $at->toDateTimeString(),
                ];
            }
        }
        // A few visits that became an enquiry or a booking.
        $rows[count($rows) - 40]['lead_id'] = $d->get('richLead')->id;
        $rows[count($rows) - 25]['lead_id'] = $d->get('invoicedLead')->id;
        $rows[count($rows) - 12]['booking_id'] = $d->get('richBooking')->id;
        $rows[count($rows) - 6]['booking_id'] = $d->get('invoicedBooking')->id;
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('visitor_sessions')->insert($chunk);
        }
        foreach (array_chunk($views, 300) as $chunk) {
            DB::table('page_views')->insert($chunk);
        }
        // The journey tab of a lead reads the visit from the lead's own column.
        foreach ($rows as $row) {
            if ($row['lead_id']) {
                DB::table('leads')->where('id', $row['lead_id'])->update(['visitor_session_id' => $row['id']]);
            }
        }
        mt_srand();
    }

    private function history(): void
    {
        $d = $this->demo;
        DB::table('activity_logs')->delete();
        $owner = $d->get('owner');
        $front = $d->get('front');
        $store = $d->get('store');
        $accounts = $d->get('accounts');
        $booking = $d->get('invoicedBooking');
        $rich = $d->get('richBooking');
        $lead = $d->get('richLead');
        $stays = $d->get('sheetStays');
        $po = $d->get('partialOrder');
        $room = $d->get('rooms')['201'];

        $log = function (int $day, string $time, $user, string $module, string $action, string $description, ?object $subject = null, ?string $label = null, array $changes = []) use ($d) {
            ActivityLog::create([
                'user_id' => $user->id, 'user_name' => $user->name, 'module' => $module, 'action' => $action, 'event' => $module . '.' . $action, 'description' => $description,
                'subject_type' => $subject ? get_class($subject) : null, 'subject_id' => $subject?->id, 'subject_label' => $label, 'changes' => $changes ?: null,
                'route' => null, 'method' => in_array($action, ['view', 'login'], true) ? 'GET' : 'POST', 'url' => null, 'ip' => '192.0.2.' . (10 + $user->id),
                'user_agent' => 'Demo browser', 'created_at' => $d->moment($day, $time),
            ]);
        };
        $change = fn (string $event, string $model, string $label, array $fields = [], ?string $link = null) => ['event' => $event, 'model' => $model, 'label' => $label, 'fields' => $fields, 'link' => $link];

        $log(-9, '08:02', $owner, 'auth', 'login', 'Signed in');
        $log(-8, '10:15', $owner, 'rooms', 'edit', 'Changed room ' . $room->name, $room, $room->name, [$change('updated', 'Room', $room->name, ['price_per_night' => [110, 120]], route('admin.rooms.show', $room))]);
        $log(-6, '09:30', $front, 'bookings', 'create', 'Created booking ' . $rich->booking_reference, $rich, $rich->booking_reference, [$change('created', 'Booking', $rich->booking_reference, ['status' => [null, 'confirmed'], 'total_amount' => [null, (float) $rich->total_amount]], route('admin.bookings.show', $rich))]);
        $log(-5, '14:05', $owner, 'leads', 'edit', 'Sent a proforma on lead ' . $lead->reference, $lead, $lead->reference, [$change('updated', 'Lead', $lead->reference, ['status' => ['contacted', 'quoted']], route('admin.leads.show', $lead))]);
        $log(-4, '11:20', $accounts, 'companies', 'edit', 'Changed company Sample Mining Co. (demo)', $d->get('companies')['mining'], 'Sample Mining Co. (demo)', [$change('updated', 'Company', 'Sample Mining Co. (demo)', ['financial_status' => ['ok', 'delay']])]);
        $log(-3, '16:45', $store, 'inventory_purchases', 'create', 'Received goods on ' . $po->number, $po, $po->number, [$change('created', 'Goods received', $po->number, ['status' => ['ordered', 'partial']], route('admin.inventory.purchase-orders.show', $po))]);
        $log(-3, '17:00', $front, 'sheet', 'create', 'Recorded a payment on Room 101', $stays['felix'], 'Room 101', [$change('created', 'Payment', 'Room 101', ['amount' => [null, 200], 'method' => [null, 'cash']])]);
        $log(-2, '18:45', $front, 'sheet', 'edit', 'Moved a guest from Room 106 to Room G21', $stays['grace'], 'Room G21', [$change('updated', 'Stay', 'Grace Mockley', ['room' => ['106', 'G21']])]);
        $log(-2, '19:00', $owner, 'sheet_companies', 'view', 'Printed the statement of Sample Mining Co. (demo)');
        $log(-1, '09:00', $accounts, 'invoices', 'view', 'Exported the invoice list (CSV)');
        $log(-1, '10:30', $owner, 'staff', 'edit', 'Changed the permissions of Demo Front Desk', $front, $front->name, [$change('updated', 'Staff', $front->name, ['job_title' => ['Trainee receptionist', 'Receptionist']])]);
        $log(-1, '11:05', $owner, 'faqs', 'delete', 'Deleted an outdated FAQ', null, 'Old parking rules', [$change('deleted', 'FAQ', 'Old parking rules')]);
        $log(-1, '17:30', $front, 'auth', 'logout', 'Signed out');
        $log(0, '07:40', $d->get('housekeeping'), 'auth', 'device_access', 'Asked for access from a new device');
        $log(0, '08:00', $front, 'auth', 'login', 'Signed in');
        $log(0, '08:35', $owner, 'auth', 'login', 'Signed in');
        $log(0, '09:10', $front, 'bookings', 'edit', 'Changed the rate on booking ' . $rich->booking_reference, $rich, $rich->booking_reference, [$change('updated', 'Booking', $rich->booking_reference, ['rate' => [180, 165]], route('admin.bookings.show', $rich))]);
        $log(0, '09:30', $owner, 'bookings', 'view', 'Exported bookings (CSV)', $booking, $booking->booking_reference);
    }
}
