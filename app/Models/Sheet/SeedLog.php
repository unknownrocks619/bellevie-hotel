<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;

/** One row created by the Client Sheet seeder (see App\Services\Sheet\SheetSeeder). */
class SeedLog extends Model
{
    protected $table = 'cs_seed_log';
    public $timestamps = false;
    protected $guarded = ['id'];

    public static function mark(string $batch, string $model, int $id): void
    {
        static::query()->insertOrIgnore(['batch' => $batch, 'model' => $model, 'row_id' => $id, 'created_at' => now()]);
    }

    /** @return array<string,int> rows still marked as seeded, by kind */
    public static function counts(): array
    {
        return static::query()->selectRaw('model, count(*) n')->groupBy('model')->pluck('n', 'model')->map(fn ($n) => (int) $n)->all();
    }
}
