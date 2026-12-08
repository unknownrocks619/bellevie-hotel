<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices for won leads that have no booking (e.g. conference / food only), issued from the latest proforma.
 * They share the invoices table (and the INV-YYYY-0001 numbering) with booking invoices (booking_id is
 * left empty); lead_id / proforma_id / lead_snapshot / tax_exempt are added. Every lead invoice is also kept as a PDF in
 * Cloudinary as a private asset (pdf_* columns). Staff permissions leads.invoice_* start ungranted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->json('booking_snapshot')->nullable()->change();
            $table->foreignId('lead_id')->nullable()->after('booking_id')->constrained('leads')->nullOnDelete();
            $table->foreignId('proforma_id')->nullable()->after('lead_id')->constrained('proformas')->nullOnDelete();
            $table->json('lead_snapshot')->nullable()->after('booking_snapshot');
            $table->boolean('tax_exempt')->default(false)->after('tax_label');
            $table->string('pdf_public_id')->nullable()->after('terms');
            $table->unsignedInteger('pdf_bytes')->nullable()->after('pdf_public_id');
            $table->timestamp('pdf_stored_at')->nullable()->after('pdf_bytes');
            $table->string('pdf_error', 500)->nullable()->after('pdf_stored_at');
        });
    }

    public function down(): void
    {
        DB::table('invoices')->whereNotNull('lead_id')->whereNull('booking_id')->delete();
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('proforma_id');
            $table->dropConstrainedForeignId('lead_id');
            $table->dropColumn(['lead_snapshot', 'tax_exempt', 'pdf_public_id', 'pdf_bytes', 'pdf_stored_at', 'pdf_error']);
        });
    }
};
