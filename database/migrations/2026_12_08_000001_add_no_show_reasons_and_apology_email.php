<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * No-show: the reason picked from Settings → Bookings (no_show_reasons), when and by whom,
 * plus the "sorry we missed you" email template sent from the No-show dialog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('no_show_reason', 255)->nullable()->after('cancellation_reason');
            $table->timestamp('no_show_at')->nullable()->after('no_show_reason');
            $table->foreignId('no_show_by')->nullable()->after('no_show_at')->constrained('users')->nullOnDelete();
        });

        if (!DB::table('settings')->where('key', 'no_show_reasons')->exists()) {
            DB::table('settings')->insert([
                'key'   => 'no_show_reasons',
                'value' => json_encode([
                    'Guest did not arrive and could not be reached',
                    'Guest cancelled on the day of arrival',
                    'Travel plans changed (flight, visa or transport)',
                    'Guest booked somewhere else',
                    'Duplicate booking',
                ]),
                'group'      => 'bookings',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('email_templates')->updateOrInsert(['key' => 'booking_no_show'], [
            'name'    => 'Booking No-Show (Apology)',
            'subject' => 'We missed you, [first_name] — booking [booking_reference]',
            'body'    => "Dear [first_name] [last_name],\n\n"
                . "We were looking forward to welcoming you on [booking_date] for your stay in the [room_name], but we're sorry we didn't get to see you.\n\n"
                . "Booking Reference: [booking_reference]\n\n"
                . "We have now released the room. If something unexpected came up, we completely understand — and if there was anything we could have done better, we would truly like to hear it.\n\n"
                . "Whenever you are ready to plan a new stay, simply reply to this email and we will be glad to help with new dates.\n\n"
                . "Warm regards,\n[user]\n[hotel_name]",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('email_templates')->where('key', 'booking_no_show')->delete();
        DB::table('settings')->where('key', 'no_show_reasons')->delete();
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('no_show_by');
            $table->dropColumn(['no_show_reason', 'no_show_at']);
        });
    }
};
