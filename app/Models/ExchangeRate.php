<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An official daily rate: Congolese francs (CDF) per 1 unit of `currency`. See ExchangeRates. */
class ExchangeRate extends Model
{
    protected $fillable = ['rate_date', 'currency', 'cdf_per_unit', 'buy', 'sell', 'source', 'created_by'];

    protected function casts(): array
    {
        return ['rate_date' => 'date', 'cdf_per_unit' => 'float', 'buy' => 'float', 'sell' => 'float'];
    }

    public const SOURCES = ['bcc' => 'Banque Centrale du Congo', 'manual' => 'Typed in'];
}
