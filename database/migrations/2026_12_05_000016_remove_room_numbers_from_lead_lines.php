<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Room lines were auto-described as "Name #201"; room numbers no longer appear on quotes. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('lead_items')->join('rooms', 'rooms.id', '=', 'lead_items.room_id')
            ->get(['lead_items.id', 'lead_items.description', 'rooms.name', 'rooms.room_number'])
            ->filter(fn ($r) => $r->room_number && $r->description === "{$r->name} #{$r->room_number}")
            ->each(fn ($r) => DB::table('lead_items')->where('id', $r->id)->update(['description' => $r->name]));
    }

    public function down(): void
    {
    }
};
