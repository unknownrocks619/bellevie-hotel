<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->timestamp('spam_at')->nullable()->index()->after('closed_at');
            $table->string('spam_reason', 500)->nullable()->after('spam_at');
            $table->unsignedBigInteger('spam_by')->nullable()->after('spam_reason'); // null = detected automatically
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['spam_at', 'spam_reason', 'spam_by']);
        });
    }
};
