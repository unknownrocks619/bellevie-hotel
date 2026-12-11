<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * People on a booking: each has their own contact details, room and stay dates; exactly one is the primary contact
 * (the invoice is against them, or the company). The booking's own guest_* / room / date / amount columns stay as a
 * summary (primary contact, primary's room, earliest check-in, latest check-out, sums), so older code keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_people', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $t->foreignId('guest_id')->nullable()->constrained('guests')->nullOnDelete();
            $t->string('first_name', 120);
            $t->string('last_name', 120)->default('');
            $t->string('email', 190)->nullable();
            $t->string('phone', 60)->nullable();
            $t->boolean('is_primary')->default(false);
            $t->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $t->date('check_in');
            $t->date('check_out');
            $t->unsignedInteger('nights')->default(0);
            $t->decimal('price_per_night', 12, 2)->default(0);
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->unsignedSmallInteger('adults')->default(1);
            $t->unsignedSmallInteger('children')->default(0);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->index(['room_id', 'check_in', 'check_out']);
            $t->index('booking_id');
        });

        // One person (the primary contact) for every existing booking, copied from the booking's own columns.
        $now = now();
        DB::table('bookings')->orderBy('id')->chunkById(500, function ($rows) use ($now) {
            DB::table('booking_people')->insert($rows->map(fn ($b) => [
                'booking_id' => $b->id, 'guest_id' => $b->guest_id,
                'first_name' => $b->guest_first_name, 'last_name' => (string) $b->guest_last_name,
                'email' => $b->guest_email, 'phone' => $b->guest_phone, 'is_primary' => true,
                'room_id' => $b->room_id, 'check_in' => $b->check_in, 'check_out' => $b->check_out,
                'nights' => $b->nights, 'price_per_night' => $b->price_per_night, 'subtotal' => $b->subtotal,
                'adults' => $b->adults ?: 1, 'children' => $b->children ?: 0, 'sort_order' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_people');
    }
};
