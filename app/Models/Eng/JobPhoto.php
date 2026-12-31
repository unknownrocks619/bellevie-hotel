<?php

namespace App\Models\Eng;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo of a job, taken when it was reported or finished: a private Cloudinary asset. */
class JobPhoto extends Model
{
    protected $table = 'eng_job_photos';
    protected $guarded = ['id'];

    public const STAGES = ['report', 'finish'];

    /** The Cloudinary id is not a link, but there's no reason to show it in History. */
    public array $historyHidden = ['public_id'];

    protected function casts(): array
    {
        return ['bytes' => 'integer'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
