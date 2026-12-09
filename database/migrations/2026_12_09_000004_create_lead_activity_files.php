<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Files attached to an entry of a lead's activity log (private Cloudinary assets, opened through a signed link). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_activity_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_activity_id')->constrained('lead_activities')->cascadeOnDelete();
            $t->string('name');
            $t->string('public_id');
            $t->string('resource_type', 20)->default('image');
            $t->string('format', 20)->nullable();
            $t->unsignedBigInteger('bytes')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_activity_files');
    }
};
