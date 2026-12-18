<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A named discount a proposal is offered at (Public rate 0%, Corporate rate 15%, …), kept in Settings → Leads → Rate types.
 * Picking one on a new proforma sets that proforma's discount to the percentage of its lines; the proforma and each proposal keep a
 * copy of the name and percentage, so editing or deleting a rate type never changes what was offered.
 * `suggested_for` lists the organization types (Lead::ORGANIZATION_TYPES keys) it is pre-selected for.
 */
class RateType extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['discount_percent' => 'decimal:2', 'suggested_for' => 'array'];
    }

    /** "Corporate rate −15%" (the percentage is left out for a rate with no discount). */
    public function label(): string
    {
        return self::labelFor($this->name, (float) $this->discount_percent);
    }

    public static function labelFor(?string $name, ?float $percent): string
    {
        $percent = (float) $percent;

        return trim((string) $name) . ($percent > 0 ? ' −' . rtrim(rtrim(number_format($percent, 2), '0'), '.') . '%' : '');
    }

    /** @return \Illuminate\Support\Collection<int, RateType> in the order they are shown */
    public static function ordered()
    {
        return self::query()->orderBy('sort_order')->orderBy('id')->get();
    }

    /** The rate type suggested for a lead from its organization type, if one lists it. */
    public static function suggestedFor(?string $organizationType)
    {
        if (!$organizationType) {
            return null;
        }

        return self::ordered()->first(fn (RateType $r) => in_array($organizationType, $r->suggested_for ?? [], true));
    }
}
