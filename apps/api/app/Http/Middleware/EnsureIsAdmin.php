<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasRole(Role::Admin->value)) {
            return response()->json(
                [
                    'message' => __('auth.not_admin'),
                ],
                Response::HTTP_FORBIDDEN,
            );
        }

        return $next($request);
    }
}
