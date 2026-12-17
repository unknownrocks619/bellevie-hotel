<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Door cards, master cards.
 *   cs_door_cards.inner_doors / common_doors  BTLock's own lists of the other doors a card opens (door ids as BTLock writes them, 60 characters at most)
 *   cs_door_cards.door_count                  how many of BTLock's known doors the card opens: its own door plus every known door id named in the two
 *                                             lists. 2 or more is one of the reasons a card is treated as a master card (see DoorCard::scopeMaster).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_door_cards', function (Blueprint $t) {
            $t->string('inner_doors', 60)->nullable()->after('door_id');
            $t->string('common_doors', 60)->nullable()->after('inner_doors');
            $t->unsignedSmallInteger('door_count')->default(1)->after('common_doors');
        });
    }

    public function down(): void
    {
        Schema::table('cs_door_cards', function (Blueprint $t) {
            $t->dropColumn(['inner_doors', 'common_doors', 'door_count']);
        });
    }
};
