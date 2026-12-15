<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncChange extends Model
{
    protected $table = 'cs_sync_changes';
    protected $guarded = ['id'];

    public $timestamps = false;

    /** What each kind of change is called on screen: label, colour. */
    public const KINDS = [
        'created'         => ['Guest added',                      'green'],
        'updated'         => ['Changed',                          'blue'],
        'adopted'         => ['Matched an existing guest',        'navy'],
        'checked_out'     => ['Checked out',                      'navy'],
        'reopened'        => ['Back in the room',                 'blue'],
        'removed_ok'      => ['Left the sheet after check-out',   ''],
        'removed_flagged' => ['Removed without check-out',        'red'],
        'restored'        => ['Row came back',                    'green'],
        'room_added'      => ['Room added',                       'green'],
        'room_blocked'    => ['Room blocked',                     'amber'],
        'room_unblocked'  => ['Room unblocked',                   'green'],
        'company_added'   => ['Company added',                    'green'],
        'skipped'         => ['Not applied',                      'amber'],
        // the other direction: the system → the Google Sheet
        'pushed'          => ['Sent to the sheet',                'green'],
        'push_preview'    => ['Would be sent (preview)',          'blue'],
        'push_skipped'    => ['Not sent',                         'amber'],
        'push_failed'     => ['Could not be sent',                'red'],
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function isPush(): bool
    {
        return $this->direction === 'push';
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(SyncRun::class, 'run_id');
    }

    public function label(): string
    {
        return self::KINDS[$this->kind][0] ?? $this->kind;
    }

    public function tone(): string
    {
        return self::KINDS[$this->kind][1] ?? '';
    }
}
