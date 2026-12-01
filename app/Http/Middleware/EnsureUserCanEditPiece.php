<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Editors need `edit muziekstukken` for the piece edit form and update, because the
 * controller gives them every field. A dirigent passes on role alone: the controller
 * limits them to speelperiodes, which `edit speelperiode` governs.
 */
class EnsureUserCanEditPiece
{
    public function handle(Request $request, Closure $next): Response
    {
        if (array_intersect(['admin', 'muziekbeheer'], session('roles', []))) {
            abort_unless($request->user()?->can('edit muziekstukken'), 403);
        }

        return $next($request);
    }
}
