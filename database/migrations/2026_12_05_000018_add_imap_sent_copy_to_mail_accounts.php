<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Save a copy in the Sent folder": after an email goes out over SMTP the app uploads it
 * to the mailbox's Sent folder over IMAP, as a desktop mail client would.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_accounts', function (Blueprint $table) {
            $table->boolean('save_to_sent')->default(false)->after('reply_to');
            $table->string('imap_host')->nullable()->after('save_to_sent');        // blank = SMTP host
            $table->unsignedSmallInteger('imap_port')->default(993)->after('imap_host');
            $table->string('imap_encryption', 10)->nullable()->default('ssl')->after('imap_port'); // ssl | tls (STARTTLS) | null
            $table->string('sent_folder')->nullable()->after('imap_encryption');   // blank = detect
            $table->timestamp('sent_copy_at')->nullable()->after('sent_folder');   // last copy saved
            $table->string('sent_copy_error', 500)->nullable()->after('sent_copy_at'); // last failure (cleared on success)
        });
    }

    public function down(): void
    {
        Schema::table('mail_accounts', fn (Blueprint $table) => $table->dropColumn([
            'save_to_sent', 'imap_host', 'imap_port', 'imap_encryption', 'sent_folder', 'sent_copy_at', 'sent_copy_error',
        ]));
    }
};
