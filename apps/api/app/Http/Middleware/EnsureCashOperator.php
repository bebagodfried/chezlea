<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCashOperator
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->canOperateCash(), 403, 'Les opérations de caisse sont réservées aux caissiers sans rôle administrateur ou superviseur.');

        return $next($request);
    }
}
