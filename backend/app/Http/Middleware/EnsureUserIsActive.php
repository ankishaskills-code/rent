<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Blocks suspended accounts and accounts pending deletion from using authenticated APIs. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            $token = $user->currentAccessToken();
            if ($token instanceof \Laravel\Sanctum\PersonalAccessToken) {
                $token->delete();
            }

            return response()->json([
                'message' => $user->status === 'suspended'
                    ? 'Your account has been suspended. Contact support.'
                    : 'This account is scheduled for deletion.',
                'code' => 'account_'.$user->status,
            ], 403);
        }

        return $next($request);
    }
}
