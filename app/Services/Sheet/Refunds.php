<?php

namespace App\Services\Sheet;

use App\Models\BookingPayment;
use App\Models\Setting;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Refund;
use App\Models\Sheet\RefundSource;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refunds on the Daily Sheet (money paid back to a guest).
 *
 * A refund is stored as a negative payment allocated to the stay, so paid, due, the day close, the dashboard and the Google Sheet all follow
 * without knowing about refunds. The cs_refunds row keeps the reason, the date and who did it; cs_refund_sources says which payments the money
 * came out of, which is what stops a payment being refunded for more than it was. A refund with no payment picked has no sources (free amount).
 */
class Refunds
{
    /**
     * The payments of a stay that money can still be paid back from, oldest first: what the guest paid on each (the part allocated to this stay
     * when a company paid for several), what was already refunded from it, and what is left.
     *
     * @return Collection<int, array{id:int, paid_on:string, method:string, method_label:string, reference:string, paid:float, refunded:float, left:float}>
     */
    public function refundable(Stay $stay): Collection
    {
        $allocs = PaymentAllocation::where('stay_id', $stay->id)->where('amount', '>', 0)->with('payment')->get()
            ->filter(fn ($a) => $a->payment && !$a->payment->isRefund())
            ->groupBy('payment_id');
        if ($allocs->isEmpty()) {
            return collect();
        }
        $refunded = RefundSource::whereIn('payment_id', $allocs->keys())
            ->whereHas('refund', fn ($q) => $q->where('stay_id', $stay->id))
            ->selectRaw('payment_id, SUM(amount) AS n')->groupBy('payment_id')->pluck('n', 'payment_id');

        return $allocs->map(function ($group, $id) use ($refunded) {
            $p = $group->first()->payment;
            $paid = round((float) $group->sum('amount'), 2);
            $back = round((float) ($refunded[$id] ?? 0), 2);

            return [
                'id' => (int) $id, 'paid_on' => $p->paid_on->toDateString(), 'method' => (string) $p->method, 'method_label' => $p->methodLabel(),
                'reference' => collect([$p->reference, $p->bank_name])->filter()->unique()->implode(' · '),
                'paid' => $paid, 'refunded' => $back, 'left' => round(max(0, $paid - $back), 2),
            ];
        })->sortBy([['paid_on', 'asc'], ['id', 'asc']])->values();
    }

    /** What the Refund dialogue is given for a stay (a button's data-refund). */
    public function config(Stay $stay): array
    {
        return [
            'action'   => route('admin.sheet.refunds.store', $stay),
            'ref'      => $stay->guest_name . ' · room ' . ($stay->room->number ?? '?'),
            'stay'     => $stay->id,
            'guest'    => $stay->guest_name,   // "Received by" starts with the guest's name
            'payments' => $this->refundable($stay)->all(),
        ];
    }

    /**
     * Pay money back. Splits the amount over the chosen payments oldest first, never past what is left on each (the caller has already checked
     * the amount against that), puts the REFUND status on the guest, and returns the refund. `$proof` is the stored proof columns, if one was sent.
     *
     * @param  int[]  $paymentIds  payments of this stay to take it from; empty = a free amount
     */
    public function record(Stay $stay, float $amount, array $paymentIds, string $method, string $on, string $reason, array $proof = [], ?int $by = null, array $paid = [], array $receipt = []): Refund
    {
        return DB::transaction(function () use ($stay, $amount, $paymentIds, $method, $on, $reason, $proof, $by, $paid, $receipt) {
            $amount = round($amount, 2);
            $rows = $this->refundable($stay)->whereIn('id', $paymentIds)->values();

            // `$paid` = what the method asks for (see paymentFields()): the voucher / cheque number etc. in `reference`, `bank_name`, `account_holder` and `details`.
            $money = Payment::create($proof + [
                'amount' => -$amount, 'paid_on' => $on, 'method' => $method, 'reference' => $paid['reference'] ?? 'Refund',
                'bank_name' => $paid['bank_name'] ?? null, 'account_holder' => $paid['account_holder'] ?? null, 'details' => $paid['details'] ?? null,
                'notes' => Str::limit($reason, 250, ''), 'created_by' => $by,
            ]);
            $money->allocations()->create(['stay_id' => $stay->id, 'amount' => -$amount]);

            // `$receipt` = who took the money and their signature (see validSignature()): the hotel's record that it was handed over.
            $refund = Refund::create([
                'stay_id' => $stay->id, 'payment_id' => $money->id, 'amount' => $amount, 'refunded_on' => $on, 'reason' => $reason, 'created_by' => $by,
                'received_by' => $receipt['by'] ?? null, 'signature' => $receipt['signature'] ?? null,
            ]);
            $left = $amount;
            foreach ($rows as $r) {
                $take = round(min($left, $r['left']), 2);
                if ($take > 0.004) {
                    $refund->sources()->create(['payment_id' => $r['id'], 'amount' => $take]);
                    $left = round($left - $take, 2);
                }
            }

            // The row now shows REFUND (until the next payment or a status picked by hand).
            if ($st = Status::withTrigger('refund')) {
                $stay->update(['payment_status_id' => $st->id]);
            }

            return $refund;
        });
    }

    /**
     * The methods of Record payment (BookingPayment::METHODS: same fields, same keys, so what is kept and searched is the same) worded for money
     * going out: cash asks for the receipt / expense voucher given to the guest, a cheque for its number and who it was issued to.
     */
    public static function methods(): array
    {
        $words = [
            'cash'          => ['hint' => 'The receipt or expense voucher given to the guest for this money. Its number can be used only once.',
                                'fields' => ['voucher_number' => 'Receipt / expense voucher number']],
            'cheque'        => ['hint' => 'The cheque the hotel issued to the guest. Copy these from it and attach a photo or scan of it as the proof.',
                                'fields' => ['cheque_number' => 'Cheque number', 'bank_name' => 'Bank it is drawn on', 'account_owner' => 'Issued to (name on the cheque)', 'cheque_date' => 'Cheque date']],
            'card'          => ['hint' => 'From the card terminal slip of the refund.',
                                'fields' => ['auth_code' => 'Authorisation code of the refund']],
            'virtual_card'  => ['hint' => 'From the confirmation of the refund.',
                                'fields' => ['card_holder' => 'Card holder name (paid back to)']],
            'bank_transfer' => ['hint' => 'From the transfer slip or the bank statement.',
                                'fields' => ['received_into' => 'Paid from (our account)', 'sender_name' => 'Paid to (account holder)', 'sender_bank' => 'Their bank']],
            'other'         => ['hint' => 'Anything else, e.g. mobile money. Attach the document that shows it as the proof.',
                                'fields' => ['note' => 'How was it paid back?']],
        ];
        $out = BookingPayment::METHODS;
        foreach ($words as $m => $w) {
            $out[$m]['hint'] = $w['hint'];
            foreach ($w['fields'] as $key => $label) {
                $out[$m]['fields'][$key]['label'] = $label;
            }
        }

        return $out;
    }

    /** The drawn signature: a PNG data URL that really decodes to an image and is not huge. */
    public static function validSignature(?string $value): bool
    {
        if (!is_string($value) || !preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$#', $value, $m)) {
            return false;
        }
        $bin = base64_decode($m[1], true);
        $info = $bin === false || strlen($bin) > 300000 ? false : @getimagesizefromstring($bin);

        return $info !== false && $info[2] === IMAGETYPE_PNG && $info[0] > 0 && $info[1] > 0;
    }

    /** "details.cheque_number" => "cheque number" for the validation messages, in the refund wording. */
    public static function attributeNames(string $method): array
    {
        $out = [];
        foreach (self::methods()[$method]['fields'] ?? [] as $key => $f) {
            $out["details.$key"] = mb_strtolower($f['label']);
        }

        return $out;
    }

    /** What the method's fields were given, as the payment's own columns: the main number / bank / holder for search, and every field in `details`. */
    public static function paymentFields(string $method, array $input): array
    {
        $columns = ['reference' => null, 'bank_name' => null, 'account_holder' => null];
        $details = [];
        foreach (BookingPayment::METHODS[$method]['fields'] ?? [] as $key => $f) {
            $v = trim((string) ($input[$key] ?? ''));
            $details[$key] = $v === '' ? null : $v;
            if (!empty($f['column']) && $v !== '') {
                $columns[$f['column']] = mb_substr($v, 0, $f['column'] === 'reference' ? 120 : 160);
            }
        }

        return $columns + ['details' => $details];
    }

    /** A payment was recorded: the row goes back to the DUE / PAID the sheet works out (or to the payment status the payment was recorded under). */
    public static function afterPayment(Stay $stay, ?Status $under = null): void
    {
        if ($stay->payment_status_id || $under) {
            $stay->update(['payment_status_id' => $under?->id]);
        }
    }

    public static function money($v): string
    {
        return Setting::get('currency_symbol', '$') . number_format((float) $v, 2);
    }
}
