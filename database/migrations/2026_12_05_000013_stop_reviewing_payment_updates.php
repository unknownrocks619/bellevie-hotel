<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Payment status / method changes no longer need the super admin's review: clear the open ones. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('booking_alerts')->where('event', 'payment')->whereNull('reviewed_at')->update(['reviewed_at' => now()]);
    }

    public function down(): void
    {
    }
};
