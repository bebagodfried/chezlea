<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\SyncProtocol;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureReplicaReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('sync.mode') === 'replica' && $request->path() !== ltrim(SyncProtocol::PATH, '/')) {
            $authentication = $request->is('api/v1/auth/*') && ! $request->is('api/v1/auth/register');
            $receipt        = $request->is('api/v1/encaissements/*/recu');
            if ((! $request->isMethodSafe() && ! $authentication) || $receipt) {
                return response()->json(['message' => 'Le serveur distant est en lecture seule.', 'code' => 'replica_read_only'], 403);
            }
        }

        return $next($request);
    }
}
