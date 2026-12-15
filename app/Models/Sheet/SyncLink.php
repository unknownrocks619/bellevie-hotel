<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;

class SyncLink extends Model
{
    protected $table = 'cs_sync_links';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_state' => 'array', 'last_seen_at' => 'datetime', 'gone_at' => 'datetime'];
    }
}
