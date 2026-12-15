<?php

use App\Support\PersonName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One standard for names (see App\Support\PersonName):
 * - guests.initials and cs_stays.guest_initials (Mr, Mrs, Dr…) are their own column; names are "Title Case".
 * - cs_stays.guest_id is a plain reference to guests.id (unsigned, nullable, no foreign key).
 * - existing rows are corrected: "Mr. NWANZIA MOSES WAMBUA" becomes initials "Mr" + name "Nwanzia Moses Wambua".
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cs_stays', function (Blueprint $table) {
            $table->dropForeign(['guest_id']);
        });
        Schema::table('cs_stays', function (Blueprint $table) {
            $table->unsignedBigInteger('guest_id')->nullable()->change();
            $table->string('guest_initials', 20)->nullable()->after('guest_id');
        });
        Schema::table('guests', function (Blueprint $table) {
            $table->string('initials', 20)->nullable()->after('id');
        });

        // stays: split the initials off the name
        DB::table('cs_stays')->orderBy('id')->each(function ($s) {
            $p = PersonName::parse($s->guest_name);
            DB::table('cs_stays')->where('id', $s->id)->update(['guest_initials' => $p['initials'] ?: null, 'guest_name' => mb_substr($p['name'], 0, 160)]);
        });

        // guests: initials out of the first name, both names in Title Case
        DB::table('guests')->orderBy('id')->each(function ($g) {
            $first = PersonName::parse($g->first_name);
            DB::table('guests')->where('id', $g->id)->update([
                'initials'   => $first['initials'] ?: null,
                'first_name' => mb_substr($first['name'] !== '' ? $first['name'] : PersonName::titleCase($g->first_name), 0, 255),
                'last_name'  => mb_substr(PersonName::titleCase($g->last_name), 0, 255),
            ]);
        });

        // sheet guests lost their title when they were created: take it from their stays
        DB::table('cs_stays')->whereNotNull('guest_id')->whereNotNull('guest_initials')->orderBy('id')->each(function ($s) {
            DB::table('guests')->where('id', $s->guest_id)->whereNull('initials')->update(['initials' => $s->guest_initials]);
        });
    }

    public function down(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->dropColumn('initials');
        });
        Schema::table('cs_stays', function (Blueprint $table) {
            $table->dropColumn('guest_initials');
        });
    }
};
