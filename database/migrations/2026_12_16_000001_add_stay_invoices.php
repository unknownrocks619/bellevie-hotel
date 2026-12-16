<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices for one daily-sheet guest (invoices.type = 'stay'), several per stay. invoice_stay now remembers what each
 * invoice billed (room days, their amount and each charge, in sheet prices), so nothing is billed twice.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('invoice_stay', 'days')) {
            Schema::table('invoice_stay', function (Blueprint $table) {
                $table->unsignedInteger('days')->default(0);
                $table->decimal('room_amount', 14, 2)->default(0);
                $table->json('charges')->nullable();   // {"charge id": amount billed from it}
            });
        }

        // Collated invoices issued before this billed the whole stay as it stood then.
        foreach (DB::table('invoice_stay')->whereNull('charges')->get(['invoice_id', 'stay_id']) as $link) {
            $invoice = DB::table('invoices')->where('id', $link->invoice_id)->first(['items', 'created_at']);
            $line = collect(json_decode($invoice->items ?? '[]', true))->firstWhere('stay_id', $link->stay_id);
            $days = (int) ($line['duration'] ?? 0);
            $charges = DB::table('cs_charges')->where('stay_id', $link->stay_id)
                ->whereDate('charged_on', '<=', $invoice->created_at)->where('created_at', '<=', $invoice->created_at)->pluck('amount', 'id');

            DB::table('invoice_stay')->where('invoice_id', $link->invoice_id)->where('stay_id', $link->stay_id)->update([
                'days'        => $days,
                'room_amount' => round($days * (float) DB::table('cs_stays')->where('id', $link->stay_id)->value('rate'), 2),
                'charges'     => json_encode((object) $charges->map(fn ($a) => (float) $a)->all()),
            ]);
        }

        if (!DB::table('email_templates')->where('key', 'invoice_stay')->exists()) {
            DB::table('email_templates')->insert([
                'key'        => 'invoice_stay',
                'name'       => 'Invoice: Daily-sheet guest',
                'subject'    => 'Invoice [document_number] — [hotel_name]',
                'body'       => "Dear [contact_name],\n\nPlease find attached invoice [document_number] for the stay of [guest_name] ([invoice_period]), total [document_total]. The balance due is [balance_due].\n\nPlease let us know if you have any question about it.\n\nKind regards,\n[user]\n[hotel_name]",
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // The new extra "invoices.stay_create" goes to whoever could already issue company invoices.
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (in_array('invoices.collate', $perms, true) && !in_array('invoices.stay_create', $perms, true)) {
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode(array_values([...$perms, 'invoices.stay_create']))]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoice_stay', fn (Blueprint $table) => $table->dropColumn(['days', 'room_amount', 'charges']));
        DB::table('email_templates')->where('key', 'invoice_stay')->delete();
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = array_values(array_diff(json_decode($u->permissions, true) ?: [], ['invoices.stay_create']));
            DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
        });
    }
};
