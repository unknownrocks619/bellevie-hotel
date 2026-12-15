<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Username-only staff accounts: a 6-digit code instead of an authenticator app, and per-browser device approval. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('username', 30)->nullable()->unique()->after('email');
            $table->string('login_type', 10)->default('email')->after('username');   // email | username
            $table->text('login_code')->nullable()->after('login_type');               // encrypted 6 digits (username accounts)
            $table->timestamp('login_code_set_at')->nullable()->after('login_code');
            $table->timestamp('blocked_at')->nullable()->after('login_code_set_at');   // set when a device request is rejected
            $table->string('blocked_reason')->nullable()->after('blocked_at');
            $table->unsignedBigInteger('blocked_by')->nullable()->after('blocked_reason');
        });

        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('device_hash', 64);                          // sha256 of the blv_dev cookie value
            $table->string('label', 100)->nullable();                 // typed by the super admin when approving
            $table->string('status', 10)->default('pending');         // pending | approved | rejected | revoked
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('expires_at')->nullable();              // pending requests only
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->unsignedInteger('requests')->default(1);
            $table->json('info')->nullable();                         // what the browser and the server could tell us
            $table->timestamps();
            $table->unique(['user_id', 'device_hash']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_devices');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'login_type', 'login_code', 'login_code_set_at', 'blocked_at', 'blocked_reason', 'blocked_by']);
        });
    }
};
