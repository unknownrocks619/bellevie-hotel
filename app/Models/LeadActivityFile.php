<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file (photo or PDF) attached to a lead activity: kept as a private Cloudinary asset. */
class LeadActivityFile extends Model
{
    protected $guarded = ['id'];

    public array $historyHidden = ['public_id', 'resource_type', 'format'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(LeadActivity::class, 'lead_activity_id');
    }

    public function isPdf(): bool
    {
        return strtolower((string) $this->format) === 'pdf';
    }

    public function sizeLabel(): string
    {
        $b = (int) $this->bytes;

        return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }
}
