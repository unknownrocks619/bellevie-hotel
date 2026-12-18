<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A lead can ask for several things at once (rooms, a conference hall, an event, catering, other): `leads.enquiry_types` holds the
 * ticked keys. `leads.enquiry_type` stays as the single "main" value older screens and reports read; the Lead model keeps it in
 * step on every save.
 *
 * Existing leads: `rooms_conference` becomes [rooms, conference]; every other value becomes a list of that one key.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->json('enquiry_types')->nullable()->after('enquiry_type');
        });

        DB::table('leads')->whereNotNull('enquiry_type')->orderBy('id')->chunkById(500, function ($leads) {
            foreach ($leads as $lead) {
                $types = $lead->enquiry_type === 'rooms_conference' ? ['rooms', 'conference'] : [$lead->enquiry_type];
                DB::table('leads')->where('id', $lead->id)->update(['enquiry_types' => json_encode($types)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('enquiry_types'));
    }
};
