<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The departments (inventory locations) that use an item. No row = no department. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_item_department', function (Blueprint $table) {
            $table->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('inv_locations')->cascadeOnDelete();
            $table->primary(['item_id', 'location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_item_department');
    }
};
