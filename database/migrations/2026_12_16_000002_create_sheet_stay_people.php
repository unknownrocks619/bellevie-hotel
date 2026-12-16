<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The other people sharing a room on the Daily Sheet; the main guest stays on cs_stays. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_stay_people', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stay_id')->constrained('cs_stays')->cascadeOnDelete();
            $t->unsignedBigInteger('guest_id')->nullable();   // a reference to guests.id, no foreign key (as on cs_stays)
            $t->string('initials', 20)->nullable();
            $t->string('name', 160);
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_stay_people');
    }
};
