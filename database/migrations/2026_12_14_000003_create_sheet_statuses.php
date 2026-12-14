<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client Sheet statuses the hotel can rename and recolour (Client Sheet → Statuses): the Excel words CHECKIN / CONTINUE / CHECKOUT /
 * EMPTY / BLOCK for the room, DUE / PAID for the money, plus any custom room statuses. Stays may carry one custom status.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('cs_statuses', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10);              // room | payment
            $t->string('key', 20)->nullable();   // system statuses (tied to the workflow) have a key; custom ones don't
            $t->string('name', 30);
            $t->string('color', 7);
            $t->boolean('is_default')->default(false); // room kind: shown for a running stay with nothing else going on
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->unique(['kind', 'key']);
        });

        $now = now();
        $rows = [
            ['room', 'checkin', 'CHECKIN', '#2563EB', 0, 1],
            ['room', 'continue', 'CONTINUE', '#64748B', 1, 2],
            ['room', 'checkout', 'CHECKOUT', '#D97706', 0, 3],
            ['room', 'overdue', 'OVERDUE', '#DC2626', 0, 4],
            ['room', 'notarrived', 'NOT ARRIVED', '#DC2626', 0, 5],
            ['room', 'empty', 'EMPTY', '#9CA3AF', 0, 6],
            ['room', 'block', 'BLOCK', '#6B7280', 0, 7],
            ['payment', 'due', 'DUE', '#DC2626', 0, 1],
            ['payment', 'paid', 'PAID', '#16A34A', 0, 2],
        ];
        foreach ($rows as [$kind, $key, $name, $color, $default, $order]) {
            DB::table('cs_statuses')->insert(['kind' => $kind, 'key' => $key, 'name' => $name, 'color' => $color, 'is_default' => $default, 'is_active' => 1, 'sort_order' => $order, 'created_at' => $now, 'updated_at' => $now]);
        }

        Schema::table('cs_stays', function (Blueprint $t) {
            $t->unsignedBigInteger('status_id')->nullable()->after('status'); // a custom room status picked by hand
        });
    }

    public function down(): void
    {
        Schema::table('cs_stays', fn (Blueprint $t) => $t->dropColumn('status_id'));
        Schema::dropIfExists('cs_statuses');
    }
};
