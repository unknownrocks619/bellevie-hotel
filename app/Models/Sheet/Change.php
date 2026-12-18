<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;

/** One line of the Daily Sheet change log (see App\Services\Sheet\ChangeFeed). The id is the version the open sheets compare. */
class Change extends Model
{
    protected $table = 'cs_changes';
    protected $guarded = ['id'];
    public const UPDATED_AT = null;
}
