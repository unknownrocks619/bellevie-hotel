<?php
namespace App\Support;

use App\Models\LeadStatus;
use App\Models\LeadStatusTrigger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every lead status and trigger, read once per request (a scoped singleton: App\Providers\AppServiceProvider) and dropped
 * whenever one is saved (LeadStatus::forget). Use it through LeadStatus::book().
 */
class LeadStatusBook
{
    /** @var Collection<string, LeadStatus> keyed by status key, in order */
    private Collection $statuses;
    /** @var Collection<int, LeadStatusTrigger> */
    private Collection $triggers;

    public function __construct()
    {
        $this->statuses = LeadStatus::query()->orderBy('sort_order')->orderBy('id')->get()->keyBy('key');
        $this->triggers = LeadStatusTrigger::query()->get()->each(fn (LeadStatusTrigger $t) => $t->setRelation('status', $this->statuses->firstWhere('id', $t->lead_status_id)));
    }

    /** @return Collection<string, LeadStatus> */
    public function all(): Collection
    {
        return $this->statuses;
    }

    public function get(?string $key): ?LeadStatus
    {
        return $key === null ? null : $this->statuses->get($key);
    }

    /** @return string[] */
    public function keys(): array
    {
        return $this->statuses->keys()->all();
    }

    /** @return Collection<string, LeadStatus> the stages a lead is worked through, in order (everything but Confirmed and Lost) */
    public function open(): Collection
    {
        return $this->statuses->reject(fn (LeadStatus $s) => $s->isOutcome());
    }

    /** @return string[] */
    public function openKeys(): array
    {
        return $this->open()->keys()->all();
    }

    public function isOpenKey(?string $key): bool
    {
        return $key !== null && $this->open()->has($key);
    }

    /** The open stages in order, then Confirmed: the steps of the progress bar. @return string[] */
    public function pipeline(): array
    {
        return array_merge($this->openKeys(), $this->statuses->has('won') ? ['won'] : []);
    }

    /** `status IN ('new','contacted',…)` for the open stages, for the raw SQL of the reports. */
    public function openSql(string $column = 'status'): string
    {
        $pdo = DB::getPdo();
        $list = collect($this->openKeys())->map(fn ($k) => $pdo->quote($k))->implode(',') ?: "''";

        return "{$column} IN ({$list})";
    }

    // ── Triggers ────────────────────────────────────────────────

    /** The trigger of this kind that reacts to the step, when a status has set one. */
    public function trigger(string $type, string $event): ?LeadStatusTrigger
    {
        return $this->triggers->first(fn (LeadStatusTrigger $t) => $t->type === $type && $t->event === $event && $t->status);
    }

    /** @return Collection<int, LeadStatusTrigger> the triggers set on one status */
    public function triggersOf(LeadStatus $status): Collection
    {
        return $this->triggers->where('lead_status_id', $status->id)->values();
    }

    /** The status new leads start in: the one that holds the "new enquiry" step, else the first open stage. */
    public function entry(): LeadStatus
    {
        return $this->trigger(LeadStatusTrigger::PROGRESS, LeadStatusTrigger::ENTRY_EVENT)?->status
            ?? $this->open()->first()
            ?? $this->statuses->first()
            ?? new LeadStatus(['key' => 'new', 'name' => 'New', 'color' => '#2563EB', 'tint' => '#EFF4FF']);
    }

    public function entryKey(): string
    {
        return $this->entry()->key;
    }
}
