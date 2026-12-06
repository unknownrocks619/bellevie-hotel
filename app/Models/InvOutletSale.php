<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Monthly food / beverage sales typed in Setup, used for food cost % and pour cost %. */
class InvOutletSale extends Model
{
    protected $fillable = ['month', 'food_sales', 'beverage_sales', 'created_by'];

    protected function casts(): array
    {
        return ['month' => 'date', 'food_sales' => 'float', 'beverage_sales' => 'float'];
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
