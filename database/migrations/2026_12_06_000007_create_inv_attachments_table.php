<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supplier bills / receipts attached to stock entries (goods received, direct purchases, returns).
 * The files are private Cloudinary assets: only the public id is kept, and every view goes
 * through a short-lived signed download link (ReceiptStore::signedUrl).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_id')->constrained('inv_documents')->cascadeOnDelete();
            $t->string('public_id');
            $t->string('resource_type', 10)->default('image');
            $t->string('format', 10)->nullable();
            $t->string('original_name');
            $t->unsignedInteger('bytes')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_attachments');
    }
};
