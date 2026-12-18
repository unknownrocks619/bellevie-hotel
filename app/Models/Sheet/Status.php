<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A Client Sheet status with a name and a colour. kind "room" = the Rooms status column (CHECKIN, CONTINUE, CHECKOUT … plus custom ones),
 * kind "payment" = the Status column (DUE / PAID). System statuses (key set) are tied to what the sheet works out by itself and can
 * only be renamed and recoloured; custom room statuses are picked by hand on a stay. A stay's row is tinted with its room status colour.
 */
class Status extends Model
{
    protected $table = 'cs_statuses';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /** Names and colours used when a row is missing (a fresh database, or the table not migrated yet). */
    public const FALLBACK = [
        'room'    => ['checkin' => ['CHECKIN', '#2563EB'], 'continue' => ['CONTINUE', '#64748B'], 'checkout' => ['CHECKOUT', '#D97706'], 'latecheckout' => ['LATE CHECKOUT', '#C2410C'], 'overdue' => ['OVERDUE', '#DC2626'], 'notarrived' => ['NOT ARRIVED', '#DC2626'], 'empty' => ['EMPTY', '#9CA3AF'], 'block' => ['BLOCK', '#6B7280']],
        'payment' => ['due' => ['DUE', '#DC2626'], 'paid' => ['PAID', '#16A34A'], 'refund' => ['REFUND', '#7C3AED']],
    ];

    /**
     * What picking a payment status on a guest's row can do (Settings → Statuses → Daily Sheet · Payment status → Trigger).
     * A status with no trigger is only a label put on the guest; DUE is worked out from what is owed and has none.
     */
    public const TRIGGERS = [
        'record_payment' => ['label' => 'Record payment', 'hint' => 'Opens the Record payment dialogue for the guest.'],
        'refund'         => ['label' => 'Refund',         'hint' => 'Opens the Refund dialogue: pick the payments to pay back, the amount and the reason. Needs “Refund payments”.'],
    ];

    public function triggerLabel(): ?string
    {
        return self::TRIGGERS[$this->trigger_key]['label'] ?? null;
    }

    /** The payment status that carries a trigger (the first one in order), for what a recorded refund puts on the row. */
    public static function withTrigger(string $trigger): ?self
    {
        return self::cached()->first(fn (self $s) => $s->kind === 'payment' && $s->is_active && $s->trigger_key === $trigger);
    }

    private const CACHE = 'sheet.statuses';

    public static function flush(): void
    {
        request()->attributes->remove(self::CACHE);
    }

    /** Every status, ordered, loaded once per request (kept on the request, so tests and queued work never see a stale list). */
    public static function cached(): Collection
    {
        $req = request();
        if (!$req->attributes->has(self::CACHE)) {
            $req->attributes->set(self::CACHE, static::query()->orderBy('kind')->orderBy('sort_order')->orderBy('id')->get());
        }

        return $req->attributes->get(self::CACHE);
    }

    public static function key(string $kind, string $key): self
    {
        return self::cached()->first(fn (self $s) => $s->kind === $kind && $s->key === $key)
            ?? new self(['kind' => $kind, 'key' => $key, 'name' => self::FALLBACK[$kind][$key][0], 'color' => self::FALLBACK[$kind][$key][1], 'is_active' => true, 'sort_order' => 99]);
    }

    public static function byId(?int $id): ?self
    {
        return $id ? self::cached()->firstWhere('id', $id) : null;
    }

    /** What a running stay shows when nothing else applies. */
    public static function default(): self
    {
        return self::cached()->first(fn (self $s) => $s->kind === 'room' && $s->is_default && $s->is_active) ?? self::key('room', 'continue');
    }

    /** The system room statuses staff can move a stay to (they do what the word says); the rest are only labels the sheet works out. */
    public const WORKFLOW = ['checkin', 'continue', 'checkout', 'latecheckout'];

    /** Room statuses that can be picked on a stay: the workflow ones, then custom ones. */
    public static function pickable(): Collection
    {
        return self::cached()->filter(fn (self $s) => $s->kind === 'room' && $s->is_active && ($s->key === null || in_array($s->key, self::WORKFLOW, true)))->values();
    }

    public function isSystem(): bool
    {
        return $this->key !== null;
    }

    /** CSS custom property used by rows and pills. */
    public function style(): string
    {
        return '--rs:' . $this->color . ';';
    }
}
