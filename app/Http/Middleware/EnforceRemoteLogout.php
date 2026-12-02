<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * EnforceRemoteLogout
 *
 * Terminates any active web session (including "Remember Me" sessions)
 * if a System Administrator has triggered a remote force-logout for the user.
 */
class EnforceRemoteLogout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();
            $loginAt = (int) $request->session()->get('clacts_login_at', 0);

            if ($user->force_logout_at) {
                $forceTimestamp = $user->force_logout_at->timestamp;
                if ($loginAt === 0 || $loginAt < $forceTimestamp) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    if ($request->expectsJson()) {
                        return response()->json([
                            'message' => 'Your session was remotely terminated by the System Administrator.',
                        ], 401);
                    }

                    return redirect()->route('login')->with(
                        'warning',
                        'Your session was remotely terminated by the System Administrator. Please sign in again.'
                    );
                }
            } elseif ($loginAt === 0) {
                $request->session()->put('clacts_login_at', time());
            }
        }

        return $next($request);
    }
}
