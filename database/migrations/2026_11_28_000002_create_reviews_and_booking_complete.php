<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('review_token', 40)->nullable()->unique()->after('cancellation_token');
            $table->timestamp('completed_at')->nullable()->after('cancelled_at');
            $table->timestamp('thank_you_sent_at')->nullable()->after('completed_at');
        });

        // Every existing booking gets a review link straight away.
        DB::table('bookings')->whereNull('review_token')->orderBy('id')->each(function ($b) {
            DB::table('bookings')->where('id', $b->id)->update(['review_token' => Str::random(40)]);
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->nullable()->unique()->constrained('bookings')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('guest_id')->nullable()->constrained('guests')->nullOnDelete();
            $table->string('guest_name');
            $table->string('guest_email')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->string('title')->nullable();
            $table->text('comment')->nullable();
            $table->string('status', 20)->default('pending')->index()->comment('pending|approved|hidden');
            $table->string('via', 20)->nullable()->comment('email|qr|desk|link');
            $table->timestamps();
        });

        DB::table('email_templates')->updateOrInsert(['key' => 'booking_complete'], [
            'name'       => 'Booking Complete (Thank You & Review)',
            'subject'    => 'Thank you for staying with us, [first_name]!',
            'body'       => "Dear [first_name] [last_name],\n\n"
                . "Thank you for choosing Bellevie Hotel. We hope you enjoyed your stay in the [room_name] and that everything was just as you hoped.\n\n"
                . "Booking Reference: [booking_reference]\n"
                . "Stay: [booking_date]\n\n"
                . "Your opinion means a lot to us. Could you spare a minute to rate your stay? It helps us improve and helps other guests choose with confidence.\n\n"
                . "[review_button]\n\n"
                . "Or scan this code with your phone:\n\n"
                . "[review_qr]\n\n"
                . "We would love to welcome you back soon.\n\n"
                . "Warm regards,\n[user]\nBellevie Hotel",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('email_templates')->where('key', 'booking_complete')->delete();
        Schema::dropIfExists('reviews');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['review_token']);
            $table->dropColumn(['review_token', 'completed_at', 'thank_you_sent_at']);
        });
    }
};
