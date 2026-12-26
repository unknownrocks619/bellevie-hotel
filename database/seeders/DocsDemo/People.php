<?php

namespace Database\Seeders\DocsDemo;

use App\Models\Company;
use App\Models\Document;
use App\Models\Guest;
use App\Models\GuestNote;
use Illuminate\Support\Str;

/** Invented companies and guests. */
class People
{
    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $this->companies();
        $this->guests();
    }

    private function companies(): void
    {
        $d = $this->demo;
        // "Collated up to" two full months ago, with stays waiting from last month: the overdue-collation case.
        $covered = $d->day(0)->subMonthsNoOverflow(2)->endOfMonth()->toDateString();
        $list = [
            'mining' => ['Sample Mining Co. (demo)', 'corporate', 'collate_individual', 'delay', 'Morgan Example', 1, [
                'legal_name' => 'Sample Mining Company SARL (fictional)', 'collate_day' => 1, 'contract_amount' => 24000, 'last_collated_until' => $covered,
                'notes' => 'Pays about two weeks late. Send the monthly statement to the billing contact.']],
            'ngo' => ['Example NGO Partners (demo)', 'ngo', 'collate', 'ok', 'Noor Placeholder', 2, [
                'legal_name' => 'Example NGO Partners ASBL (fictional)', 'tax_exempt' => true, 'collate_day' => 10, 'notes' => 'Tax exempt: certificate on file.']],
            'bank' => ['Placeholder Bank Ltd (demo)', 'bank', 'individual', 'hold', 'Robin Specimen', 3, [
                'legal_name' => 'Placeholder Bank Limited (fictional)', 'notes' => 'Credit on hold until the disputed invoice is settled.']],
            'embassy' => ['Fictional Embassy Services (demo)', 'embassy', 'collate', 'ok', 'Dana Mockup', 4, ['collate_day' => 15, 'contract_amount' => 9000]],
            'travel' => ['Demo Travel Agency (demo)', 'travel_agent', 'collate_individual', 'ok', 'Sasha Fixture', 5, ['collate_day' => 8]],
            'builder' => ['Testville Construction (demo)', 'corporate', 'individual', 'ok', 'Kim Testcase', 6, ['is_active' => false]],
        ];
        $companies = [];
        foreach ($list as $key => [$name, $type, $invoice, $financial, $contact, $n, $extra]) {
            $domain = Str::slug(Str::before($name, ' (')) . '.example.test';
            $companies[$key] = $d->at(-180 + $n, '10:00', fn () => Company::create($extra + [
                'name' => $name, 'organization_type' => $type, 'invoice_type' => $invoice, 'financial_status' => $financial,
                'contact_name' => $contact, 'email' => 'accounts@' . $domain, 'phone' => '+000 000 02' . str_pad((string) $n, 2, '0', STR_PAD_LEFT),
                'address' => $n . ' Placeholder Road', 'city' => 'Sampleville', 'country' => 'Demoland',
                'tax_number' => 'DEMO-TAX-10' . $n, 'rccm' => 'DEMO-RCCM-10' . $n, 'id_nat' => 'DEMO-ID-10' . $n,
                'is_active' => true,
            ]));
            $companies[$key]->forceFill(['created_by' => $d->get('owner')->id])->save();
        }
        $d->keep('companies', $companies);

        // The exemption certificate a tax-exempt company must have on file.
        $cert = $d->at(-150, '11:00', fn () => Document::create([
            'title' => 'Tax exemption certificate · Example NGO Partners', 'description' => 'Invented certificate used for the demo.',
            'category' => Document::TAX_CATEGORY, 'company_id' => $companies['ngo']->id, 'status' => 'draft', 'created_by' => $d->get('owner')->id,
        ]));
        $v = $d->at(-150, '11:05', fn () => $cert->versions()->create([
            'version' => 1, 'original_filename' => 'demo-exemption-certificate.pdf', 'public_id' => 'demo/documents/exemption-certificate',
            'bytes' => 48211, 'sha256' => hash('sha256', 'demo-exemption-certificate'), 'page_sizes' => [[595.28, 841.89]], 'fields' => [],
            'uploaded_by' => $d->get('owner')->id,
        ]));
        $cert->forceFill(['current_version_id' => $v->id, 'status' => 'completed', 'completed_at' => $d->moment(-150, '11:10'), 'completed_by' => $d->get('owner')->id])->save();
        $d->keep('certificate', $cert);
    }

    private function guests(): void
    {
        $d = $this->demo;
        $names = [
            'alice' => ['Ms', 'Alice', 'Sample'], 'benjamin' => ['Mr', 'Benjamin', 'Example'], 'chloe' => ['Mrs', 'Chloe', 'Placeholder'],
            'daniel' => ['Mr', 'Daniel', 'Placeholder'], 'esther' => ['Ms', 'Esther', 'Specimen'], 'felix' => ['Mr', 'Felix', 'Demoson'],
            'grace' => ['Ms', 'Grace', 'Mockley'], 'hugo' => ['Mr', 'Hugo', 'Testwell'], 'irene' => ['Dr', 'Irene', 'Fixture'],
            'julian' => ['Mr', 'Julian', 'Fixture'], 'kira' => ['Ms', 'Kira', 'Sample'], 'leon' => ['Mr', 'Leon', 'Example'],
            'mira' => ['Ms', 'Mira', 'Placeholder'], 'nolan' => ['Mr', 'Nolan', 'Specimen'], 'olive' => ['Mrs', 'Olive', 'Demoson'],
            'pascal' => ['Mr', 'Pascal', 'Mockley'], 'quinn' => ['Ms', 'Quinn', 'Testwell'], 'rosa' => ['Mrs', 'Rosa', 'Fixture'],
            'samuel' => ['Mr', 'Samuel', 'Sample'], 'tara' => ['Ms', 'Tara', 'Example'], 'ulric' => ['Mr', 'Ulric', 'Mockup'],
            'vera' => ['Ms', 'Vera', 'Testcase'], 'wendy' => ['Mrs', 'Wendy', 'Specimen'], 'xavier' => ['Mr', 'Xavier', 'Demo'],
            'yara' => ['Ms', 'Yara', 'Sample'], 'zane' => ['Mr', 'Zane', 'Example'], 'victor' => ['Mr', 'Victor', 'Mockup'],
        ];
        $guests = [];
        $i = 0;
        foreach ($names as $key => [$title, $first, $last]) {
            $i++;
            $guests[$key] = $d->at(-120 + $i * 3, '12:00', fn () => Guest::create([
                'initials' => $title, 'first_name' => $first, 'last_name' => $last, 'email' => strtolower($first . '.' . $last) . '@example.test',
                'phone' => '+000 000 1' . str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'source' => ['staff', 'frontend', 'staff', 'frontend'][$i % 4],
                'nationality' => 'Demoland', 'city' => 'Sampleville', 'country' => 'Demoland',
            ]));
        }
        $guests['alice']->update([
            'vip_status' => 'gold', 'id_type' => 'Passport', 'id_number' => 'DEMO-P-0001', 'date_of_birth' => '1988-04-12',
            'address' => '10 Example Street', 'special_requests' => 'Quiet room on a high floor. Extra pillows.',
        ]);
        $guests['irene']->update(['vip_status' => 'platinum', 'special_requests' => 'Long stays: weekly linen change.']);
        $guests['benjamin']->update(['vip_status' => 'silver']);
        $guests['victor']->update(['is_blacklisted' => true, 'internal_notes' => 'Left without settling the bill (demo case). Ask for a deposit.']);

        foreach ([
            ['alice', 'booking', 'Prefers room 201. Drinks sparkling water.', -40, 'front'],
            ['alice', 'general', 'Asked about the monthly rate for next year.', -6, 'owner'],
            ['victor', 'complaint', 'Do not accept a booking without payment in advance.', -25, 'owner'],
            ['irene', 'compliment', 'Works from the room: needs the desk lamp.', -9, 'front'],
        ] as [$g, $type, $note, $offset, $by]) {
            $d->at($offset, '15:00', fn () => GuestNote::create(['guest_id' => $guests[$g]->id, 'user_id' => $d->get($by)->id, 'type' => $type, 'note' => $note]));
        }
        $d->keep('guests', $guests);
    }
}
