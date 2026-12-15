<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - cs_stays.guest_id: the CRM guest (email, phone, requests) behind a Daily Sheet stay.
 * - cs_stay_moves: every time a guest is moved to another room during a stay, with the reason (the stay continues, only the room changes).
 * Room moves are their own permission (sheet.move); staff who could edit a stay, and so change its room before, keep it.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cs_stays', function (Blueprint $table) {
            $table->foreignId('guest_id')->nullable()->after('company_id')->constrained('guests')->nullOnDelete();
        });

        Schema::create('cs_stay_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stay_id')->constrained('cs_stays')->cascadeOnDelete();
            $table->unsignedBigInteger('from_room_id')->index();
            $table->unsignedBigInteger('to_room_id')->index();
            $table->string('from_label', 160);   // "BV1 · Floor 1 · Room 1", kept as written so the audit never changes
            $table->string('to_label', 160);
            $table->date('moved_on');
            $table->string('reason', 255);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (in_array('sheet.edit', $perms, true) && !in_array('sheet.move', $perms, true)) {
                $perms[] = 'sheet.move';
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode(array_values($perms))]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_stay_moves');
        Schema::table('cs_stays', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guest_id');
        });
    }
};
