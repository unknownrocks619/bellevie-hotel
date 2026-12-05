<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Website bookings were saved with negative nights and amounts (Carbon 3's diffInDays is signed and the
 * booking form measured check-out → check-in). Recalculate them from the stay dates; the tax keeps the rate
 * that was charged. Bookings with correct values are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('bookings')
            ->where(fn ($q) => $q->where('nights', '<', 0)->orWhere('subtotal', '<', 0)->orWhere('total_amount', '<', 0))
            ->orderBy('id')
            ->each(function ($b) {
                $nights = (int) Carbon::parse($b->check_in)->diffInDays(Carbon::parse($b->check_out));
                $subtotal = round($nights * (float) $b->price_per_night, 2);
                $rate = (float) $b->subtotal != 0.0 ? abs((float) $b->tax_amount / (float) $b->subtotal) : 0;
                $tax = round($subtotal * $rate, 2);
                $discount = abs((float) $b->discount_amount);

                DB::table('bookings')->where('id', $b->id)->update([
                    'nights'          => $nights,
                    'subtotal'        => $subtotal,
                    'tax_amount'      => $tax,
                    'discount_amount' => $discount,
                    'total_amount'    => round($subtotal + $tax - $discount, 2),
                ]);
            });
    }

    public function down(): void
    {
        // Data repair only; the old negative values are not restored.
    }
};
