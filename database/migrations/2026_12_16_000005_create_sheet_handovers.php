<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily Sheet → Hand over: one row per printed hand-over list (who, when, which building, totals and the printed rows as they were).
 * Nothing here is edited afterwards; it is the record behind "Past hand-overs" and the page a past hand-over opens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_handovers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();           // who printed it (a reference to users.id, no foreign key: the name below stays when the account is gone)
            $t->string('user_name', 160);
            $t->unsignedBigInteger('building_id')->nullable();       // the building filter; null = all buildings
            $t->string('building_label', 160);                       // "All buildings" or the building's name at that time
            $t->boolean('everything')->default(false);               // "Everything on the Daily Sheet" was ticked (also not arrived and left today)
            $t->unsignedSmallInteger('rooms')->default(0);           // occupied rooms printed (guests in the house)
            $t->unsignedSmallInteger('pax')->default(0);             // people in those rooms
            $t->unsignedSmallInteger('others')->default(0);          // rows printed that are not in the house (arriving, not arrived, left today)
            $t->unsignedSmallInteger('others_pax')->default(0);
            $t->json('rows');                                        // the printed rows: building, room, name, pax, date from, state
            $t->timestamps();
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_handovers');
    }
};
