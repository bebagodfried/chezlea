<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->email_verified_at) {
            return response()->json(
                [
                    'message' => __('auth.email_not_verified'),
                ],
                Response::HTTP_FORBIDDEN,
            );
        }

        return $next($request);
    }
}
