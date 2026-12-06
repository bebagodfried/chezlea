<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSupervisorReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->hasRole('superviseur') && (! $request->isMethodSafe() || $request->is('api/v1/encaissements/*/recu'))) {
            return response()->json(['message' => 'Le superviseur dispose uniquement d’un accès en lecture.', 'code' => 'supervisor_read_only'], 403);
        }

        return $next($request);
    }
}
