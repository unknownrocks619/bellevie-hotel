<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;

/** One thing staff changed on a guest that still has to be written to the Google Sheet (the outbox). */
class PushItem extends Model
{
    protected $table = 'cs_push_queue';
    protected $guarded = ['id'];
    public $timestamps = false;

    protected function casts(): array
    {
        return ['queued_at' => 'datetime', 'processed_at' => 'datetime'];
    }

    public function scopePending($q)
    {
        return $q->whereNull('processed_at');
    }
}
