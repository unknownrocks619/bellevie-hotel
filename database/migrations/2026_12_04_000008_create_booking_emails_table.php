<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every email sent to a guest from a booking page (confirmation, thank-you & review), with the exact HTML sent. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 30);              // confirmation | thank_you
            $table->string('from_address')->nullable();
            $table->string('to_address');
            $table->string('cc')->nullable();
            $table->string('subject');
            $table->text('body');
            $table->longText('html');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_emails');
    }
};
