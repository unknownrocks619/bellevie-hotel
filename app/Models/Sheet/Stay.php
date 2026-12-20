<?php

namespace App\Models\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use App\Services\Sheet\DayCloser;
use App\Services\Sheet\StayService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One guest in one room: arrival, planned departure, rate. The sheet's TOTAL / RESTO / LAUNDRY / OTHER / PAYMENT /
 * AMT DUE columns are computed from the room rate and the charge and payment entries as of a day.
 */
class Stay extends Model
{
    protected $table = 'cs_stays';
    protected $guarded = ['id'];

    public const KINDS = [
        'resto'   => ['label' => 'Restaurant', 'short' => 'Resto',   'icon' => 'bi-cup-hot'],
        'laundry' => ['label' => 'Laundry',    'short' => 'Laundry', 'icon' => 'bi-basket3'],
        'other'   => ['label' => 'Other',      'short' => 'Other',   'icon' => 'bi-three-dots'],
    ];

    public const STATUS_LABELS = ['reserved' => 'Reserved', 'in_house' => 'In house', 'checked_out' => 'Checked out', 'cancelled' => 'Cancelled'];

    /** Row states on the sheet for a day (see state()). */
    public const STATES = [
        'expected'  => ['label' => 'Check-in',        'tone' => 'blue'],
        'noshow'    => ['label' => 'Not arrived',     'tone' => 'red'],
        'checkin'   => ['label' => 'Check-in',        'tone' => 'green'],
        'continue'  => ['label' => 'Continue',        'tone' => 'grey'],
        'departing' => ['label' => 'Check-out',       'tone' => 'amber'],
        'overdue'   => ['label' => 'Overdue to leave', 'tone' => 'red'],
        'checkout'  => ['label' => 'Check-out',       'tone' => 'navy'],
    ];

    protected function casts(): array
    {
        return [
            'arrival_date'      => 'date',
            'planned_departure' => 'date',
            'checked_out_on'    => 'date',
            'checked_out_at'    => 'datetime',
            'late_checkout'     => 'boolean',
            'rate'              => 'decimal:2',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** "Mr Nwanzia Moses Wambua": initials and name together, for screens. */
    public function displayName(): string
    {
        return \App\Support\PersonName::display($this->guest_initials, $this->guest_name);
    }

    /** The CRM guest behind this stay (contact details, requests). */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Guest::class);
    }

    /** The others sharing the room (the main guest is the stay itself). */
    public function people(): HasMany
    {
        return $this->hasMany(StayPerson::class, 'stay_id')->orderBy('id');
    }

    /** How many of the room's guests have no name recorded yet. */
    public function unnamed(): int
    {
        return max(0, (int) $this->pax - 1 - $this->people->count());
    }

    /** Room moves during the stay, oldest first. */
    public function moves(): HasMany
    {
        return $this->hasMany(StayMove::class, 'stay_id')->orderBy('moved_on')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class, 'stay_id')->orderBy('charged_on')->orderBy('id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'stay_id');
    }

    /** Invoices this stay is billed on, its own and collated (deleted ones don't count, so deleting one frees what it billed). */
    public function invoices(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Invoice::class, 'invoice_stay')->withPivot('amount', 'days', 'room_amount', 'charges');
    }

    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class, 'stay_id')->orderBy('id');
    }

    public function scopeActive($q)
    {
        return $q->whereIn('status', ['reserved', 'in_house']);
    }

    /** Stays that appear on the sheet of a day: in house that day, left that day or later, or expected that day. */
    public function scopeOnSheet($q, Carbon $day)
    {
        return $q->where(function ($w) use ($day) {
            $w->where(fn ($x) => $x->whereIn('status', ['in_house', 'checked_out'])
                ->whereDate('arrival_date', '<=', $day)
                ->where(fn ($y) => $y->whereNull('checked_out_on')->orWhereDate('checked_out_on', '>=', $day)))
              ->orWhere(fn ($x) => $x->where('status', 'reserved')->whereDate('arrival_date', '<=', $day));
        });
    }

    public static function inclusiveDays(): bool
    {
        return Setting::get('sheet_inclusive_days', '1') !== '0';
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['reserved', 'in_house'], true);
    }

    /**
     * Hotel counting for a guest who has left: the day they check out is not a day of the stay, so 15/12 to 16/12 is 1 day, and a
     * same-day stay is 1. Only the "arrival day and as-of day both count" mode needs this; the nights mode already works that way.
     * A guest who is still in the house keeps counting today as before.
     */
    public function countsNights(): bool
    {
        return self::inclusiveDays() && $this->status === 'checked_out' && $this->checked_out_on !== null;
    }

    /** Days (or nights) of a stay from arrival to a check-out date, the way a guest who has left is billed. */
    public static function daysBetween(Carbon $arrival, Carbon $out): int
    {
        $n = (int) $arrival->copy()->startOfDay()->diffInDays($out->copy()->startOfDay());

        return self::inclusiveDays() ? max(1, $n) : $n;
    }

    /** SQL for the last day a checked-out stay is counted on (mirrors countedUntil() for the raw queries). Null while the guest is in. */
    public static function sqlLastDay(string $out = 'checked_out_on', string $arrival = 'arrival_date'): string
    {
        return self::inclusiveDays() ? "GREATEST({$arrival}, DATE_SUB({$out}, INTERVAL 1 DAY))" : $out;
    }

    /** The date the stay runs to as of a day: the check-out day once left, otherwise the day looked at (what screens show after the arrow). */
    public function countedUntil(Carbon $asOf): Carbon
    {
        return ($this->checked_out_on && $this->checked_out_on->lt($asOf) ? $this->checked_out_on : $asOf)->copy()->startOfDay();
    }

    /** The last day that is billed as of a day: the same as countedUntil(), except that a guest who has left stops at their last night. */
    public function lastBilledDay(Carbon $asOf): Carbon
    {
        $to = $this->countedUntil($asOf);
        $from = $this->arrival_date->copy()->startOfDay();
        if (!$this->countsNights() || !$this->checked_out_on->copy()->startOfDay()->lte($asOf->copy()->startOfDay()) || $to->lt($from)) {
            return $to;
        }

        return $to->copy()->subDay()->max($from)->copy();
    }

    /** Days (or nights) billed as of a day. Their sheet counts both the arrival day and the day looked at; the check-out day of a guest who has left is not a day. */
    public function days(Carbon $asOf): int
    {
        $from = $this->arrival_date->copy()->startOfDay();
        $to = $this->lastBilledDay($asOf);
        if ($this->status === 'cancelled' || $to->lt($from) || ($this->status === 'reserved' && $from->gt($asOf))) {
            return 0;
        }

        return (int) $from->diffInDays($to) + (self::inclusiveDays() ? 1 : 0);
    }

    public function roomTotal(Carbon $asOf): float
    {
        return round($this->days($asOf) * (float) $this->rate, 2);
    }

    /** Charges up to a day, by kind: ['resto' => x, 'laundry' => y, 'other' => z]. */
    public function chargeTotals(Carbon $asOf): array
    {
        $out = array_fill_keys(array_keys(self::KINDS), 0.0);
        foreach ($this->charges as $c) {
            if ($c->charged_on->lte($asOf)) {
                $out[$c->kind] = ($out[$c->kind] ?? 0) + (float) $c->amount;
            }
        }

        return array_map(fn ($v) => round($v, 2), $out);
    }

    public function paidTotal(Carbon $asOf): float
    {
        return round($this->allocations->filter(fn ($a) => $a->payment && $a->payment->paid_on->lte($asOf))->sum('amount'), 2);
    }

    /**
     * Everything the sheet shows for this stay as of a day. With `$plannedEnd` (see plannedEnd()) the room is counted to that day, as if the
     * guest left on it, instead of up to `$asOf`; the charges and what was paid are still the ones up to `$asOf`.
     */
    public function figures(Carbon $asOf, ?Carbon $plannedEnd = null): array
    {
        $days = $plannedEnd ? $this->leftOn($plannedEnd)->days($plannedEnd) : $this->days($asOf);
        $room = round($days * (float) $this->rate, 2);
        $c = $this->chargeTotals($asOf);
        $paid = $this->paidTotal($asOf);
        $total = round($room + array_sum($c), 2);
        $due = round($total - $paid, 2);

        return [
            'days'    => $days,
            'room'    => $room,
            'resto'   => $c['resto'],
            'laundry' => $c['laundry'],
            'other'   => $c['other'],
            'charges' => round(array_sum($c), 2),
            'total'   => $total,
            'paid'    => $paid,
            'due'     => $due,
            'pay'     => $due > 0.004 ? 'due' : ($due < -0.004 ? 'credit' : 'paid'),
        ];
    }

    /**
     * The part of the stay inside a period, as of a day, for statements of a period: days (or nights) counted exactly as days() counts
     * them but only from `$from` to `$to` (null = no limit), and only the charges dated inside it. `from` and `to` are the dates a page
     * shows for the row. What was paid is not cut: a payment is a payment whatever the period. Nothing is saved.
     *
     * @return array{from: Carbon, to: Carbon, days: int, room: float, resto: float, laundry: float, other: float, charges: float, total: float}
     */
    public function figuresWithin(Carbon $asOf, ?Carbon $from, ?Carbon $to, ?Carbon $plannedEnd = null): array
    {
        $from = $from?->copy()->startOfDay();
        $to = $to?->copy()->startOfDay();
        $start = $this->arrival_date->copy()->startOfDay();
        if ($from && $from->gt($start)) {
            $start = $from;
        }
        // With a planned end the days are counted as if the guest left on it (see figures()); the charges stay the ones up to `$asOf`.
        $ref = $plannedEnd ? $this->leftOn($plannedEnd) : $this;
        $upTo = $plannedEnd ?? $asOf;
        $end = $ref->lastBilledDay($upTo);
        if ($to && $to->lt($end)) {
            $end = $to->copy();
        }
        $days = ($ref->days($upTo) === 0 || $end->lt($start)) ? 0 : (int) $start->diffInDays($end) + (self::inclusiveDays() ? 1 : 0);
        $shownTo = $ref->countedUntil($upTo);
        if ($to && $to->lt($shownTo)) {
            $shownTo = $to->copy();
        }
        if ($shownTo->lt($start)) {
            $shownTo = $start->copy();
        }

        $c = array_fill_keys(array_keys(self::KINDS), 0.0);
        foreach ($this->charges as $ch) {
            if ($ch->charged_on->lte($asOf) && (!$from || $ch->charged_on->gte($from)) && (!$to || $ch->charged_on->lte($to))) {
                $c[$ch->kind] = ($c[$ch->kind] ?? 0) + (float) $ch->amount;
            }
        }
        $c = array_map(fn ($v) => round($v, 2), $c);
        $room = round($days * (float) $this->rate, 2);

        return [
            'from'    => $start,
            'to'      => $shownTo,
            'days'    => $days,
            'room'    => $room,
            'resto'   => $c['resto'],
            'laundry' => $c['laundry'],
            'other'   => $c['other'],
            'charges' => round(array_sum($c), 2),
            'total'   => round($room + array_sum($c), 2),
        ];
    }

    /**
     * What the figures will be once the guest has checked out on a day (nothing is saved). A guest who leaves is billed by nights, so
     * this can be lower than figures() of a guest still in the house: use it for "still due on check-out" messages.
     */
    public function figuresIfLeftOn(Carbon $on): array
    {
        if ($this->status !== 'in_house') {
            return $this->figures($on);
        }

        return $this->leftOn($on)->figures($on);
    }

    /** A copy of this stay as it would be once the guest has checked out on a day. Nothing is saved. */
    private function leftOn(Carbon $on): static
    {
        $left = clone $this;
        $left->forceFill(['status' => 'checked_out', 'checked_out_on' => $on->copy()->startOfDay()]);

        return $left;
    }

    /**
     * The day a statement counts a guest who is still in the house up to when it shows the whole planned stay: their planned departure, so a
     * guest here from 14/12 to 21/12 is 7 nights on every day of the stay, not one more each morning. Null means "count them so far" (up to the
     * day looked at, as the sheet does), which is what happens when:
     *  - they are not in the house, or no departure is planned (a guest who has left is counted to their real check-out);
     *  - the planned departure is behind us: they are overdue, still here, and counted up to today;
     *  - they are due out today but staying on (CONTINUE, by label or after the check-out time): they sleep here tonight;
     *  - a day up to today was picked in the "As of" box: that is the stay up to that day, nothing more;
     *  - a day after today was picked but it comes before the planned departure: the stay up to that day.
     * `$picked` is the day picked in the "As of" box, null when it is empty (the default). Money only moves on the pages that ask for this.
     */
    public function plannedEnd(?Carbon $picked = null): ?Carbon
    {
        if ($this->status !== 'in_house' || !$this->planned_departure) {
            return null;
        }
        $today = today();
        $end = $this->planned_departure->copy()->startOfDay();
        if ($end->lt($this->arrival_date->copy()->startOfDay()) || $end->lt($today)) {
            return null;
        }
        $day = $picked?->copy()->startOfDay();
        if ($day && ($day->lte($today) || $day->lt($end))) {
            return null;
        }
        if ($end->eq($today) && $this->stayingOn($today)) {
            return null;
        }

        return $end;
    }

    /** Row state for a day (CHECKIN / CONTINUE / CHECKOUT on their sheet, plus the cases they had to spot by eye). */
    public function state(Carbon $day): string
    {
        $day = $day->copy()->startOfDay();
        if ($this->status === 'reserved') {
            return $this->arrival_date->isSameDay($day) ? 'expected' : 'noshow';
        }
        if ($this->status === 'checked_out' && $this->checked_out_on?->isSameDay($day)) {
            return 'checkout';
        }
        if ($this->arrival_date->isSameDay($day)) {
            return 'checkin';
        }
        if ($this->status === 'in_house' && $this->planned_departure) {
            if ($this->planned_departure->isSameDay($day)) {
                return $this->stayingOn($day) ? 'continue' : 'departing';   // due out today and still here after the check-out time + grace: staying on
            }
            if ($this->planned_departure->lt($day) && $day->isSameDay(today())) {
                return 'overdue';
            }
        }

        return 'continue';
    }

    /**
     * A guest in the house whose planned departure is the day looked at, and that day is today: why the sheet no longer calls them "leaving".
     *   'late'  = the check-out time plus the grace has passed on the hotel's clock and they are still here, so the sheet moves them to CONTINUE
     *             by itself (nothing is saved: it is worked out from the clock, so it needs no click and follows a change of check-out time or grace);
     *   'label' = staff picked CONTINUE by hand (the label on the stay). It never moves the planned departure, so tomorrow they are OVERDUE again;
     *   null    = still leaving today, or not this case.
     */
    public function stayingOn(Carbon $day): ?string
    {
        if ($this->status !== 'in_house' || !$this->planned_departure || !$this->planned_departure->isSameDay($day) || !$day->isSameDay(today()) || $this->arrival_date->isSameDay($day)) {
            return null;
        }
        $label = $this->status_id ? Status::byId((int) $this->status_id) : null;
        if ($label && $label->is_active && $label->key === 'continue') {
            return 'label';
        }

        return StayService::autoContinueOn() && StayService::pastLeaveBy($this->planned_departure) ? 'late' : null;   // 'late' is the automatic part: only when the hotel has switched it on
    }

    /**
     * Was this guest moved to CONTINUE by the sheet on its own today (the "Auto continued" chip)? Due out today, and either still in the house
     * after the check-out time + grace, or checked out later today than that moment (they were shown as CONTINUE until they left). A label put by
     * hand does not count. Today only: the conversion is read from the clock, so it says nothing about other days.
     */
    public function autoContinued(Carbon $day): bool
    {
        if (!StayService::autoContinueOn() || !$this->planned_departure || !$this->planned_departure->isSameDay($day) || !$day->isSameDay(today()) || $this->arrival_date->isSameDay($day)) {
            return false;
        }
        if ($this->status === 'in_house') {
            return $this->stayingOn($day) === 'late';
        }

        return $this->status === 'checked_out' && $this->checked_out_on?->isSameDay($day) && $this->checked_out_at
            && DayCloser::clock($this->checked_out_at)->format('Y-m-d H:i') > StayService::leaveByAt($this->planned_departure)->format('Y-m-d H:i');
    }

    /** A stable pastel colour for the company (their sheet colours rows by company). */
    public function companyColor(): array
    {
        $name = $this->company?->name ?? 'INDIVIDUAL';
        $palette = [['#FEF3C7', '#92400E'], ['#DBEAFE', '#1E40AF'], ['#FCE7F3', '#9D174D'], ['#DCFCE7', '#166534'], ['#EDE9FE', '#5B21B6'], ['#FFEDD5', '#9A3412'], ['#CCFBF1', '#115E59'], ['#E0E7FF', '#3730A3'], ['#FEE2E2', '#991B1B'], ['#ECFCCB', '#3F6212']];

        return $this->company ? $palette[abs(crc32(mb_strtolower($name))) % count($palette)] : ['#F3F4F6', '#4B5563'];
    }
}
