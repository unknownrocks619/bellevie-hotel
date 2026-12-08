<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Email templates for CRM → Documents (editable under Email Templates). */
return new class extends Migration
{
    private const TEMPLATES = [
        'document_sign_request' => [
            'name'    => 'Document: Signing link',
            'subject' => 'Please sign: [document_title]',
            'body'    => "Dear [signer_name],\n\nPlease review and sign [document_title] online. It only takes a few minutes.\n\n[sign_button]\n\nFor your security the page opens with a 6-digit code, which we are sending you in a separate email. This link works until [link_expiry_date].\n\nKind regards,\n[user]\n[hotel_name]",
        ],
        'document_sign_code' => [
            'name'    => 'Document: Signing code',
            'subject' => 'Your code to sign [document_title]',
            'body'    => "Dear [signer_name],\n\nHere is the code to open [document_title] for signing:\n\n[sign_code]\n\nEnter it on the page that opens from the link in our other email. Please don't share this code with anyone.\n\n[hotel_name]",
        ],
        'document_attachment' => [
            'name'    => 'Document: PDF to sign (attachment)',
            'subject' => '[document_title] for your signature',
            'body'    => "Dear [signer_name],\n\nPlease find [document_title] attached.\n\nPlease print it, sign it and send us a scanned copy by replying to this email, or bring the signed copy to the hotel.\n\nKind regards,\n[user]\n[hotel_name]",
        ],
        'document_signed' => [
            'name'    => 'Document: Signed copy',
            'subject' => 'Signed: [document_title]',
            'body'    => "Dear [signer_name],\n\nThank you for signing [document_title]. Your signed copy is attached for your records.\n\nKind regards,\n[hotel_name]",
        ],
    ];

    public function up(): void
    {
        foreach (self::TEMPLATES as $key => $t) {
            if (!DB::table('email_templates')->where('key', $key)->exists()) {
                DB::table('email_templates')->insert($t + ['key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('email_templates')->whereIn('key', array_keys(self::TEMPLATES))->delete();
    }
};
