<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New branded email layout (System → Email Design):
 * - Staff who could see Email Templates or Settings get "email_design.view" (editing stays super admin / granted by hand).
 * - The booking confirmation email now shows the stay details in a card under the message, so the
 *   default template text no longer lists them. Only templates still holding the original text are changed.
 */
return new class extends Migration
{
    private const OLD_BODY = "Dear [first_name] [last_name],\n\n"
        . "We are delighted to confirm your booking at Bellevie Hotel. Here are your booking details:\n\n"
        . "Booking Reference: [booking_reference]\n"
        . "Room: [room_name]\n"
        . "Date: [booking_date]\n"
        . "Total Guests: [total_guest]\n\n"
        . "We look forward to welcoming you and ensuring you have a comfortable and memorable stay.\n\n"
        . "If you have any questions before your arrival, please do not hesitate to contact us.\n\n"
        . "Warm regards,\n[user]\nBellevie Hotel";

    private const NEW_BODY = "Dear [first_name],\n\n"
        . "Thank you for choosing Bellevie Hotel. Your room is reserved and our team is preparing for your arrival. "
        . "Your booking details are below — please keep this email for your records.\n\n"
        . "If you have any questions before your arrival, simply reply to this email.\n\n"
        . "Warm regards,\n[user]\nBellevie Hotel";

    public function up(): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (array_intersect(['email_templates.view', 'settings.view'], $perms)) {
                $perms[] = 'email_design.view';
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode(array_values(array_unique($perms)))]);
            }
        });

        DB::table('email_templates')->where('key', 'booking_confirmation')
            ->get(['id', 'body'])
            ->filter(fn ($t) => str_replace("\r\n", "\n", trim($t->body)) === self::OLD_BODY)
            ->each(fn ($t) => DB::table('email_templates')->where('id', $t->id)->update(['body' => self::NEW_BODY, 'updated_at' => now()]));
    }

    public function down(): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = array_values(array_diff(json_decode($u->permissions, true) ?: [], ['email_design.view', 'email_design.edit']));
            DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
        });
        DB::table('email_templates')->where('key', 'booking_confirmation')->where('body', self::NEW_BODY)
            ->update(['body' => self::OLD_BODY, 'updated_at' => now()]);
    }
};
