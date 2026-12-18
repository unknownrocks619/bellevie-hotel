<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Daily Sheet change log: one short line for every change a staff member makes on the sheet. Open sheets poll it (the id is the
 * version) to know when to refresh themselves and the open guest panel. Lines older than two days are pruned by the writer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_changes', function (Blueprint $t) {
            $t->id();
            $t->timestamp('created_at')->nullable()->index();
            $t->unsignedBigInteger('stay_id')->nullable();
            $t->unsignedBigInteger('room_id')->nullable();
            $t->unsignedBigInteger('prev_room_id')->nullable();
            $t->unsignedBigInteger('into_stay_id')->nullable();   // a merge: the record the guest now lives in
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name', 120)->nullable();
            $t->string('client', 40)->nullable();                 // the browser tab that made it, so that tab can skip its own change
            $t->string('kind', 20);
            $t->string('text', 160)->default('');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_changes');
    }
};
