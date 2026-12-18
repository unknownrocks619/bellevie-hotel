<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Services\HistoryRecorder;
use App\Services\Sheet\PaymentSplits;
use App\Services\Sheet\SheetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Splitting one payment between rooms (opt-in extra "Split payments between rooms"): room 101 paid 850, 50 of it belongs to room 202, so 101
 * holds 800 and 202 holds 50 of the SAME payment (one voucher, one proof). Done from the Split button of a payment line on the guest panel;
 * the same can be done while recording (LedgerController::storePayment, "Share with other rooms"). See App\Services\Sheet\PaymentSplits.
 */
class PaymentSplitController extends Controller
{
    use ReturnsToSheet;

    public function __construct(private PaymentSplits $splits) {}

    /**
     * The rooms a payment can be shared with: guests in the house and bookings not checked in yet, like the sheet's floor map.
     *
     * Plain call: every room, {currency, stays: [...]} (what the Record payment dialog loads once). With ?select2=1 it answers a Select2 search box
     * instead, the Split dialog's picker: q (room number or guest name), page, exclude[] (rooms already listed) in; out
     * {results: [{text: "Building · Floor", children: [{id, text, room, guest, company, due}]}], pagination: {more}}, in building, floor, room order.
     * Same route, so the same permission ("Split payments between rooms") covers both.
     */
    public function stays(Request $request, SheetService $sheet): JsonResponse
    {
        $today = today();
        $stays = $sheet->stays($today)->load(['room.building', 'room.floor'])->filter(fn (Stay $s) => in_array($s->status, ['in_house', 'reserved'], true) && $s->room)
            ->sortBy(fn (Stay $s) => $s->room->number, SORT_NATURAL)->values();

        if ($request->boolean('select2')) {
            return $this->picker($request, $stays, $today);
        }

        return response()->json([
            'currency' => Setting::get('currency_symbol', '$'),
            'stays'    => $stays->map(fn (Stay $s) => [
                'id'      => $s->id,
                'room'    => (string) $s->room->number,
                'guest'   => $s->guest_name,
                'company' => $s->company->name ?? 'Individual',
                'due'     => round(max(0, $s->figures($today)['due']), 2),
            ])->all(),
        ])->header('Cache-Control', 'no-store');
    }

    /** The Select2 answer of stays(): matches on room number or guest name, grouped by building and floor, a page at a time. */
    private function picker(Request $request, $stays, $today): JsonResponse
    {
        $perPage = 40;
        $page = max(1, (int) $request->query('page', 1));
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $skip = array_map('strval', (array) $request->query('exclude', []));
        $cur = Setting::get('currency_symbol', '$');

        $hits = $stays
            ->reject(fn (Stay $s) => in_array((string) $s->id, $skip, true))
            ->filter(fn (Stay $s) => $q === '' || str_contains(mb_strtolower((string) $s->room->number), $q) || str_contains(mb_strtolower((string) $s->guest_name), $q))
            ->sort(fn (Stay $a, Stay $b) => [mb_strtolower($a->room->building->name ?? ''), $a->room->floor->number ?? 0] <=> [mb_strtolower($b->room->building->name ?? ''), $b->room->floor->number ?? 0]
                ?: strnatcmp((string) $a->room->number, (string) $b->room->number))
            ->values();
        $slice = $hits->slice(($page - 1) * $perPage, $perPage);

        $groups = $slice->groupBy(fn (Stay $s) => ($s->room->building->name ?? '?') . ' · ' . ($s->room->floor ? $s->room->floor->heading() : '?'))
            ->map(fn ($rows, $label) => [
                'text'     => $label,
                'children' => $rows->map(function (Stay $s) use ($today, $cur) {
                    $due = round(max(0, $s->figures($today)['due']), 2);

                    return [
                        'id'      => $s->id,
                        'text'    => 'Room ' . $s->room->number . ' · ' . $s->guest_name . ($due > 0 ? ' · owes ' . $cur . number_format($due, 2) : ''),
                        'room'    => (string) $s->room->number,
                        'guest'   => $s->guest_name,
                        'company' => $s->company->name ?? null,
                        'due'     => $due,
                        'owes'    => $due > 0 ? $cur . number_format($due, 2) : null,
                    ];
                })->values()->all(),
            ])->values()->all();

        return response()->json(['results' => $groups, 'pagination' => ['more' => $hits->count() > $page * $perPage]])->header('Cache-Control', 'no-store');
    }

    public function config(Payment $payment): JsonResponse
    {
        abort_unless(PaymentSplits::canSplit($payment), 404);

        return response()->json($this->splits->config($payment));
    }

    public function store(Request $request, Payment $payment)
    {
        $data = $request->validate([
            'shares'   => ['required', 'array'],
            'shares.*' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            '_stay'    => ['nullable', 'integer'],
        ]);
        $from = ($id = (int) ($data['_stay'] ?? 0)) ? Stay::with('room')->find($id) : null;
        $from ??= $payment->allocations()->orderBy('id')->first()?->stay;

        try {
            $changes = $this->splits->apply($payment, $data['shares']);
        } catch (\DomainException $e) {
            return $this->backToSheet($request, $from)->with('error', $e->getMessage());
        }
        if (!$changes) {
            return $this->backToSheet($request, $from)->with('success', 'Nothing changed: the payment is shared the same way.');
        }

        $money = fn ($v) => Setting::get('currency_symbol', '$') . number_format((float) $v, 2);
        $what = $money($payment->amount) . ' ' . mb_strtolower($payment->methodLabel()) . ' payment' . ($payment->reference ? ' ' . $payment->reference : '');
        $now = $payment->allocations()->with('stay.room')->orderBy('id')->get()
            ->map(fn ($a) => 'room ' . ($a->stay->room->number ?? '?') . ' ' . $money($a->amount))->implode(', ');

        // One History entry for the room it was done from (the request's own), and one for each other room that gained or lost a share.
        $history = app(HistoryRecorder::class);
        if ($from) {
            $from->loadMissing('room');
            $history->describeAs('Split the ' . $what . ': ' . $now . ' (' . $from->displayName() . ', room ' . ($from->room->number ?? '?') . ')');
            $history->subjectAs($from);
        }
        foreach ($changes as $c) {
            $s = $c['stay'];
            if (!$s || ($from && $s->id === $from->id)) {
                continue;
            }
            $s->loadMissing('room');
            $history->log('sheet', 'edit', 'update', ($c['to'] > 0
                ? 'Share of the ' . $what . ' changed from ' . $money($c['from']) . ' to ' . $money($c['to'])
                : 'The ' . $what . ' is no longer shared with this room (was ' . $money($c['from']) . ')') . ' (' . $s->displayName() . ', room ' . ($s->room->number ?? '?') . ')', $request, $s);
        }

        return $this->backToSheet($request, $from)->with('success', 'The payment is split: ' . $now . '.');
    }
}
