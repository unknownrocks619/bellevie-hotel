<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;

/** One guest as they stood when the day closed. */
class DayCloseLine extends Model
{
    protected $table = 'cs_day_close_lines';
    protected $guarded = ['id'];
    public $timestamps = false;

    public const STATES = [
        'checkin' => ['Check-in', 'green'], 'continue' => ['Continue', 'grey'], 'departing' => ['Leaving', 'amber'], 'overdue' => ['Overdue', 'red'],
        'checkout' => ['Check-out', 'navy'], 'left' => ['Left earlier', 'grey'], 'noshow' => ['Not arrived', 'red'], 'expected' => ['Not due yet', 'blue'],
    ];

    public function stateLabel(): string
    {
        return self::STATES[$this->state][0] ?? ucfirst($this->state);
    }

    public function stateTone(): string
    {
        return self::STATES[$this->state][1] ?? 'grey';
    }
}
