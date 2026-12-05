<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multiple SMTP accounts (Settings → Email / SMTP), the account each staff member sends from,
 * and a log of emails sent to leads from the lead page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('host');
            $table->unsignedSmallInteger('port')->default(587);
            $table->string('encryption', 10)->nullable(); // tls | ssl | null
            $table->string('username')->nullable();
            $table->text('password')->nullable();         // encrypted
            $table->string('from_address');
            $table->string('from_name')->nullable();
            $table->string('reply_to')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('mail_account_id')->nullable()->after('permissions')->constrained('mail_accounts')->nullOnDelete();
        });

        Schema::create('lead_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('mail_account_id')->nullable()->constrained('mail_accounts')->nullOnDelete();
            $table->foreignId('lead_activity_id')->nullable()->constrained('lead_activities')->nullOnDelete();
            $table->foreignId('reply_to_activity_id')->nullable()->constrained('lead_activities')->nullOnDelete();
            $table->string('from_address');
            $table->string('from_name')->nullable();
            $table->string('to_address');
            $table->string('cc')->nullable();
            $table->string('subject');
            $table->text('body');
            $table->longText('html');
            $table->timestamps();
        });

        // Existing single SMTP configuration becomes the default account.
        $s = DB::table('settings')->whereIn('key', ['mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_from_name', 'mail_from_address', 'hotel_email', 'hotel_name'])->pluck('value', 'key');
        if (!empty($s['mail_host'])) {
            DB::table('mail_accounts')->insert([
                'name'         => 'Main',
                'host'         => $s['mail_host'],
                'port'         => (int) ($s['mail_port'] ?? 587) ?: 587,
                'encryption'   => ((int) ($s['mail_port'] ?? 587)) === 465 ? 'ssl' : 'tls',
                'username'     => $s['mail_username'] ?? null,
                'password'     => !empty($s['mail_password']) ? Crypt::encryptString($s['mail_password']) : null,
                'from_address' => $s['mail_from_address'] ?? $s['hotel_email'] ?? 'info@example.com',
                'from_name'    => $s['mail_from_name'] ?? $s['hotel_name'] ?? null,
                'is_default'   => true,
                'is_active'    => true,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }

        // Starter templates for replying to leads (editable under Email Templates).
        $templates = [
            'lead_reply' => [
                'name'    => 'Lead: Reply to enquiry',
                'subject' => 'Your enquiry at [hotel_name] — [lead_reference]',
                'body'    => "Dear [first_name],\n\nThank you for contacting [hotel_name].\n\n\n\nPlease let us know if you have any questions.\n\nKind regards,\n[user]",
            ],
            'lead_follow_up' => [
                'name'    => 'Lead: Follow-up on quote',
                'subject' => 'Following up on your enquiry — [lead_reference]',
                'body'    => "Dear [first_name],\n\nI hope you are well. I wanted to follow up on our proposal for [stay_dates].\n\nWe would be happy to hold the rooms for you or adjust the arrangement to suit your needs. Could you let us know how you would like to proceed?\n\nKind regards,\n[user]",
            ],
        ];
        foreach ($templates as $key => $t) {
            if (!DB::table('email_templates')->where('key', $key)->exists()) {
                DB::table('email_templates')->insert($t + ['key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_emails');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mail_account_id');
        });
        Schema::dropIfExists('mail_accounts');
        DB::table('email_templates')->whereIn('key', ['lead_reply', 'lead_follow_up'])->delete();
    }
};
