<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Day Close (night audit) of the Client Sheet: a snapshot per business day, its guest lines and a revision trail. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('cs_day_closes', function (Blueprint $t) {
            $t->id();
            $t->date('business_date')->unique();
            $t->string('status', 12)->default('closed');   // closed | reopened
            $t->string('method', 12)->default('auto');     // auto | catchup | manual
            $t->unsignedInteger('revision')->default(1);
            $t->timestamp('closed_at')->nullable();
            $t->unsignedBigInteger('closed_by')->nullable();   // null = closed by the system
            $t->timestamp('reopened_at')->nullable();
            $t->unsignedBigInteger('reopened_by')->nullable();
            $t->string('reopen_reason', 255)->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->text('note')->nullable();
            foreach (['rooms_total', 'rooms_occupied', 'rooms_empty', 'rooms_blocked', 'pax', 'arrivals', 'departures', 'no_shows', 'overdue'] as $c) {
                $t->unsignedInteger($c)->default(0);
            }
            foreach (['room_revenue', 'resto', 'laundry', 'other', 'billed', 'collected', 'opening_due', 'closing_due', 'expected_closing', 'difference', 'outstanding', 'credit'] as $c) {
                $t->decimal($c, 14, 2)->default(0);
            }
            $t->string('opening_source', 8)->default('frozen');   // frozen (previous close) | live (no previous close)
            $t->unsignedSmallInteger('issues')->default(0);       // checks that are a warning or worse
            $t->json('payments_by_method')->nullable();
            $t->json('by_building')->nullable();
            $t->json('checks')->nullable();
            $t->json('earlier_changes')->nullable();
            $t->json('sync')->nullable();
            $t->timestamps();
        });

        Schema::create('cs_day_close_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('close_id')->index();
            $t->unsignedBigInteger('stay_id')->nullable()->index();
            $t->unsignedBigInteger('room_id')->nullable();
            $t->unsignedBigInteger('building_id')->nullable();
            $t->string('room_label', 80)->nullable();
            $t->string('guest_name', 160)->nullable();
            $t->string('company_name', 160)->nullable();
            $t->string('state', 12)->default('continue');   // checkin | continue | departing | overdue | checkout | left | noshow
            $t->unsignedSmallInteger('pax')->default(0);
            $t->unsignedSmallInteger('days')->default(0);
            foreach (['rate', 'room', 'resto', 'laundry', 'other', 'total', 'paid', 'due', 'day_billed', 'day_paid'] as $c) {
                $t->decimal($c, 14, 2)->default(0);
            }
        });

        Schema::create('cs_day_close_revisions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('close_id')->index();
            $t->unsignedInteger('revision')->default(1);
            $t->string('action', 16);   // closed | retaken | reopened | reviewed | note
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name', 120)->nullable();
            $t->string('reason', 255)->nullable();
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['cs_day_close_revisions', 'cs_day_close_lines', 'cs_day_closes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
