<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\SessionCaisse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCashSessionOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->hasRole('caissier') && ! $request->is('api/v1/caisse', 'api/v1/caisse/ouvrir') && ! SessionCaisse::query()->where('user_id', $user->id)->whereNull('cloturee_le')->exists()) {
            return response()->json(['message' => 'Ouvrez votre caisse avant de continuer.', 'code' => 'cash_session_required'], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
