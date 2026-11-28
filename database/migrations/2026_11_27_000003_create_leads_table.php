<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();

            // Contact person
            $table->string('contact_name');
            $table->string('position')->nullable();
            $table->string('organization')->nullable();
            $table->string('organization_type', 30)->nullable()->comment('government|ngo|ingo|corporate|embassy|travel_agent|individual|other');
            $table->string('phone')->nullable();
            $table->string('alt_phone')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('address')->nullable();

            // Enquiry type & source
            $table->string('enquiry_type', 30)->default('rooms')->comment('rooms|conference|rooms_conference|event|restaurant|other');
            $table->string('source', 30)->default('walk_in');
            $table->foreignId('visitor_session_id')->nullable()->index();

            // Stay
            $table->date('check_in')->nullable();
            $table->date('check_out')->nullable();
            $table->unsignedInteger('adults')->nullable();
            $table->unsignedInteger('children')->nullable();

            // Conference
            $table->boolean('needs_conference')->default(false);
            $table->unsignedInteger('conference_pax')->nullable();
            $table->unsignedInteger('conference_days')->nullable();
            $table->date('conference_start_date')->nullable();
            $table->time('conference_start_time')->nullable();
            $table->time('conference_end_time')->nullable();
            $table->string('seating_arrangement', 30)->nullable();
            $table->text('conference_equipment')->nullable();

            // Commercial
            $table->text('special_requirements')->nullable();
            $table->string('payment_mode', 30)->nullable();
            $table->boolean('tax_exempt')->default(false);
            $table->string('tax_exempt_document')->nullable();
            $table->boolean('tax_document_received')->default(false);
            $table->decimal('estimated_value', 12, 2)->default(0);

            // Pipeline
            $table->string('status', 20)->default('new')->index()->comment('new|contacted|quoted|negotiation|won|lost');
            $table->string('priority', 10)->default('warm')->comment('hot|warm|cold');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('expected_decision_date')->nullable()->index();
            $table->timestamp('next_follow_up_at')->nullable()->index();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('lost_reason')->nullable();
            $table->foreignId('guest_id')->nullable()->constrained('guests')->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->timestamp('reminder_sent_at')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
