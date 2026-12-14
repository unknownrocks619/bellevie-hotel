<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Remembers every row the Client Sheet seeder created, so "remove seeded data only" never touches anything staff entered. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('cs_seed_log', function (Blueprint $t) {
            $t->id();
            $t->string('batch', 40);
            $t->string('model', 20);   // building | floor | room | stay | charge | payment | allocation | facture | company
            $t->unsignedBigInteger('row_id');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['model', 'row_id']);
            $t->index('batch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_seed_log');
    }
};
