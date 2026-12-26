<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A supplier merged into another stays as a hidden row, so its old name still leads to the one that was kept. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('inv_suppliers', function (Blueprint $t) {
            $t->foreignId('merged_into_id')->nullable()->constrained('inv_suppliers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inv_suppliers', fn (Blueprint $t) => $t->dropConstrainedForeignId('merged_into_id'));
    }
};
