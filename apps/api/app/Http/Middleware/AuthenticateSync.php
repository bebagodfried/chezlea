<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\SyncProtocol;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateSync
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('sync.mode') === 'replica', 404);
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > (int) config('sync.max_bytes'), 413);
        $source    = (string) $request->header('X-Sync-Source');
        $timestamp = (string) $request->header('X-Sync-Timestamp');
        $signature = (string) $request->header('X-Sync-Signature');
        abort_unless(Str::isUuid($source) && $source === config('sync.receive_source_uuid'), 401);
        abort_unless(preg_match('/\A[0-9]{10}\z/', $timestamp) && abs(now()->timestamp - (int) $timestamp) <= (int) config('sync.clock_skew_seconds'), 401);
        try {
            $expected = SyncProtocol::signature($request->getContent(), $source, $timestamp);
        } catch (RuntimeException) {
            abort(503);
        }
        abort_unless(hash_equals($expected, $signature), 401);

        return $next($request);
    }
}
