<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Door cards, the safety gate and the card history.
 *   cs_door_devices.started_at/started_by  "Start integration": until a person presses it the server refuses every snapshot of that reader
 *   cs_doors.confirmed_at/confirmed_by     a door is only bound to a room once a person has checked it (a match by name is just a suggestion)
 *   cs_door_card_events                    what the reader saw happen to a card: issued, re-issued, extended, shortened, moved to another door,
 *                                          disabled, switched back on. BTLock keeps no log of these, so history starts when the reader starts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_door_devices', function (Blueprint $t) {
            $t->timestamp('started_at')->nullable()->after('revoked_at');
            $t->foreignId('started_by')->nullable()->after('started_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('cs_doors', function (Blueprint $t) {
            $t->timestamp('confirmed_at')->nullable()->after('mapped_by');
            $t->foreignId('confirmed_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('cs_door_card_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('card_no')->index();
            $t->string('door_id', 40)->nullable()->index();       // the door the card belongs to after the event
            $t->string('from_door_id', 40)->nullable()->index();  // for "moved": the door it used to open
            $t->string('kind', 16);                                // issued | reissued | extended | shortened | start_changed | moved | disabled | enabled
            $t->string('actor', 60)->nullable();                   // BTLock login that issued / disabled it, when BTLock says
            $t->dateTime('happened_at')->nullable();               // BTLock's own time (hotel clock, no zone), when BTLock gives one
            $t->timestamp('seen_at');                              // when the reader first told us
            $t->string('from_value', 40)->nullable();              // for extended / shortened / start_changed: the old time
            $t->string('to_value', 40)->nullable();                //                                           the new time
            $t->timestamps();
            $t->index(['card_no', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_door_card_events');
        Schema::table('cs_doors', function (Blueprint $t) {
            $t->dropConstrainedForeignId('confirmed_by');
            $t->dropColumn('confirmed_at');
        });
        Schema::table('cs_door_devices', function (Blueprint $t) {
            $t->dropConstrainedForeignId('started_by');
            $t->dropColumn('started_at');
        });
    }
};
