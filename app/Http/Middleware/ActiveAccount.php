<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class ActiveAccount
{
    public function handle(Request $request, Closure $next)
    {
        $roleChanged = $request->hasSession() && $request->session()->has('signed_role')
            && $request->session()->get('signed_role') !== $request->user()->role;
        $version = (int) $request->user()->session_version;
        $expired = $request->hasSession() && !auth('web')->viaRemember()
            && (int) $request->session()->get('session_version', 0) !== $version;
        if ($request->user()->status !== 'active' || $roleChanged || $expired) {
            if ($request->hasSession()) {
                auth('web')->logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            return response()->json(['message' => 'Account unavailable.'], 403);
        }

        if ($request->hasSession() && !$request->session()->has('signed_role')) {
            $request->session()->put('signed_role', $request->user()->role);
        }
        if ($request->hasSession()) {
            $request->session()->put('session_version', $version);
        }
        return $next($request);
    }
}
