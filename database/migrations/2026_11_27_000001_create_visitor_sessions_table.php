<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitor_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('session_key')->unique()->comment('Value of the blv_sid cookie');
            $table->uuid('visitor_key')->index()->comment('Value of the long-lived blv_vid cookie');
            $table->boolean('is_new_visitor')->default(true);

            // Acquisition
            $table->string('source', 30)->default('direct')->comment('direct|organic|social|referral|campaign|email|paid');
            $table->text('referrer')->nullable();
            $table->string('referrer_host')->nullable()->index();
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable()->index();
            $table->string('utm_term')->nullable();
            $table->string('utm_content')->nullable();

            // Navigation
            $table->string('landing_page', 500)->nullable();
            $table->string('exit_page', 500)->nullable();
            $table->unsignedInteger('page_views')->default(0);

            // Client
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('device_type', 20)->nullable()->comment('desktop|mobile|tablet');
            $table->string('browser', 50)->nullable();
            $table->string('os', 50)->nullable();
            $table->string('language', 20)->nullable();

            // Conversions
            $table->foreignId('lead_id')->nullable()->index();
            $table->foreignId('booking_id')->nullable()->index();

            $table->timestamp('started_at')->useCurrent()->index();
            $table->timestamp('last_activity_at')->useCurrent()->index();
            $table->timestamps();

            $table->index('source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_sessions');
    }
};
