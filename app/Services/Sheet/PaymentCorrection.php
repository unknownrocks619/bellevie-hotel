<?php

namespace App\Services\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Payment;
use App\Models\Sheet\RefundSource;
use App\Models\Sheet\Stay;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Correcting a Daily Sheet payment (a guest's or a company's): which stays its money can sit on, and saving the new figures.
 * A refund is never corrected: it is removed and recorded again.
 */
class PaymentCorrection
{
    public function __construct(private CompanyStatements $statements) {}

    /**
     * Stay id => ['stay' => Stay, 'amount' => what the payment gives it now, 'max' => the most it may give it (null = no ceiling,
     * as when recording: a guest may pay ahead), 'refunded' => what was paid back to that stay out of this payment].
     * A company payment also lists the stays that still owe, so money put on the wrong guest can be moved; a guest payment only
     * the rooms it is on already (the Split button adds and removes rooms).
     */
    public function lines(Payment $payment): Collection
    {
        $current = $payment->allocations()->get()->groupBy('stay_id')->map(fn ($g) => round((float) $g->sum('amount'), 2));
        $invoice = $payment->invoice_id && $payment->invoice && !$payment->invoice->trashed() ? $payment->invoice : null;
        $invoiceLeft = $invoice?->stayRemaining();
        $ids = $current->keys();
        if ($payment->company_id) {
            $open = $invoiceLeft
                ? $invoiceLeft->filter(fn ($v) => $v > 0.004)->keys()
                : $this->statements->query($payment->company)->get()->filter(fn (Stay $s) => $s->figures(today())['due'] > 0.004)->pluck('id');
            $ids = $ids->merge($open)->unique()->values();
        }
        $refunded = RefundSource::where('payment_id', $payment->id)->with('refund')->get()
            ->groupBy(fn ($r) => $r->refund?->stay_id)->map(fn ($g) => round((float) $g->sum('amount'), 2));

        return Stay::with(['room.building', 'charges', 'allocations.payment'])->whereIn('id', $ids)->get()
            ->sortBy(fn (Stay $s) => ($current->has($s->id) ? '0' : '1') . $s->arrival_date?->format('Ymd') . str_pad((string) $s->id, 12, '0', STR_PAD_LEFT))
            ->mapWithKeys(function (Stay $s) use ($current, $payment, $invoiceLeft, $refunded) {
                $now = $current[$s->id] ?? 0.0;
                $max = match (true) {
                    $invoiceLeft !== null        => round((float) ($invoiceLeft[$s->id] ?? 0) + $now, 2),
                    (bool) $payment->company_id  => round(max(0, $s->figures(today())['due']) + $now, 2),
                    default                      => null,
                };

                return [$s->id => ['stay' => $s, 'amount' => $now, 'max' => $max, 'refunded' => $refunded[$s->id] ?? 0.0]];
            });
    }

    /**
     * Whether the form asks how much of the payment each stay gets. Otherwise the one room follows the amount, which is only
     * right when the whole payment already sits on it: money that is on no stay is never moved without being shown.
     */
    public function spreads(Payment $payment, Collection $lines): bool
    {
        return $payment->company_id || $lines->count() > 1 || abs($lines->sum('amount') - (float) $payment->amount) > 0.005;
    }

    /**
     * Save the corrected payment and what each stay gets of it.
     *
     * @param  array  $attrs  from RecordsPayments::paymentInput() (the date as `paid_at`)
     * @param  array|null  $apply  stay id => amount as typed (only read when the payment spreads)
     * @return array<int, array{stay: Stay, from: float, to: float}> the stays whose share changed
     *
     * @throws ValidationException (error bag "payment")
     */
    public function save(Payment $payment, array $attrs, ?array $apply): array
    {
        return DB::transaction(function () use ($payment, $attrs, $apply) {
            $payment = Payment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $lines = $this->lines($payment);
            $spreads = $this->spreads($payment, $lines);
            $amount = round((float) $attrs['amount'], 2);
            $money = fn ($v) => Setting::get('currency_symbol', '$') . number_format((float) $v, 2);
            $fail = fn (string $key, string $message) => throw ValidationException::withMessages([$key => $message])->errorBag('payment');

            if ($spreads) {
                $apply = collect($apply)->map(fn ($v) => round((float) $v, 2))->all();
                if (collect($apply)->contains(fn ($v) => $v < 0)) {
                    $fail('apply', 'An amount for a stay can\'t be less than zero.');
                }
                if (array_diff(array_keys($apply), $lines->keys()->all())) {
                    $fail('apply', $payment->company_id ? 'One of the stays does not belong to this company.' : 'One of those rooms is not part of this payment.');
                }
                if (abs(array_sum($apply) - $amount) > 0.009) {
                    $fail('apply', 'The amounts for the stays (' . $money(array_sum($apply)) . ') must add up to the payment (' . $money($amount) . ').');
                }
            } else {
                $apply = $lines->map(fn () => $amount)->all();
            }

            $refunded = round((float) RefundSource::where('payment_id', $payment->id)->sum('amount'), 2);
            if ($amount + 0.009 < $refunded) {
                $fail('amount', $money($refunded) . ' of this payment was refunded: it can\'t go below that.');
            }
            foreach ($lines as $id => $line) {
                $to = $apply[$id] ?? 0.0;
                $name = $line['stay']->displayName();
                if ($to + 0.009 < $line['refunded']) {
                    $fail($spreads ? 'apply' : 'amount', $money($line['refunded']) . " of this payment was refunded to {$name}: that stay can't get less.");
                }
                if ($line['max'] !== null && $to > $line['max'] + 0.009) {
                    $fail($spreads ? 'apply' : 'amount', "{$name} only owes " . $money($line['max']) . ' of this payment.');
                }
            }

            $payment->update(collect($attrs)->except('paid_at')->all() + ['paid_on' => $attrs['paid_at']]);

            $changes = [];
            $added = [];
            foreach ($lines as $id => $line) {
                $to = round((float) ($apply[$id] ?? 0), 2);
                $rows = $payment->allocations()->where('stay_id', $id)->orderBy('id')->get();
                if (abs($to - $line['amount']) < 0.005 && ($to > 0.004 || $rows->isEmpty())) {
                    continue;
                }
                $first = $rows->shift();
                $rows->each->delete();
                if ($to <= 0.004 && ($spreads || !$first)) {
                    $first?->delete();
                } elseif ($first) {
                    $first->update(['amount' => $to]);
                } else {
                    $payment->allocations()->create(['stay_id' => $id, 'amount' => $to]);
                    $added[] = $id;
                }
                $changes[$id] = ['stay' => $line['stay'], 'from' => $line['amount'], 'to' => $to];
            }
            if ($added) {   // new money on a stay takes REFUND (or a hand-picked label) off its row, as recording does
                Stay::whereIn('id', $added)->whereNotNull('payment_status_id')->update(['payment_status_id' => null]);
            }

            return $changes;
        });
    }
}
