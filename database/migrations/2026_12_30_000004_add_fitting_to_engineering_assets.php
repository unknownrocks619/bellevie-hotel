<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * So that a fitting recorded by mistake can be undone: the `fitted` entry that took a piece out of stock, and the last line
 * of the piece's own history that belongs to the fitting (anything after it is a life of its own).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eng_assets', function (Blueprint $t) {
            $t->foreignId('fitted_document_id')->nullable()->after('removed_document_id')->constrained('inv_documents')->nullOnDelete();
            $t->unsignedBigInteger('fitted_after_job_id')->nullable()->after('fitted_document_id');
        });
    }

    public function down(): void
    {
        Schema::table('eng_assets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('fitted_document_id');
            $t->dropColumn('fitted_after_job_id');
        });
    }
};
