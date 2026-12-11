<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Booking invoices (to the guest) and collated invoices (to the company) emailed as a PDF, kept exactly as sent. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('invoice_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('mail_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_address')->nullable();
            $table->string('from_name')->nullable();
            $table->string('to_address');
            $table->string('cc')->nullable();
            $table->string('subject');
            $table->text('body');
            $table->longText('html');
            $table->string('attachment_name')->nullable();
            $table->timestamps();
        });

        $templates = [
            'invoice_booking' => [
                'name'    => 'Invoice: Send to guest',
                'subject' => 'Invoice [document_number] — [hotel_name]',
                'body'    => "Dear [first_name],\n\nThank you for staying with us at [hotel_name].\n\nPlease find attached invoice [document_number] for your stay [booking_reference] ([booking_date] – [check_out_date]), total [document_total]. The balance due is [balance_due].\n\nPlease let us know if you have any question about it.\n\nKind regards,\n[user]",
            ],
            'invoice_collated' => [
                'name'    => 'Invoice: Send to company',
                'subject' => 'Invoice [document_number] — [company_name], [invoice_period]',
                'body'    => "Dear [contact_name],\n\nPlease find attached invoice [document_number] for the stays of [company_name] in [invoice_period], total [document_total]. The balance due is [balance_due].\n\nPlease let us know if you need anything else to process it.\n\nKind regards,\n[user]\n[hotel_name]",
            ],
        ];
        foreach ($templates as $key => $t) {
            if (!DB::table('email_templates')->where('key', $key)->exists()) {
                DB::table('email_templates')->insert($t + ['key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // The new extra "invoices.email" goes to whoever could already open invoices.
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (array_intersect($perms, ['invoices.print', 'bookings.invoice_print']) && !in_array('invoices.email', $perms, true)) {
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode(array_values([...$perms, 'invoices.email']))]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_emails');
        DB::table('email_templates')->whereIn('key', ['invoice_booking', 'invoice_collated'])->delete();
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = array_values(array_diff(json_decode($u->permissions, true) ?: [], ['invoices.email']));
            DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
        });
    }
};
