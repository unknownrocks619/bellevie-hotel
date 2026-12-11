<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->decimal('contract_amount', 14, 2)->nullable()->after('invoice_type');
        });

        // A proforma / invoice PDF can travel with an email sent from the lead page.
        Schema::table('lead_emails', function (Blueprint $table) {
            $table->string('attachment_ref', 40)->nullable()->after('html');   // "proforma:12" | "invoice:7"
            $table->string('attachment_name')->nullable()->after('attachment_ref');
        });

        $templates = [
            'lead_proforma' => [
                'name'    => 'Lead: Send proforma',
                'subject' => 'Proforma [document_number] — [hotel_name]',
                'body'    => "Dear [first_name],\n\nThank you for your interest in [hotel_name].\n\nPlease find attached our proforma invoice [document_number] for [stay_dates], total [document_total].\n\nThis quotation is valid until [valid_until]. To confirm, simply reply to this email and we will send you the payment details.\n\nPlease let us know if you would like to change anything.\n\nKind regards,\n[user]",
            ],
            'lead_invoice' => [
                'name'    => 'Lead: Send invoice',
                'subject' => 'Invoice [document_number] — [hotel_name]',
                'body'    => "Dear [first_name],\n\nThank you for choosing [hotel_name].\n\nPlease find attached invoice [document_number] for [document_total]. The balance due is [balance_due].\n\nPlease do not hesitate to contact us if you have any question about it.\n\nKind regards,\n[user]",
            ],
        ];
        foreach ($templates as $key => $t) {
            if (!DB::table('email_templates')->where('key', $key)->exists()) {
                DB::table('email_templates')->insert($t + ['key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('lead_emails', fn (Blueprint $t) => $t->dropColumn(['attachment_ref', 'attachment_name']));
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('contract_amount'));
        DB::table('email_templates')->whereIn('key', ['lead_proforma', 'lead_invoice'])->delete();
    }
};
