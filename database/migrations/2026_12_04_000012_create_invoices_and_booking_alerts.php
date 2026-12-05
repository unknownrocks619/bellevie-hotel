<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Booking invoices (issued after check-out, they lock the booking), the super admin's "amount changes"
 * list, and invoice permissions (create ← bookings.edit, print ← bookings.view, delete ← bookings.delete).
 * Also recounts guest stays / spend, which could be counted twice before.
 */
return new class extends Migration
{
    private const MAP = ['bookings.edit' => 'bookings.invoice_create', 'bookings.view' => 'bookings.invoice_print', 'bookings.delete' => 'bookings.invoice_delete'];

    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            // Kept (with its snapshot) even if the booking row ever disappears.
            $t->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $t->string('number')->unique();
            $t->date('issue_date');
            $t->json('booking_snapshot');
            $t->json('items');
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('service_charge_rate', 5, 2)->default(0);
            $t->decimal('service_charge', 12, 2)->default(0);
            $t->decimal('tax_rate', 5, 2)->default(0);
            $t->decimal('tax', 12, 2)->default(0);
            $t->string('tax_label')->nullable();
            $t->decimal('total', 12, 2)->default(0);
            $t->text('notes')->nullable();
            $t->text('terms')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('booking_alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $t->string('booking_reference');
            $t->string('guest_name')->nullable();
            $t->string('event', 40);
            $t->json('changes')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable()->index();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            $add = [];
            foreach (self::MAP as $from => $to) {
                if (in_array($from, $perms, true)) {
                    $add[] = $to;
                }
            }
            if ($add) {
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode(array_values(array_unique([...$perms, ...$add])))]);
            }
        });

        DB::table('guests')->whereIn('id', DB::table('bookings')->whereNotNull('guest_id')->select('guest_id'))->orderBy('id')->each(function ($g) {
            $done = DB::table('bookings')->where('guest_id', $g->id)->where('status', 'checked_out')->get(['total_amount', 'completed_at', 'check_out']);
            DB::table('guests')->where('id', $g->id)->update([
                'total_stays'  => $done->count(),
                'total_spent'  => $done->sum('total_amount'),
                'last_stay_at' => $done->map(fn ($b) => $b->completed_at ?? $b->check_out)->max(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_alerts');
        Schema::dropIfExists('invoices');
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = array_values(array_diff(json_decode($u->permissions, true) ?: [], array_values(self::MAP)));
            DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
        });
    }
};
