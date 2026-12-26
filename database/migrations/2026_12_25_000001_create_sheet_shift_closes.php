<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shift close (handover): each shift freezes the Daily Sheet money recorded since the previous one. A payment or charge is stamped with
 * the close that took it, so it is counted exactly once. `sheet_shift_since` = now, so money from before this was installed is never swept up.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('cs_shift_closes', function (Blueprint $t) {
            $t->id();
            $t->date('business_date');
            $t->string('shift', 40);
            $t->timestamp('from_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->string('closed_by_name', 120)->nullable();
            $t->string('note', 500)->nullable();
            foreach (['collected', 'refunded', 'net', 'charged'] as $c) {
                $t->decimal($c, 14, 2)->default(0);
            }
            foreach (['payments_count', 'rooms_total', 'rooms_occupied', 'pax'] as $c) {
                $t->unsignedInteger($c)->default(0);
            }
            $t->json('by_method')->nullable();
            $t->json('by_person')->nullable();
            $t->longText('snapshot')->nullable();
            $t->timestamps();
            $t->unique(['business_date', 'shift']);
        });
        Schema::table('cs_payments', fn (Blueprint $t) => $t->unsignedBigInteger('shift_close_id')->nullable()->index());
        Schema::table('cs_charges', fn (Blueprint $t) => $t->unsignedBigInteger('shift_close_id')->nullable()->index());

        DB::table('settings')->updateOrInsert(['key' => 'sheet_shift_since'], ['value' => now()->toDateTimeString(), 'group' => 'sheet', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('cs_payments', fn (Blueprint $t) => $t->dropColumn('shift_close_id'));
        Schema::table('cs_charges', fn (Blueprint $t) => $t->dropColumn('shift_close_id'));
        Schema::dropIfExists('cs_shift_closes');
        DB::table('settings')->where('key', 'sheet_shift_since')->delete();
    }
};
