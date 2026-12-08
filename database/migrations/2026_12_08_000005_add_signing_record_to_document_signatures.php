<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The signing record is kept as its own private file (super admin only), not inside the signed copy. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('document_signatures', function (Blueprint $t) {
            $t->string('record_public_id')->nullable()->after('signed_bytes');
            $t->string('record_sha256', 64)->nullable()->after('record_public_id');
        });
    }

    public function down(): void
    {
        Schema::table('document_signatures', function (Blueprint $t) {
            $t->dropColumn(['record_public_id', 'record_sha256']);
        });
    }
};
