<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Generic per-user settings: one row per user + area (e.g. "leads.index") + key (e.g. "filters").
        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('area', 120);
            $table->string('key', 60)->default('filters');
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'area', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_preferences');
    }
};
