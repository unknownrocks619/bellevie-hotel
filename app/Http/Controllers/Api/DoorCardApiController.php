<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sheet\DoorDevice;
use App\Services\Sheet\DoorCardIngest;
use App\Services\Sheet\DoorCards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * What the reader program on the front-desk PC calls (contract: tools/doorcards-reader/CONTRACT.md). Signed in by DoorDeviceAuth.
 * It only ever hands data TO the server: nothing here tells the reader, BTLock or a door to do anything.
 */
class DoorCardApiController extends Controller
{
    /** The setup screen's "Test server": is the token good, and how often does the server want to be told. */
    public function ping(Request $request): JsonResponse
    {
        /** @var DoorDevice $device */
        $device = $request->attributes->get('door_device');

        return response()->json([
            'ok'               => true,
            'name'             => $device->name,
            'started'          => $device->isStarted(),   // false until "Start integration" is pressed on the server: snapshots are refused (409 not_started)
            'server_time_utc'  => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'hotel_timezone'   => DoorCards::timezone(),
            'interval_seconds' => DoorCards::intervalSeconds(),
        ]);
    }

    /** One poll of the reader: the doors and cards it read, a heartbeat when nothing changed, or the reason it could not read BTLock. */
    public function snapshot(Request $request, DoorCardIngest $ingest): JsonResponse
    {
        // Nothing is taken from a reader until a person has pressed "Start integration" for it (Door cards > Set up).
        if (!$request->attributes->get('door_device')->isStarted()) {
            return response()->json(['ok' => false, 'error' => 'not_started', 'message' => 'Start integration has not been pressed for this reader yet.'], 409);
        }

        $time = ['nullable', 'date_format:Y-m-d\TH:i:s'];
        $v = Validator::make($request->json()->all(), [
            'state'                   => ['required', 'in:ok,error'],
            'heartbeat'               => ['nullable', 'boolean'],
            'error'                   => ['nullable', 'string', 'max:500'],
            'agent_version'           => ['nullable', 'string', 'max:20'],
            'computer'                => ['nullable', 'string', 'max:60'],
            'engine'                  => ['nullable', 'in:access,sqlserver'],
            'window_days'             => ['nullable', 'integer', 'min:1', 'max:400'],
            'sent_at_utc'             => ['nullable', 'string', 'max:40'],
            'part'                    => ['nullable', 'integer', 'min:1'],
            'parts'                   => ['nullable', 'integer', 'min:1'],
            'doors'                   => ['nullable', 'array', 'max:3000'],
            'doors.*.door_id'         => ['required', 'string', 'max:40'],
            'doors.*.door_name'       => ['nullable', 'string', 'max:80'],
            'cards'                   => ['nullable', 'array', 'max:2000'],
            'cards.*.card_no'         => ['required', 'integer', 'min:0'],
            'cards.*.card_type'       => ['nullable', 'string', 'max:8'],
            'cards.*.door_id'         => ['nullable', 'string', 'max:40'],
            'cards.*.inner_doors'     => ['nullable', 'string', 'max:200'],   // the doors the card also opens: optional (older readers and older BTLock versions send none)
            'cards.*.common_doors'    => ['nullable', 'string', 'max:200'],
            'cards.*.begin_time'      => $time,
            'cards.*.end_time'        => $time,
            'cards.*.issued_time'     => $time,
            'cards.*.disabled_time'   => $time,
            'cards.*.card_status'     => ['nullable', 'integer', 'min:-32768', 'max:32767'],
            'cards.*.issuer_id'       => ['nullable', 'string', 'max:60'],
            'cards.*.disabler_id'     => ['nullable', 'string', 'max:60'],
            'cards.*.computer_name'   => ['nullable', 'string', 'max:80'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'error' => 'bad_payload', 'message' => $v->errors()->first()], 422);
        }

        $result = $ingest->handle($request->attributes->get('door_device'), $v->validated(), $request->ip());

        return response()->json(['ok' => true] + $result);
    }
}
