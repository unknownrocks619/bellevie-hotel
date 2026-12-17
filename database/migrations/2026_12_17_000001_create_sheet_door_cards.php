<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Door cards (read-only check against BTLock, the hotel's key-card program).
 *   cs_door_devices  the reader program on the front-desk PC: one token each (kept hashed), when it last reported and how it is
 *   cs_doors         BTLock's doors, matched to a Daily Sheet room (automatically when the door name is a room number, or by hand)
 *   cs_door_cards    the cards BTLock says were issued: door, begin/end, status, issuer, disabler. The times are BTLock's own, on the hotel's
 *                    clock with no time zone, so they are kept exactly as received. No guest name, ID or any other personal detail is ever sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_door_devices', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->char('token_hash', 64)->unique();
            $t->string('token_hint', 8)->nullable();         // last characters of the token, to tell tokens apart; the token itself is never kept
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->string('last_ip', 45)->nullable();
            $t->string('last_state', 8)->nullable();         // ok | error
            $t->string('last_error', 300)->nullable();
            $t->string('agent_version', 20)->nullable();
            $t->string('computer', 60)->nullable();
            $t->string('engine', 12)->nullable();
            $t->unsignedInteger('door_count')->nullable();
            $t->unsignedInteger('card_count')->nullable();
            $t->timestamps();
        });

        Schema::create('cs_doors', function (Blueprint $t) {
            $t->id();
            $t->string('door_id', 40)->unique();             // BTLock's door id, e.g. 004002
            $t->string('door_name', 80)->nullable();         // BTLock's door name, e.g. 4002
            $t->foreignId('room_id')->nullable()->constrained('cs_rooms')->nullOnDelete();
            $t->string('mapped_by', 8)->nullable();          // auto | manual
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });

        Schema::create('cs_door_cards', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('card_no')->unique();     // BTLock's own number for the card (what its Card Information screen shows)
            $t->string('card_type', 8)->nullable();
            $t->string('door_id', 40)->nullable()->index();
            $t->dateTime('begin_at')->nullable();
            $t->dateTime('end_at')->nullable()->index();
            $t->dateTime('issued_at')->nullable();
            $t->dateTime('disabled_at')->nullable();
            $t->smallInteger('card_status')->nullable();
            $t->string('issuer_id', 60)->nullable();
            $t->string('disabler_id', 60)->nullable();
            $t->string('computer_name', 80)->nullable();
            $t->foreignId('device_id')->nullable()->constrained('cs_door_devices')->nullOnDelete();
            $t->timestamp('first_seen_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_door_cards');
        Schema::dropIfExists('cs_doors');
        Schema::dropIfExists('cs_door_devices');
    }
};
