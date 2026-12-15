<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Google Sheet push (system → sheet): the outbox, and direction / who / cell on the history. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cs_sync_runs', fn (Blueprint $t) => $t->string('direction', 4)->default('pull')->after('trigger'));
        Schema::table('cs_sync_changes', function (Blueprint $t) {
            $t->string('direction', 4)->default('pull')->after('kind')->index();
            $t->unsignedBigInteger('user_id')->nullable()->after('editor_name');
            $t->string('user_name', 120)->nullable()->after('user_id');
            $t->string('cell', 40)->nullable()->after('user_name');
        });

        // One pending row per stay + field: later changes update it, so a burst of edits is one write.
        Schema::create('cs_push_queue', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('stay_id')->index();
            $t->string('field', 16);                  // new guest pax company arrival rate status word resto laundry other paid
            $t->text('old_value')->nullable();        // what the system held before the first change in this batch
            $t->text('new_value')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name', 120)->nullable();
            $t->timestamp('queued_at');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('last_error', 255)->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->index(['processed_at', 'stay_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_push_queue');
        Schema::table('cs_sync_changes', fn (Blueprint $t) => $t->dropColumn(['direction', 'user_id', 'user_name', 'cell']));
        Schema::table('cs_sync_runs', fn (Blueprint $t) => $t->dropColumn('direction'));
    }
};
