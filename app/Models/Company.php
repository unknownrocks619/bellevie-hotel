<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A client company that bookings can be billed to (System → Companies).
 *
 * invoice_type decides what the booking page offers after check-out:
 *   individual         → Generate invoice · Send to Normalisée
 *   collate            → Add to queue (billed once for the period by a collated invoice)
 *   collate_individual → both
 * A collating company's invoice for the previous month(s) is due by `collate_day`; `last_collated_until` is the end of
 * the last collated period and is moved by the system when a collated invoice is issued or deleted.
 */
class Company extends Model
{
    use SoftDeletes;

    protected $guarded = ['id', 'created_by', 'deleted_by'];

    public const INVOICE_TYPES = [
        'individual'         => ['label' => 'Individual invoices',     'short' => 'Individual',            'hint' => 'Each stay is invoiced on its own (Generate invoice / Send to Normalisée).'],
        'collate'            => ['label' => 'Collated only',           'short' => 'Collated',              'hint' => 'Stays go into a queue and are billed together, once for the period.'],
        'collate_individual' => ['label' => 'Collated and individual', 'short' => 'Collated + individual', 'hint' => 'Each stay can be invoiced on its own or queued, and the company also gets a collated invoice for the period.'],
    ];

    public const DEFAULT_COLLATE_DAY = 5;

    protected function casts(): array
    {
        return [
            'last_collated_until' => 'date',
            'is_active'           => 'boolean',
            'collate_day'         => 'integer',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function historyLink(): ?string
    {
        return $this->trashed() ? null : route('admin.companies.edit', $this);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeCollating(Builder $q): Builder
    {
        return $q->whereIn('invoice_type', ['collate', 'collate_individual']);
    }

    public function collates(): bool
    {
        return in_array($this->invoice_type, ['collate', 'collate_individual'], true);
    }

    public function typeLabel(): string
    {
        return self::INVOICE_TYPES[$this->invoice_type]['short'] ?? $this->invoice_type;
    }

    /** Default "Include" choice of the collate dialog: B (queued only) for collate-only, A (all stays) otherwise. */
    public function defaultCollateMode(): string
    {
        return $this->invoice_type === 'collate' ? 'B' : 'A';
    }

    /**
     * Checked-out stays of this company that can go on a collated invoice for [from, to] (by check-out date):
     * not already on a collated invoice. Mode B = queued only; mode A = every stay (individually invoiced ones included).
     */
    public function collatableBookings(?Carbon $from, Carbon $to, string $mode): Builder
    {
        return Booking::query()
            ->where('company_id', $this->id)
            ->where('status', 'checked_out')
            ->when($from, fn ($q) => $q->whereDate('check_out', '>=', $from))
            ->whereDate('check_out', '<=', $to)
            ->whereDoesntHave('invoices', fn ($q) => $q->where('invoices.type', 'collated'))
            ->when($mode === 'B', fn ($q) => $q->whereNotNull('collate_queued_at'));
    }

    /**
     * Where the company's collation stands today: null when it doesn't collate, else
     * ['state' => ok|due|overdue, 'count' => stays waiting, 'from' => ?Carbon, 'to' => Carbon (end of last month), 'due' => ?Carbon].
     * Due from the 1st, overdue after the collate day, while last month isn't covered and there is something to collate.
     */
    public function collationStatus(?Carbon $today = null): ?array
    {
        if (!$this->collates()) {
            return null;
        }
        $today ??= today();
        $to = $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay();
        $from = $this->last_collated_until?->copy()->addDay();
        $due = $this->collate_day ? $today->copy()->startOfMonth()->day(min(28, $this->collate_day)) : null;

        // Collate-only stays are waiting whether or not someone queued them; otherwise any stay not yet collated.
        $count = ($from && $from->gt($to)) ? 0 : $this->collatableBookings($from, $to, 'A')
            ->when($this->invoice_type === 'collate', fn ($q) => $q->whereDoesntHave('invoices'))
            ->count();

        $state = $count === 0 ? 'ok' : (($due && $today->gt($due)) ? 'overdue' : 'due');

        return ['state' => $state, 'count' => $count, 'from' => $from, 'to' => $to, 'due' => $due];
    }

    /** Collating companies whose collated invoice is due or overdue, overdue first. */
    public static function collationAlerts(): \Illuminate\Support\Collection
    {
        return static::active()->collating()->orderBy('name')->get()
            ->map(fn (Company $c) => ['company' => $c, 'status' => $c->collationStatus()])
            ->filter(fn ($r) => in_array($r['status']['state'] ?? 'ok', ['due', 'overdue'], true))
            ->sortBy(fn ($r) => $r['status']['state'] === 'overdue' ? 0 : 1)
            ->values();
    }

    /** Snapshot printed on a collated invoice. */
    public function snapshot(): array
    {
        return $this->only(['name', 'legal_name', 'tax_number', 'rccm', 'id_nat', 'address', 'city', 'country', 'contact_name', 'email', 'phone']);
    }
}
