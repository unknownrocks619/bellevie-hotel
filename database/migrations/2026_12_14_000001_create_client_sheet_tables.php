<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Client Sheet: buildings → floors → rooms (with tags), stays, charges, payments and factures (spec: docs/superpowers/specs/2026-12-14-client-sheet-design.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_buildings', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('code', 20)->nullable();
            $t->string('address', 255)->nullable();
            $t->text('notes')->nullable();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('cs_floors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained('cs_buildings')->cascadeOnDelete();
            $t->smallInteger('number');
            $t->string('label', 80)->nullable();
            $t->timestamps();
            $t->unique(['building_id', 'number']);
        });

        Schema::create('cs_rooms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('building_id')->constrained('cs_buildings')->cascadeOnDelete();
            $t->foreignId('floor_id')->constrained('cs_floors')->cascadeOnDelete();
            $t->string('number', 30);
            $t->string('status', 10)->default('active');   // active | blocked
            $t->string('block_reason', 120)->nullable();    // e.g. "House used"
            $t->decimal('default_rate', 12, 2)->nullable();
            $t->string('notes', 255)->nullable();
            $t->timestamps();
            $t->unique(['building_id', 'number']);
        });

        Schema::create('cs_tags', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->string('color', 9)->default('#6B7280');
            $t->timestamps();
        });

        Schema::create('cs_room_tag', function (Blueprint $t) {
            $t->foreignId('room_id')->constrained('cs_rooms')->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained('cs_tags')->cascadeOnDelete();
            $t->primary(['room_id', 'tag_id']);
        });

        Schema::create('cs_stays', function (Blueprint $t) {
            $t->id();
            $t->foreignId('room_id')->constrained('cs_rooms')->restrictOnDelete();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $t->string('guest_name', 160);
            $t->unsignedSmallInteger('pax')->default(1);
            $t->date('arrival_date');
            $t->date('planned_departure')->nullable();
            $t->date('checked_out_on')->nullable();
            $t->string('status', 12)->default('in_house');  // reserved | in_house | checked_out | cancelled
            $t->decimal('rate', 12, 2)->default(0);
            $t->string('notes', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['room_id', 'status']);
            $t->index(['company_id', 'arrival_date']);
        });

        Schema::create('cs_charges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stay_id')->constrained('cs_stays')->cascadeOnDelete();
            $t->string('kind', 12);                         // resto | laundry | other
            $t->decimal('amount', 12, 2);
            $t->date('charged_on');
            $t->string('description', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['stay_id', 'charged_on']);
        });

        Schema::create('cs_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete(); // set when a company settles
            $t->decimal('amount', 12, 2);
            $t->date('paid_on');
            $t->string('method', 20);
            $t->string('reference', 120)->nullable();
            $t->string('notes', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('paid_on');
        });

        Schema::create('cs_payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained('cs_payments')->cascadeOnDelete();
            $t->foreignId('stay_id')->constrained('cs_stays')->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->index('stay_id');
        });

        Schema::create('cs_factures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stay_id')->constrained('cs_stays')->cascadeOnDelete();
            $t->string('number', 60);
            $t->decimal('amount', 12, 2)->nullable();
            $t->date('issued_on')->nullable();
            $t->string('note', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('number');
        });
    }

    public function down(): void
    {
        foreach (['cs_factures', 'cs_payment_allocations', 'cs_payments', 'cs_charges', 'cs_stays', 'cs_room_tag', 'cs_tags', 'cs_rooms', 'cs_floors', 'cs_buildings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
