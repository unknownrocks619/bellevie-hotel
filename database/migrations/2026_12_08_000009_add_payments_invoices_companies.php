<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payments with evidence, companies (with collated invoices), the official "facture normalisée" number and the
 * invoice ↔ booking link table (spec: docs/superpowers/specs/2026-12-08-payments-invoices-companies-design.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160);
            $t->string('legal_name', 200)->nullable();
            $t->string('tax_number', 60)->nullable();
            $t->string('rccm', 60)->nullable();
            $t->string('id_nat', 60)->nullable();
            $t->string('address', 255)->nullable();
            $t->string('city', 100)->nullable();
            $t->string('country', 100)->nullable();
            $t->string('contact_name', 120)->nullable();
            $t->string('email', 160)->nullable();
            $t->string('phone', 60)->nullable();
            $t->text('notes')->nullable();
            $t->string('invoice_type', 20)->default('individual'); // individual | collate | collate_individual
            $t->unsignedTinyInteger('collate_day')->nullable();      // previous period's collated invoice is due by this day
            $t->date('last_collated_until')->nullable();             // end of the last collated period (kept by the system)
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->index('name');
        });

        Schema::table('bookings', function (Blueprint $t) {
            $t->foreignId('company_id')->nullable()->after('guest_id')->constrained('companies')->nullOnDelete();
            $t->timestamp('collate_queued_at')->nullable();
            $t->foreignId('collate_queued_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('booking_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->date('paid_at');
            $t->string('method', 30);
            $t->string('reference', 120)->nullable();      // the method's main number (voucher, cheque, auth code, transaction…)
            $t->string('bank_name', 160)->nullable();
            $t->string('account_holder', 160)->nullable();
            $t->json('details')->nullable();               // every field of the method, as entered
            $t->string('proof_public_id')->nullable();     // private Cloudinary asset
            $t->string('proof_resource_type', 20)->nullable();
            $t->string('proof_format', 20)->nullable();
            $t->string('proof_name')->nullable();
            $t->unsignedInteger('proof_bytes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->index('reference');
        });

        Schema::table('invoices', function (Blueprint $t) {
            $t->string('type', 20)->default('internal')->after('id'); // internal | normalisee | collated
            $t->string('number')->nullable()->change();               // a Normalisée-only record has no INV number
            $t->string('normalisee_number', 60)->nullable()->after('number');
            $t->date('normalisee_date')->nullable()->after('normalisee_number');
            $t->foreignId('normalisee_by')->nullable()->after('normalisee_date')->constrained('users')->nullOnDelete();
            $t->timestamp('normalisee_at')->nullable()->after('normalisee_by');
            $t->foreignId('company_id')->nullable()->after('lead_id')->constrained('companies')->nullOnDelete();
            $t->date('period_from')->nullable();
            $t->date('period_to')->nullable();
            $t->char('collate_mode', 1)->nullable(); // A = all bookings of the period, B = queued only
            $t->json('company_snapshot')->nullable();
            $t->index('type');
        });
        // A Normalisée number is unique among invoices that aren't deleted.
        DB::statement('ALTER TABLE invoices ADD normalisee_active VARCHAR(60) AS (IF(deleted_at IS NULL, normalisee_number, NULL)) PERSISTENT');
        DB::statement('CREATE UNIQUE INDEX invoices_normalisee_active_unique ON invoices (normalisee_active)');

        Schema::create('invoice_booking', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $t->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $t->decimal('amount', 12, 2)->default(0);
            $t->timestamps();
            $t->unique(['invoice_id', 'booking_id']);
        });
        // Every existing booking invoice covers its booking.
        DB::statement('INSERT INTO invoice_booking (invoice_id, booking_id, amount, created_at, updated_at)
            SELECT id, booking_id, total, created_at, updated_at FROM invoices WHERE booking_id IS NOT NULL');

        // Recording payments used to be part of "Edit bookings": keep that for existing staff.
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $u) {
            $perms = json_decode((string) $u->permissions, true);
            if (is_array($perms) && in_array('bookings.edit', $perms, true)) {
                $perms = array_values(array_unique([...$perms, 'bookings.payment_record', 'bookings.payment_proof']));
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_booking');
        DB::statement('DROP INDEX invoices_normalisee_active_unique ON invoices');
        DB::statement('ALTER TABLE invoices DROP COLUMN normalisee_active');
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropConstrainedForeignId('company_id');
            $t->dropConstrainedForeignId('normalisee_by');
            $t->dropIndex(['type']);
            $t->dropColumn(['type', 'normalisee_number', 'normalisee_date', 'normalisee_at', 'period_from', 'period_to', 'collate_mode', 'company_snapshot']);
        });
        Schema::dropIfExists('booking_payments');
        Schema::table('bookings', function (Blueprint $t) {
            $t->dropConstrainedForeignId('collate_queued_by');
            $t->dropConstrainedForeignId('company_id');
            $t->dropColumn('collate_queued_at');
        });
        Schema::dropIfExists('companies');
    }
};
