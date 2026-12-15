<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Google Sheet sync: runs, the history of every change, the key → stay links and the "row removed" warnings. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('cs_sync_runs', function (Blueprint $t) {
            $t->id();
            $t->string('trigger', 12);                 // schedule | manual | command
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 12);                  // ok | stopped | failed
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->char('file_hash', 64)->nullable();
            $t->json('counts')->nullable();
            $t->text('message')->nullable();
            $t->timestamps();
            $t->index('started_at');
        });

        Schema::create('cs_sync_links', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 8);                     // stay | room
            $t->string('key', 191)->unique();
            $t->unsignedBigInteger('stay_id')->nullable()->index();
            $t->unsignedBigInteger('room_id')->nullable()->index();
            $t->json('last_state')->nullable();
            $t->char('row_hash', 40)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('gone_at')->nullable();      // row no longer in the sheet
            $t->timestamps();
        });

        // The history. No foreign keys on purpose: it must survive deleted stays and rooms.
        Schema::create('cs_sync_changes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('run_id')->index();
            $t->timestamp('occurred_at')->index();
            $t->string('kind', 24)->index();
            $t->string('building', 120)->nullable();
            $t->string('room', 30)->nullable();
            $t->unsignedBigInteger('room_id')->nullable()->index();
            $t->unsignedBigInteger('stay_id')->nullable()->index();
            $t->string('guest', 160)->nullable();
            $t->string('field', 40)->nullable();
            $t->text('old_value')->nullable();
            $t->text('new_value')->nullable();
            $t->string('message', 255)->nullable();
        });

        Schema::create('cs_sync_warnings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('stay_id')->index();
            $t->string('kind', 24);                    // removed_without_checkout
            $t->string('message', 255);
            $t->timestamp('raised_at');
            $t->timestamp('resolved_at')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('resolution', 16)->nullable();  // restored | checked_out | staff
            $t->timestamps();
        });

        foreach (['cs_charges', 'cs_payments', 'cs_factures'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->boolean('from_sheet')->default(false)->after('id'));
        }
    }

    public function down(): void
    {
        foreach (['cs_charges', 'cs_payments', 'cs_factures'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('from_sheet'));
        }
        Schema::dropIfExists('cs_sync_warnings');
        Schema::dropIfExists('cs_sync_changes');
        Schema::dropIfExists('cs_sync_links');
        Schema::dropIfExists('cs_sync_runs');
    }
};
