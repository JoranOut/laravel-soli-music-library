<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Roles and assignments are only trusted when they came from a fresh OIDC login.
 * An authenticated user whose session lacks them, or whose stored claims were
 * cleared by the assignment webhook, is logged out and sent back through the provider.
 */
class EnsureSessionHasRoles
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $request->is('auth/*')) {
            return $next($request);
        }

        if ($request->session()->has('roles') && $user->oidc_roles !== null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(401);
        }

        if ($request->header('X-Inertia')) {
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return Inertia::location(route('login'));
        }

        return $request->isMethod('GET')
            ? redirect()->guest(route('login'))
            : redirect()->route('login');
    }
}
