<?php

namespace App\Services\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\RefundSource;
use App\Models\Sheet\Stay;
use Illuminate\Support\Facades\DB;

/**
 * One payment shared by several rooms. The payment stays ONE record (one voucher / cheque number, one proof, one amount in Transactions and in
 * the day close); `cs_payment_allocations` says how much of it each room holds, and every figure of the sheet (Paid, Due, the company
 * statement, the Google Sheet push) already reads the allocations. So splitting is only a matter of the allocations adding up to the payment.
 *
 * Which payments can be split: money received from one guest, recorded in the app (not a company payment, not one read from the Google
 * Sheet, not one recorded against an invoice, not a refund). A room's share can never be less than what has already been paid back to that
 * room out of this payment (refund sources), so a refund is never left without the money it came from.
 */
class PaymentSplits
{
    public static function canSplit(Payment $p): bool
    {
        if ((float) $p->amount <= 0 || $p->company_id || $p->from_sheet || $p->invoice_id) {
            return false;
        }
        $p->loadMissing('allocations');

        return $p->allocations->isNotEmpty() && abs((float) $p->allocations->sum('amount') - (float) $p->amount) < 0.005;
    }

    /** stay id => what has already been paid back to that room out of this payment (its share cannot go below it). */
    public function floors(Payment $p): array
    {
        return RefundSource::query()
            ->join('cs_refunds', 'cs_refunds.id', '=', 'cs_refund_sources.refund_id')
            ->where('cs_refund_sources.payment_id', $p->id)
            ->groupBy('cs_refunds.stay_id')
            ->selectRaw('cs_refunds.stay_id AS stay_id, SUM(cs_refund_sources.amount) AS total')
            ->pluck('total', 'stay_id')
            ->map(fn ($v) => round((float) $v, 2))->all();
    }

    /** What the Split dialogue shows: the payment and the rooms holding it now. */
    public function config(Payment $p): array
    {
        $p->loadMissing('allocations.stay.room');
        $floors = $this->floors($p);

        return [
            'action'   => route('admin.sheet.payments.split', $p),
            'stays'    => route('admin.sheet.payments.stays'),
            'currency' => Setting::get('currency_symbol', '$'),
            'payment'  => [
                'id' => $p->id, 'amount' => round((float) $p->amount, 2), 'method' => $p->method, 'method_label' => $p->methodLabel(),
                'reference' => $p->reference, 'paid_on' => $p->paid_on?->format('Y-m-d'),
            ],
            'shares'   => $p->allocations->sortBy('id')->map(fn (PaymentAllocation $a) => [
                'stay_id' => $a->stay_id,
                'room'    => (string) ($a->stay->room->number ?? '?'),
                'guest'   => (string) ($a->stay->guest_name ?? ''),
                'label'   => self::label($a->stay),
                'amount'  => round((float) $a->amount, 2),
                'floor'   => $floors[$a->stay_id] ?? 0.0,
            ])->values()->all(),
        ];
    }

    /** "202 · Aino Virtanen" */
    public static function label(?Stay $s): string
    {
        return $s ? trim(($s->room->number ?? '?') . ' · ' . $s->guest_name) : '—';
    }

    /**
     * Give the rooms these shares of the payment. `$shares` is stay id => amount; zero ones are dropped. They must add up to the payment
     * exactly and respect the floors. Returns [['stay' => Stay, 'from' => old share, 'to' => new share], …] for every room that changed.
     *
     * @throws \DomainException with words for the person when it is refused
     */
    public function apply(Payment $payment, array $shares): array
    {
        if (!self::canSplit($payment)) {
            throw new \DomainException('This payment cannot be split between rooms.');
        }
        $money = fn ($v) => Setting::get('currency_symbol', '$') . number_format((float) $v, 2);

        $new = [];
        foreach ($shares as $stayId => $amount) {
            $amount = round((float) $amount, 2);
            if ($amount < 0) {
                throw new \DomainException('A share cannot be negative.');
            }
            if ($amount > 0.004) {
                $new[(int) $stayId] = $amount;
            }
        }
        if (!$new) {
            throw new \DomainException('Give at least one room a share.');
        }
        $total = round((float) $payment->amount, 2);
        if (abs(round(array_sum($new), 2) - $total) > 0.009) {
            throw new \DomainException('The shares add up to ' . $money(array_sum($new)) . ' but the payment is ' . $money($total) . '.');
        }

        $stays = Stay::with('room')->whereIn('id', array_keys($new))->get()->keyBy('id');
        foreach ($new as $id => $_) {
            if (!$stays->has($id)) {
                throw new \DomainException('One of those rooms is no longer on the sheet.');
            }
        }

        $payment->loadMissing('allocations.stay.room');
        foreach ($this->floors($payment) as $stayId => $paidBack) {
            if (($new[$stayId] ?? 0) + 0.004 < $paidBack) {
                $s = $payment->allocations->firstWhere('stay_id', $stayId)?->stay;
                throw new \DomainException('Room ' . ($s->room->number ?? '?') . ' already had ' . $money($paidBack) . ' paid back out of this payment: its share cannot be less than that.');
            }
        }

        $old = $payment->allocations->groupBy('stay_id')->map(fn ($g) => round((float) $g->sum('amount'), 2))->all();

        DB::transaction(function () use ($payment, $new) {
            $seen = [];
            foreach ($payment->allocations->sortBy('id') as $a) {
                if (!isset($new[$a->stay_id]) || isset($seen[$a->stay_id])) {
                    $a->delete();   // a room that no longer holds a share (or a stray duplicate row)
                } else {
                    $seen[$a->stay_id] = true;
                    $a->update(['amount' => $new[$a->stay_id]]);
                }
            }
            foreach ($new as $stayId => $amount) {
                if (!isset($seen[$stayId])) {
                    $payment->allocations()->create(['stay_id' => $stayId, 'amount' => $amount]);
                }
            }
        });

        $changes = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $id) {
            $from = $old[$id] ?? 0.0;
            $to = $new[$id] ?? 0.0;
            if (abs($from - $to) < 0.005) {
                continue;
            }
            $stay = $stays->get($id) ?? $payment->allocations->firstWhere('stay_id', $id)?->stay;
            if ($stay && $to > $from) {
                Refunds::afterPayment($stay);   // money has come to this room: a REFUND label (or a hand-picked one) goes, as with any payment
            }
            $changes[] = ['stay' => $stay, 'from' => $from, 'to' => $to];
        }
        $payment->unsetRelation('allocations');

        return $changes;
    }
}
