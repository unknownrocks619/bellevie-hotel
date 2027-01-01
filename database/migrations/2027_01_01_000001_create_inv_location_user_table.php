<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The departments (inventory locations) a staff member belongs to. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_location_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('inv_locations')->cascadeOnDelete();
            $table->primary(['user_id', 'location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_location_user');
    }
};
