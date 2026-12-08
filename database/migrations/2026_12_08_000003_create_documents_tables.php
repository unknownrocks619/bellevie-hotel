<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM → Documents: PDFs one outside person signs (online with an emailed link + 6-digit code, or on paper).
 * documents → versions (only the latest is in use) → requests (each send) → one signature; email copies kept.
 * Files live in Cloudinary as private assets. See docs/superpowers/specs/2026-12-08-documents-esign-design.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->string('category', 120);
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->string('signer_name', 120)->nullable();
            $table->string('signer_company', 120)->nullable();
            $table->string('signer_title', 120)->nullable();
            $table->string('signer_email')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('original_filename')->nullable();
            $table->string('public_id');
            $table->unsignedInteger('bytes')->default(0);
            $table->string('sha256', 64);
            $table->json('page_sizes');
            $table->json('fields')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['document_id', 'version']);
        });

        Schema::create('document_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('version_id')->nullable()->constrained('document_versions')->nullOnDelete();
            $table->string('method', 20); // link | attachment
            $table->string('to_email');
            $table->foreignId('mail_account_id')->nullable()->constrained('mail_accounts')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->text('code')->nullable(); // encrypted
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
        });

        Schema::create('document_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('version_id')->nullable()->constrained('document_versions')->nullOnDelete();
            $table->foreignId('request_id')->nullable()->constrained('document_requests')->nullOnDelete();
            $table->string('method', 20); // online | returned | in_person
            $table->string('signer_name', 120);
            $table->string('signer_company', 120);
            $table->string('signer_title', 120);
            $table->date('signed_date');
            $table->string('signer_email')->nullable();
            $table->mediumText('signature_png')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('code_verified_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('signed_public_id')->nullable();
            $table->string('signed_resource_type', 10)->default('raw');
            $table->string('signed_format', 10)->default('pdf');
            $table->string('signed_sha256', 64)->nullable();
            $table->unsignedInteger('signed_bytes')->nullable();
            $table->string('source_sha256', 64)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('document_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignId('request_id')->nullable()->constrained('document_requests')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('from_address')->nullable();
            $table->string('from_name')->nullable();
            $table->string('to_address');
            $table->string('cc', 1000)->nullable();
            $table->string('subject');
            $table->text('body')->nullable();
            $table->longText('html')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_emails');
        Schema::dropIfExists('document_signatures');
        Schema::dropIfExists('document_requests');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
