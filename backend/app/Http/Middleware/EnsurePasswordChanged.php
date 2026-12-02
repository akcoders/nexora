<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users signed in with a default or HR-issued password are sent to their profile to choose their own.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->must_change_password
            && $request->isMethod('GET')
            && ! $request->expectsJson()
            && ! $request->routeIs('profile.*', 'password.*', 'logout', 'verification.*')) {
            return redirect()->route('profile.edit')->with('warning', 'You are using a temporary password. Choose your own password to continue.');
        }

        return $next($request);
    }
}
