<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks sheet music and audio until the user has accepted the terms of use.
 * Browser navigations go to the dashboard, which shows the agreement dialog.
 */
class EnsureLegalAgreementAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->hasAcceptedLegalAgreement()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('You must accept the terms of use first.'),
            ], 403);
        }

        return redirect('/');
    }
}
