<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lead statuses move from constants in App\Models\Lead into the database (Settings → Statuses → Lead status).
 *
 *  - lead_statuses: key (never changes: leads.status keeps pointing at it), name, colour, tint, order, chance of winning.
 *  - lead_status_triggers: which step of a lead's life moves it into a status on its own ("Progress movement").
 *
 * The six statuses that were hard coded are seeded with the exact values they had (colours = Lead::STAGE_STYLES), and their
 * four automatic moves are seeded as triggers, so existing leads keep their status and nothing changes until it is edited.
 * leads.status keeps its string keys, so no lead row is rewritten; a foreign key now guards it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();                // the value stored in leads.status; set once, never edited
            $table->string('name', 40);
            $table->string('color', 7);                         // the colour the admin picks (dot, text)
            $table->string('tint', 7);                          // soft background of the pill, worked out from the colour
            $table->string('description', 160)->nullable();     // one line shown in the "Change status to" menu
            $table->string('icon', 40)->default('bi-circle');
            $table->unsignedTinyInteger('probability')->default(0); // chance of winning %, drives the weighted pipeline value
            $table->boolean('optional')->default(false);        // progress bar shows it only once a lead has been through it
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('lead_status_triggers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_status_id')->constrained('lead_statuses')->cascadeOnDelete();
            $table->string('type', 30)->default('progress');    // kind of trigger; only "progress" (Progress movement) exists for now
            $table->string('event', 40);                        // the step that fires it (App\Models\LeadStatusTrigger::TYPES)
            $table->json('from_keys')->nullable();              // only leads at one of these statuses move; null = any open status
            $table->timestamps();
            $table->unique(['lead_status_id', 'type', 'event']);
        });

        $now = now();
        $seed = [
            // key, name, colour, tint, description, icon, chance %, optional
            ['new',         'New',           '#2563EB', '#EFF4FF', 'Enquiry received, nobody has replied yet', 'bi-inbox',           10, false],
            ['contacted',   'Contacted',     '#7C3AED', '#F4EFFE', 'You have spoken to them',                  'bi-telephone',        25, false],
            ['quoted',      'Proforma Sent', '#8A6D12', '#FBF6E6', 'A proforma has been sent',                 'bi-receipt',          50, false],
            ['negotiation', 'Negotiation',   '#B45309', '#FEF5E7', 'They asked for changes',                   'bi-chat-left-dots',   75, true],
            ['won',         'Confirmed',     '#15803D', '#ECFDF3', 'The deal is agreed',                       'bi-check2-circle',   100, false],
            ['lost',        'Lost',          '#4B5563', '#F3F4F6', "It isn't going ahead",                     'bi-x-circle',          0, false],
        ];
        foreach ($seed as $i => [$key, $name, $color, $tint, $description, $icon, $probability, $optional]) {
            DB::table('lead_statuses')->insert([
                'key' => $key, 'name' => $name, 'color' => $color, 'tint' => $tint, 'description' => $description, 'icon' => $icon,
                'probability' => $probability, 'optional' => $optional, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // A status value in leads that is not one of the six (none is expected) gets a row of its own, so no lead loses its status.
        $order = count($seed);
        foreach (DB::table('leads')->whereNotIn('status', array_column($seed, 0))->distinct()->pluck('status') as $odd) {
            DB::table('lead_statuses')->insert([
                'key' => mb_substr((string) $odd, 0, 20), 'name' => mb_substr(ucfirst((string) $odd), 0, 40), 'color' => '#4B5563', 'tint' => '#F3F4F6',
                'icon' => 'bi-circle', 'probability' => 0, 'sort_order' => ++$order, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // The four moves that used to be written into the controllers, as triggers (Progress movement).
        $id = fn (string $key) => DB::table('lead_statuses')->where('key', $key)->value('id');
        foreach ([
            ['new',         'enquiry_received', null],                 // new leads start here
            ['contacted',   'contact_made',     ['new']],              // a call / email is logged or sent while the lead is New
            ['quoted',      'proforma_issued',  ['new', 'contacted']], // a proforma is issued
            ['negotiation', 'quote_amended',    ['quoted']],           // a new requirement version after the proforma
        ] as [$key, $event, $from]) {
            DB::table('lead_status_triggers')->insert([
                'lead_status_id' => $id($key), 'type' => 'progress', 'event' => $event,
                'from_keys' => $from === null ? null : json_encode($from), 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::table('leads', function (Blueprint $table) {
            $table->foreign('status', 'leads_status_foreign')->references('key')->on('lead_statuses')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropForeign('leads_status_foreign');
        });
        Schema::dropIfExists('lead_status_triggers');
        Schema::dropIfExists('lead_statuses');
    }
};
