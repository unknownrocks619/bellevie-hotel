<?php

namespace App\Http\Middleware;

use App\Models\Sheet\DoorDevice;
use App\Services\Sheet\DoorCards;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The reader program's sign-in: "Authorization: Bearer <token>", looked up by its hash among the readers that are not revoked.
 * A local copy of the system (config/doorcards.php) answers 403 switched_off before looking at the token, so a developer's computer never
 * takes data from the hotel's real reader.
 */
class DoorDeviceAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!DoorCards::enabled()) {
            return response()->json(['ok' => false, 'error' => 'switched_off'], 403);
        }
        $token = (string) $request->bearerToken();
        $device = $token !== '' ? DoorDevice::findByToken($token) : null;
        if (!$device) {
            return response()->json(['ok' => false, 'error' => 'bad_token'], 401);
        }
        $request->attributes->set('door_device', $device);

        return $next($request);
    }
}
