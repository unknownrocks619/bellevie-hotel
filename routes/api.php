<?php

use App\Http\Controllers\Api\DoorCardApiController;
use Illuminate\Support\Facades\Route;

/*
 * Machine-to-machine routes (prefix /api, no session, no CSRF).
 *   door-cards  the reader program on the hotel's front-desk PC (tools/doorcards-reader): Bearer token, see DoorDeviceAuth
 */
Route::prefix('door-cards')->middleware(['throttle:120,1', 'door.device'])->group(function () {
    Route::get('/ping', [DoorCardApiController::class, 'ping'])->name('api.door-cards.ping');
    Route::post('/snapshot', [DoorCardApiController::class, 'snapshot'])->name('api.door-cards.snapshot');
});
