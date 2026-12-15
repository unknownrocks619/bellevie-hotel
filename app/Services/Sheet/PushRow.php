<?php

namespace App\Services\Sheet;

use App\Models\Sheet\Stay;
use Illuminate\Support\Collection;

/** The writes planned for one guest's row in one tab of the Google Sheet. */
class PushRow
{
    /** @var array<string, array{type: string, value: mixed, raw: mixed, field: string, before: string, after: string}> by column letter */
    public array $writes = [];

    public function __construct(public Stay $stay, public SheetTab $tab, public int $row, public array $ctx, public Collection $items, public array $cols)
    {
    }

    public function enabled(string $key): bool
    {
        return in_array($key, $this->cols, true);
    }

    public function put(string $col, string $type, mixed $value, string $field, string $before, string $after): void
    {
        $this->writes[$col] = [
            'type' => $type, 'value' => $value, 'field' => $field, 'before' => $before, 'after' => $after,
            'raw' => $type === 'blank' ? '' : $value,
        ];
    }

    /** What the cell holds once the planned writes are in: used to work out the dependent columns and the new baseline. */
    public function final(string $col): mixed
    {
        return array_key_exists($col, $this->writes) ? $this->writes[$col]['raw'] : $this->tab->raw($this->row, $col);
    }

    /** Who changed this in the system: the latest queued change among the given fields, else the latest change of all. */
    public function who(string ...$fields): array
    {
        $item = $this->items->filter(fn ($i) => in_array($i->field, $fields, true))->last() ?? $this->items->last();

        return [$item?->user_id, $item?->user_name];
    }
}
