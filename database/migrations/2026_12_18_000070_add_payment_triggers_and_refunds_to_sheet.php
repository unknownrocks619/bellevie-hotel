<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daily Sheet payment statuses get triggers, like the lead statuses: a trigger says what picking the status on a guest's row does
 * ("record_payment" opens the Record payment dialogue, "refund" opens the Refund dialogue). PAID carries record_payment; a new REFUND
 * status carries refund. A guest can also carry one payment status by hand (cs_stays.payment_status_id), which replaces the DUE / PAID the
 * sheet works out until the next payment.
 *
 * A refund is money paid back: it is stored as a negative payment allocated to the stay (so paid, due, the day close and the Google Sheet
 * all follow with no other change), plus a cs_refunds row (reason, proof, who) and cs_refund_sources rows saying which payments it came
 * out of, so a payment can never be refunded for more than it was.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cs_statuses', function (Blueprint $t) {
            $t->string('trigger_key', 20)->nullable()->after('color');   // record_payment | refund (payment statuses only)
        });
        Schema::table('cs_stays', function (Blueprint $t) {
            $t->unsignedBigInteger('payment_status_id')->nullable()->after('status_id');   // a payment status put on the guest by hand
        });

        Schema::create('cs_refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stay_id')->constrained('cs_stays')->cascadeOnDelete();
            $t->foreignId('payment_id')->constrained('cs_payments')->cascadeOnDelete();   // the negative payment that carries the money
            $t->decimal('amount', 12, 2);                                                 // always positive here
            $t->date('refunded_on');
            $t->string('reason', 500);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('stay_id');
        });
        Schema::create('cs_refund_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('refund_id')->constrained('cs_refunds')->cascadeOnDelete();
            $t->foreignId('payment_id')->constrained('cs_payments')->cascadeOnDelete();   // the payment the money came out of
            $t->decimal('amount', 12, 2);
            $t->index('payment_id');
        });

        $now = now();
        DB::table('cs_statuses')->where('kind', 'payment')->where('key', 'paid')->update(['trigger_key' => 'record_payment']);
        if (!DB::table('cs_statuses')->where('kind', 'payment')->where('key', 'refund')->exists()) {
            DB::table('cs_statuses')->insert([
                'kind' => 'payment', 'key' => 'refund', 'name' => 'REFUND', 'color' => '#7C3AED', 'trigger_key' => 'refund',
                'is_default' => 0, 'is_active' => 1, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_refund_sources');
        Schema::dropIfExists('cs_refunds');
        DB::table('cs_statuses')->where('kind', 'payment')->where('key', 'refund')->delete();
        Schema::table('cs_stays', fn (Blueprint $t) => $t->dropColumn('payment_status_id'));
        Schema::table('cs_statuses', fn (Blueprint $t) => $t->dropColumn('trigger_key'));
    }
};
