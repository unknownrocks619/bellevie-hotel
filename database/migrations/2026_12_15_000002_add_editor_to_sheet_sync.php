<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Google Sheet sync: who last edited the sheet (name Google gives for the file) when a run changed things. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cs_sync_runs', function (Blueprint $t) {
            $t->string('editor_name', 120)->nullable()->after('message');
            $t->timestamp('edited_at')->nullable()->after('editor_name');
        });
        Schema::table('cs_sync_changes', fn (Blueprint $t) => $t->string('editor_name', 120)->nullable()->after('message'));
        Schema::table('cs_sync_warnings', function (Blueprint $t) {
            $t->string('editor_name', 120)->nullable()->after('message');
            $t->timestamp('edited_at')->nullable()->after('editor_name');
        });
    }

    public function down(): void
    {
        Schema::table('cs_sync_runs', fn (Blueprint $t) => $t->dropColumn(['editor_name', 'edited_at']));
        Schema::table('cs_sync_changes', fn (Blueprint $t) => $t->dropColumn('editor_name'));
        Schema::table('cs_sync_warnings', fn (Blueprint $t) => $t->dropColumn(['editor_name', 'edited_at']));
    }
};
