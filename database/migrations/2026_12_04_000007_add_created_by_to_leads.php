<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** leads.created_by: the staff member who entered the lead in the admin (null = website / system). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('assigned_to')->constrained('users')->nullOnDelete();
        });

        // Existing admin-entered leads: the user on their first timeline entry ("Enquiry recorded …").
        DB::table('leads')->where('source', 'not like', 'website%')->orderBy('id')->each(function ($lead) {
            $userId = DB::table('lead_activities')->where('lead_id', $lead->id)->whereNotNull('user_id')->orderBy('id')->value('user_id');
            if ($userId && DB::table('users')->where('id', $userId)->exists()) {
                DB::table('leads')->where('id', $lead->id)->update(['created_by' => $userId]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
