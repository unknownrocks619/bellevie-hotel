<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stage 2 of the client lifecycle, "Service proposal submitted": one row per time a commercial proposal was handed to the client,
 * by email (recipients, status Sent / Opened / Awaiting feedback) or physically (courier, receiver, signed proof of receipt).
 * `lead_proposal_files` holds the attachments of an email and the proof of receipt of a delivery (private Cloudinary assets).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('lead_proposals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 10);                                            // email | physical
            $t->foreignId('proforma_id')->nullable()->constrained('proformas')->nullOnDelete();
            $t->string('reference', 60)->nullable();                              // proforma number, kept as text
            $t->foreignId('rate_type_id')->nullable()->constrained('rate_types')->nullOnDelete();
            $t->string('rate_type_name', 120)->nullable();                        // label of the rate offered, kept as text
            $t->dateTime('occurred_at');                                          // email: sent on · physical: dropped off at
            $t->date('valid_until')->nullable();
            $t->json('rooms')->nullable();                                        // room categories offered
            $t->json('services')->nullable();                                     // services included
            $t->json('recipients')->nullable();                                   // email: [{name, title, email}]
            $t->string('status', 10)->nullable();                                 // email: sent | opened | awaiting
            $t->dateTime('status_at')->nullable();
            $t->string('delivered_by', 150)->nullable();                          // physical
            $t->string('receiver_name', 150)->nullable();
            $t->string('receiver_title', 150)->nullable();
            $t->text('summary')->nullable();                                      // rates, options and terms handed over
            $t->foreignId('lead_email_id')->nullable()->constrained('lead_emails')->nullOnDelete(); // recorded by itself from an email sent on the lead
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['lead_id', 'channel']);
        });

        Schema::create('lead_proposal_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_proposal_id')->constrained('lead_proposals')->cascadeOnDelete();
            $t->string('kind', 12)->default('attachment');                        // attachment | proof
            $t->string('name');
            $t->string('public_id');
            $t->string('resource_type', 20)->default('image');
            $t->string('format', 20)->nullable();
            $t->unsignedBigInteger('bytes')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // New progress step "A proposal is submitted": moves the lead where "A proforma is issued" does, until Settings → Statuses says otherwise.
        $issued = DB::table('lead_status_triggers')->where(['type' => 'progress', 'event' => 'proforma_issued'])->first();
        if ($issued && !DB::table('lead_status_triggers')->where(['type' => 'progress', 'event' => 'proposal_submitted'])->exists()) {
            DB::table('lead_status_triggers')->insert([
                'lead_status_id' => $issued->lead_status_id, 'type' => 'progress', 'event' => 'proposal_submitted',
                'from_keys' => $issued->from_keys, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('lead_status_triggers')->where(['type' => 'progress', 'event' => 'proposal_submitted'])->delete();
        Schema::dropIfExists('lead_proposal_files');
        Schema::dropIfExists('lead_proposals');
    }
};
