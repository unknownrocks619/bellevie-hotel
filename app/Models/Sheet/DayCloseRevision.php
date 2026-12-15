<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;

/** What happened to a close: closed, re-taken, reopened, reviewed, noted. */
class DayCloseRevision extends Model
{
    protected $table = 'cs_day_close_revisions';
    protected $guarded = ['id'];
    public $timestamps = false;

    public const ACTIONS = [
        'closed' => ['Closed', 'bi-lock', 'navy'], 'retaken' => ['Re-taken from live data', 'bi-arrow-repeat', 'amber'], 'reopened' => ['Reopened', 'bi-unlock', 'red'],
        'reviewed' => ['Signed off', 'bi-patch-check', 'green'], 'note' => ['Note changed', 'bi-chat-left-text', 'grey'],
    ];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    }
}
