<?php

namespace App\Http\Middleware;

use App\Services\Devices\DeviceLinks;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Links the signed-in account to the phone the app reports (see DeviceLinks). */
class RecordDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->hasHeader(DeviceLinks::HEADER) && ($user = $request->user('sanctum'))) {
            try {
                DeviceLinks::record($user, $request);
            } catch (\Throwable $e) {
                report($e); // never fail a request because of this
            }
        }

        return $response;
    }
}
