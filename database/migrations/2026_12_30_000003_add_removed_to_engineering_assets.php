<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A piece whose stock left Engineering (return, wastage, transfer back) is set aside under the entry that took it,
 * not deleted: reversing that entry brings it back with its serial number and warranty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eng_assets', function (Blueprint $t) {
            $t->foreignId('removed_document_id')->nullable()->after('document_id')->constrained('inv_documents')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('eng_assets', fn (Blueprint $t) => $t->dropConstrainedForeignId('removed_document_id'));
    }
};
