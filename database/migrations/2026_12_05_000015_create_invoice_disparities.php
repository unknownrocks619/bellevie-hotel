<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where what was invoiced for a lead differs from its proforma; the super admin resolves or rejects. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_disparities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $t->string('proforma_number');
            $t->json('invoice_ids');
            $t->string('invoice_numbers');
            $t->decimal('quoted_total', 12, 2);
            $t->decimal('invoiced_total', 12, 2);
            $t->decimal('difference', 12, 2);
            $t->json('breakdown');
            $t->string('status', 20)->default('open')->index();
            $t->text('note')->nullable();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_disparities');
    }
};
