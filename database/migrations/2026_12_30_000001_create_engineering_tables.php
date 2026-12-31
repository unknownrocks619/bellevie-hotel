<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Engineering: every physical thing it looks after (machines, parts, pieces in stock), the jobs done on them and the photos of
 * those jobs (spec: docs/superpowers/specs/2026-12-30-engineering-design.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eng_assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->nullable()->constrained('inv_items')->nullOnDelete();           // set for a piece of a stock item
            $t->foreignId('location_id')->nullable()->constrained('inv_locations')->nullOnDelete();   // where an unused piece is stocked
            $t->foreignId('document_id')->nullable()->constrained('inv_documents')->nullOnDelete();   // the stock entry that brought it in
            $t->foreignId('parent_id')->nullable()->constrained('eng_assets')->nullOnDelete();        // the machine a part is fitted in
            $t->foreignId('room_id')->nullable()->constrained('cs_rooms')->nullOnDelete();
            $t->string('place', 120)->nullable();                                                     // Reception, Roof…
            $t->string('type');
            $t->string('make', 120)->nullable();
            $t->string('model', 120)->nullable();
            $t->string('serial', 120)->nullable();
            $t->boolean('no_serial')->default(false);
            $t->foreignId('supplier_id')->nullable()->constrained('inv_suppliers')->nullOnDelete();
            $t->date('bought_on')->nullable();
            $t->decimal('price', 14, 4)->nullable();                     // per piece
            $t->string('currency', 3)->nullable();
            $t->unsignedSmallInteger('warranty_months')->nullable();     // null = not known, 0 = none
            $t->date('warranty_starts_on')->nullable();
            $t->date('warranty_ends_on')->nullable()->index();
            $t->unsignedTinyInteger('check_every_months')->nullable();
            $t->date('next_check_on')->nullable()->index();
            $t->timestamp('details_done_at')->nullable();
            $t->timestamp('retired_at')->nullable();
            $t->string('retired_note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('eng_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->nullable()->constrained('eng_assets')->nullOnDelete();
            $t->foreignId('room_id')->nullable()->constrained('cs_rooms')->nullOnDelete();
            $t->string('place', 120)->nullable();
            $t->string('kind', 10);                          // problem | check | move
            $t->string('fault', 80)->nullable();
            $t->text('details')->nullable();
            $t->string('noticed_by', 10)->nullable();        // guest | staff
            $t->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('reported_at');
            $t->string('status', 10)->default('open');       // open | done | cancelled
            $t->text('done_note')->nullable();
            $t->string('done_by_name', 120)->nullable();
            $t->timestamp('done_at')->nullable();
            $t->decimal('cost', 12, 2)->nullable();
            $t->string('paid_by', 10)->nullable();           // hotel | supplier
            $t->foreignId('part_id')->nullable()->constrained('eng_assets')->nullOnDelete();
            $t->boolean('blocked_room')->default(false);     // this job needs the room kept blocked
            $t->string('cancel_reason')->nullable();
            $t->timestamps();
            $t->index(['status', 'kind']);
            $t->index(['asset_id', 'status']);
            $t->index(['room_id', 'status']);
        });

        Schema::create('eng_job_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_id')->constrained('eng_jobs')->cascadeOnDelete();
            $t->string('stage', 10);                         // report | finish
            $t->string('public_id');
            $t->string('resource_type', 20)->default('image');
            $t->string('format', 10)->nullable();
            $t->string('original_name');
            $t->unsignedInteger('bytes')->default(0);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['eng_job_photos', 'eng_jobs', 'eng_assets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
