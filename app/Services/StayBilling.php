<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Sheet\Stay;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What is billed and what is left on a daily-sheet stay, and which invoice money counts on.
 *
 * A stay can be on several invoices (its own and a company's collated one). Each link remembers the room days and the
 * amount of each charge it billed, in sheet prices, so the next invoice takes only the rest: later days, new charges and
 * the increase of a charge that went up (the Google Sheet keeps one charge per kind and raises its amount).
 */
class StayBilling
{
    /** @return array{days: int, room: float, charges: array<int, float>} */
    public function billed(Stay $s): array
    {
        $s->loadMissing('invoices');
        $days = 0;
        $room = 0.0;
        $charges = [];
        foreach ($s->invoices as $i) {
            $days += (int) $i->pivot->days;
            $room += (float) $i->pivot->room_amount;
            foreach (json_decode($i->pivot->charges ?? '[]', true) ?: [] as $id => $amount) {
                $charges[$id] = round(($charges[$id] ?? 0) + (float) $amount, 2);
            }
        }

        return ['days' => $days, 'room' => round($room, 2), 'charges' => $charges];
    }

    /**
     * What no invoice has billed yet, in sheet prices. $upTo limits the room days only (default today).
     *
     * @return array{days: int, from: ?Carbon, to: ?Carbon, room: float, charges: list<array<string, mixed>>, total: float}
     */
    public function unbilled(Stay $s, ?Carbon $upTo = null): array
    {
        $none = ['days' => 0, 'from' => null, 'to' => null, 'room' => 0.0, 'charges' => [], 'total' => 0.0];
        if (!in_array($s->status, ['in_house', 'checked_out'], true)) {
            return $none;
        }
        $billed = $this->billed($s);
        $upTo = $upTo && $upTo->lt(today()) ? $upTo->copy()->startOfDay() : today();

        $days = max(0, $s->days($upTo) - $billed['days']);
        $from = $days ? $s->arrival_date->copy()->addDays($billed['days'])->startOfDay() : null;
        $room = round($days * (float) $s->rate, 2);

        $charges = [];
        foreach ($s->charges as $c) {
            $done = $billed['charges'][$c->id] ?? 0.0;
            $left = round((float) $c->amount - $done, 2);
            if ($c->charged_on->gt(today()) || $left <= 0.004) {
                continue;
            }
            $charges[] = ['id' => $c->id, 'kind' => $c->kind, 'date' => $c->charged_on, 'description' => $c->description, 'amount' => $left, 'partial' => $done > 0];
        }

        return [
            'days'    => $days,
            'from'    => $from,
            'to'      => $from?->copy()->addDays($days - 1),
            'room'    => $room,
            'charges' => $charges,
            'total'   => round($room + array_sum(array_column($charges, 'amount')), 2),
        ];
    }

    /** Where the sheet's figures have moved below, or away from, what was already invoiced. @return list<string> */
    public function warnings(Stay $s): array
    {
        $billed = $this->billed($s);
        $money = fn (float $v) => Setting::get('currency_symbol', '$') . number_format($v, 2);
        $out = [];

        $counted = $s->days(today());
        if ($billed['days'] > $counted) {
            $out[] = "{$billed['days']} days are invoiced but the sheet now counts {$counted}.";
        }
        $now = round($billed['days'] * (float) $s->rate, 2);
        if ($billed['days'] && $billed['room'] > 0.004 && abs($billed['room'] - $now) > 0.004) {
            $out[] = "The rate changed after invoicing: {$billed['days']} days were invoiced at {$money($billed['room'])}, at today's rate they are {$money($now)}.";
        }
        $charges = $s->charges->keyBy('id');
        foreach ($billed['charges'] as $id => $amount) {
            $c = $charges->get($id);
            if (!$c) {
                $out[] = "A charge invoiced at {$money($amount)} has since been removed.";
            } elseif ((float) $c->amount + 0.004 < $amount) {
                $out[] = 'The ' . strtolower(Stay::KINDS[$c->kind]['label'] ?? $c->kind) . ' charge of ' . $c->charged_on->format('d/m') . " was invoiced at {$money($amount)} and is now {$money((float) $c->amount)}.";
            }
        }

        return $out;
    }

    /**
     * How much of what the stay has received counts on each of its invoices (invoice id => amount). Money recorded against
     * an invoice goes there first; everything else pays the oldest invoice first. No invoice takes more than its amount.
     *
     * @return array<int, float>
     */
    public function paidByInvoice(Stay $s): array
    {
        $s->loadMissing('invoices', 'allocations.payment');
        $invoices = $this->oldestFirst($s);
        $due = $invoices->mapWithKeys(fn (Invoice $i) => [$i->id => (float) $i->pivot->amount])->all();
        $out = array_fill_keys(array_keys($due), 0.0);

        $free = 0.0;
        foreach ($s->allocations as $a) {
            if (!$a->payment || $a->payment->paid_on->gt(today())) {
                continue;
            }
            $amount = (float) $a->amount;
            $id = $a->payment->invoice_id;
            if ($id && isset($out[$id])) {
                $take = max(0.0, min($amount, $due[$id] - $out[$id]));
                $out[$id] += $take;
                $amount -= $take;
            }
            $free += $amount;
        }
        foreach ($out as $id => $have) {
            $take = max(0.0, min($free, $due[$id] - $have));
            $out[$id] = round($have + $take, 2);
            $free -= $take;
        }

        return $out;
    }

    /** The stay's invoices that still ask for money, oldest first. @return Collection<int, array{id: int, number: string, remaining: float}> */
    public function openInvoices(Stay $s): Collection
    {
        $paid = $this->paidByInvoice($s);

        return $this->oldestFirst($s)
            ->map(fn (Invoice $i) => ['id' => $i->id, 'number' => $i->displayNumber(), 'remaining' => max(0.0, round((float) $i->pivot->amount - $paid[$i->id], 2))])
            ->filter(fn (array $r) => $r['remaining'] > 0.004)->values();
    }

    /**
     * Issue one of the guest's own invoices for what is ticked and not billed yet: the room days up to `upto` (when
     * `room`) and the charges in `charge_ids`. Sheet prices are without TVA unless `prices_include_tax`.
     *
     * @throws ValidationException (bag "stayInvoice")
     */
    public function issue(Stay $stay, array $data, User $user): Invoice
    {
        return DB::transaction(function () use ($stay, $data, $user) {
            $s = Stay::whereKey($stay->id)->lockForUpdate()->firstOrFail();
            $s->load(['company', 'room.building', 'charges', 'invoices']);
            $company = $s->company;
            $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message])->errorBag('stayInvoice');

            if (!in_array($s->status, ['in_house', 'checked_out'], true)) {
                $fail('items', 'Only a guest who is in the house or has checked out can be invoiced.');
            }
            if ($company && $company->invoice_type === 'collate') {
                $fail('items', "{$company->name} is invoiced by collated invoice only. Add this guest to the company's invoice from its statement.");
            }
            $u = $this->unbilled($s, !empty($data['upto']) ? Carbon::parse($data['upto']) : null);
            $days = !empty($data['room']) ? $u['days'] : 0;
            $ticked = array_map('intval', $data['charge_ids'] ?? []);
            $charges = array_values(array_filter($u['charges'], fn ($c) => in_array($c['id'], $ticked, true)));
            if (!$days && !$charges) {
                $fail('items', 'Nothing to invoice: tick room days or a charge that has not been invoiced yet.');
            }

            $exempt = (bool) ($company?->tax_exempt && $company->taxExemptionReady());
            if ($exempt && empty($data['exempt_consent'])) {
                $fail('exempt_consent', 'Confirm that the payment for this tax-exempt stay is made through the company\'s billing.');
            }
            $rate = app(CollatedInvoice::class)->stayTaxRate($company);
            $gross = !empty($data['prices_include_tax']) && $rate > 0;
            $net = fn (float $v) => $gross ? round($v / (1 + $rate / 100), 2) : round($v, 2);
            $tax = fn (float $v) => $gross ? round($v - $net($v), 2) : round($v * $rate / 100, 2);
            $room = 'Room ' . $s->room->number . ' · ' . $s->room->building->tabLabel();

            $items = [];
            $sheet = [];   // the same lines in sheet prices
            $dates = [];
            if ($days) {
                $from = $u['from'];
                $to = $from->copy()->addDays($days - 1);
                // A guest who has left is billed by nights up to the day they checked out (15 Dec – 16 Dec is 1 night); a stay still running is billed by days.
                $byNights = !Stay::inclusiveDays() || ($s->countsNights() && $to->copy()->addDay()->gte($s->checked_out_on));
                $leaves = $byNights ? $to->copy()->addDay() : $to;
                $value = round($days * (float) $s->rate, 2);
                $items[] = [
                    'category' => 'room', 'description' => 'Accommodation · ' . $room, 'dates' => $this->span($from, $leaves),
                    'qty_label' => $days . ' ' . \Illuminate\Support\Str::plural($byNights ? 'night' : 'day', $days),
                    'quantity' => 1.0, 'duration' => (float) $days,
                    'unit_price' => $gross ? round((float) $s->rate / (1 + $rate / 100), 4) : (float) $s->rate, 'amount' => $net($value),
                ];
                $sheet[] = $value;
                $dates = [$from, $leaves];
            }
            foreach ($charges as $c) {
                $items[] = [
                    'category' => $c['kind'], 'charge_id' => $c['id'],
                    'description' => (Stay::KINDS[$c['kind']]['label'] ?? ucfirst($c['kind'])) . ($c['description'] ? ' · ' . $c['description'] : ''),
                    'dates' => $c['date']->format('d M Y'), 'qty_label' => '',
                    'quantity' => 1.0, 'duration' => 1.0, 'unit_price' => $net($c['amount']), 'amount' => $net($c['amount']),
                ];
                $sheet[] = $c['amount'];
                $dates[] = $c['date'];
            }
            $subtotal = round(array_sum(array_map($net, $sheet)), 2);
            $vat = round(array_sum(array_map($tax, $sheet)), 2);
            $number = $data['normalisee_number'] ?? null;

            $invoice = Invoice::create([
                'type'                => 'stay',
                'company_id'          => $company?->id,
                'period_from'         => collect($dates)->min()->toDateString(),
                'period_to'           => collect($dates)->max()->toDateString(),
                'issue_date'          => $data['issue_date'],
                'items'               => $items,
                'subtotal'            => $subtotal,
                'discount'            => 0,
                'service_charge_rate' => 0,
                'service_charge'      => 0,
                'tax_rate'            => $rate,
                'tax'                 => $vat,
                'tax_label'           => Setting::vatLabel(),
                'tax_exempt'          => $exempt,
                'exempt_consent_by'   => $exempt ? $user->id : null,
                'exempt_consent_at'   => $exempt ? now() : null,
                'total'               => round($subtotal + $vat, 2),
                'notes'               => $data['notes'] ?? null,
                'terms'               => $data['terms'] ?? null,
                'normalisee_number'   => $number,
                'normalisee_date'     => $number ? ($data['normalisee_date'] ?? $data['issue_date']) : null,
                'normalisee_by'       => $number ? $user->id : null,
                'normalisee_at'       => $number ? now() : null,
                'created_by'          => $user->id,
                'company_snapshot'    => $company?->snapshot(),
                'booking_snapshot'    => [
                    'stay_id' => $s->id, 'name' => $s->displayName(), 'email' => $s->guest_email, 'phone' => $s->guest_phone, 'room' => $room,
                    'arrival' => $s->arrival_date->toDateString(), 'departure' => ($s->checked_out_on ?? $s->planned_departure)?->toDateString(),
                ],
            ]);
            $invoice->stays()->attach($s->id, [
                'amount'      => $invoice->total,
                'days'        => $days,
                'room_amount' => round($days * (float) $s->rate, 2),
                'charges'     => json_encode((object) array_column($charges, 'amount', 'id')),
            ]);

            return $invoice;
        });
    }

    private function span(Carbon $from, Carbon $to): string
    {
        return $from->isSameDay($to) ? $to->format('d M Y') : $from->format('d M') . ' – ' . $to->format('d M Y');
    }

    private function oldestFirst(Stay $s): Collection
    {
        return $s->invoices->sortBy([['issue_date', 'asc'], ['id', 'asc']])->values();
    }
}
