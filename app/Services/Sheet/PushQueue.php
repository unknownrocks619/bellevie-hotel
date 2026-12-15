<?php

namespace App\Services\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\PushItem;
use App\Models\Sheet\Stay;

/**
 * The outbox for the Google Sheet push. A change to a guest only drops a row here (one cheap insert inside the same request), so the
 * admin panel never waits for Google; `sheet:push` writes the rows to the sheet in the background.
 * Nothing is queued while the push is Off, while the sheet's own changes are being applied (the pull) or while the Excel loader runs.
 */
class PushQueue
{
    public static bool $paused = false;

    /** off | preview | on */
    public static function mode(): string
    {
        if (!\App\Services\Sheet\GoogleSheetFetcher::enabled()) {   // never queue anything for a sheet this machine must not touch
            return 'off';
        }
        $m = (string) Setting::get('sheet_push_mode', 'off');

        return in_array($m, ['preview', 'on'], true) ? $m : 'off';
    }

    /** Remember that $field of a stay has to be looked at; a repeat of the same change updates the waiting row. */
    public static function enqueue(int $stayId, string $field, ?string $old = null, ?string $new = null): void
    {
        if (self::$paused || self::mode() === 'off') {
            return;
        }
        $user = auth()->user();
        $row = PushItem::pending()->where('stay_id', $stayId)->where('field', $field)->first();
        $data = ['new_value' => $new, 'user_id' => $user?->id, 'user_name' => $user ? mb_substr((string) $user->name, 0, 120) : null];
        if ($row) {
            $row->update($data);

            return;
        }
        PushItem::create($data + ['stay_id' => $stayId, 'field' => $field, 'old_value' => $old, 'queued_at' => now()]);
    }

    /**
     * A guest was deleted here: remember where their row was (the stay itself is about to disappear) so the sheet can be cleared.
     * Whatever else was waiting for that guest no longer matters.
     */
    public static function enqueueRemoval(Stay $s): void
    {
        if (self::$paused || self::mode() === 'off') {
            return;
        }
        PushItem::pending()->where('stay_id', $s->id)->delete();
        $user = auth()->user();
        PushItem::create([
            'stay_id' => $s->id, 'field' => 'remove', 'queued_at' => now(),
            'old_value' => json_encode(['room_id' => $s->room_id, 'guest' => $s->guest_name, 'arrival' => $s->arrival_date?->toDateString()]),
            'user_id' => $user?->id, 'user_name' => $user ? mb_substr((string) $user->name, 0, 120) : null,
        ]);
    }

    /** Is a guest of this room and arrival day still waiting to be cleared from the sheet? The pull must not bring them back meanwhile. */
    public static function removalPending(int $roomId, \Illuminate\Support\Carbon $arrival): bool
    {
        return PushItem::pending()->where('field', 'remove')->get()->contains(function ($i) use ($roomId, $arrival) {
            $d = json_decode((string) $i->old_value, true) ?: [];

            return (int) ($d['room_id'] ?? 0) === $roomId && !empty($d['arrival']) && $arrival->isSameDay(\Illuminate\Support\Carbon::parse($d['arrival']));
        });
    }

    public static function pendingCount(): int
    {
        return PushItem::pending()->distinct('stay_id')->count('stay_id');
    }

    /** Listen to the models whose changes belong in the sheet. Called once per application boot (each boot has its own event dispatcher). */
    public static function register(): void
    {
        Stay::created(fn (Stay $s) => self::enqueue($s->id, 'new', null, $s->guest_name));
        Stay::deleting(fn (Stay $s) => self::enqueueRemoval($s));
        Stay::updated(function (Stay $s) {
            $ch = $s->getChanges();
            $old = fn (string $k) => $s->getOriginal($k);
            $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : null;
            (isset($ch['guest_name']) || isset($ch['guest_initials'])) && self::enqueue($s->id, 'guest', trim((string) ($old('guest_initials') ?? $s->guest_initials) . ' ' . (string) ($old('guest_name') ?? $s->guest_name)), $s->displayName());
            isset($ch['pax']) && self::enqueue($s->id, 'pax', (string) $old('pax'), (string) $s->pax);
            isset($ch['rate']) && self::enqueue($s->id, 'rate', (string) $old('rate'), (string) $s->rate);
            isset($ch['arrival_date']) && self::enqueue($s->id, 'arrival', $date($old('arrival_date')), $date($s->arrival_date));
            if (array_key_exists('company_id', $ch)) {
                $name = fn ($id) => $id ? (Company::find($id)?->name ?? '') : 'Individual';
                self::enqueue($s->id, 'company', $name($old('company_id')), $name($s->company_id));
            }
            if (isset($ch['status']) || array_key_exists('checked_out_on', $ch)) {
                self::enqueue($s->id, 'status', (string) $old('status'), $s->status);
            } elseif (array_key_exists('status_id', $ch)) {
                self::enqueue($s->id, 'word', null, null);
            }
        });

        $charge = fn (Charge $c) => $c->stay_id && in_array($c->kind, array_keys(Stay::KINDS), true) && self::enqueue($c->stay_id, $c->kind);
        Charge::created($charge);
        Charge::updated(function (Charge $c) {
            $c->wasChanged('kind') && $c->getOriginal('kind') && self::enqueue($c->stay_id, (string) $c->getOriginal('kind'));
            $c->stay_id && self::enqueue($c->stay_id, $c->kind);
        });
        Charge::deleted($charge);

        $alloc = fn (PaymentAllocation $a) => $a->stay_id && self::enqueue($a->stay_id, 'paid');
        PaymentAllocation::created($alloc);
        PaymentAllocation::updated($alloc);
        PaymentAllocation::deleted($alloc);
        // a payment dated differently, or removed with its allocations in one go
        Payment::updated(function (Payment $p) {
            if ($p->wasChanged(['paid_on', 'amount'])) {
                $p->allocations()->pluck('stay_id')->each(fn ($id) => self::enqueue($id, 'paid'));
            }
        });
        Payment::deleting(fn (Payment $p) => $p->allocations()->pluck('stay_id')->each(fn ($id) => self::enqueue($id, 'paid')));
    }
}
