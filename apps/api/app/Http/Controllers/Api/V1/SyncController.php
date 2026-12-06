<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReceiveSyncBatchRequest;
use App\Services\SyncProtocol;
use App\Services\SyncReceiver;
use Illuminate\Http\JsonResponse;

class SyncController extends Controller
{
    public function __invoke(ReceiveSyncBatchRequest $request, SyncReceiver $receiver): JsonResponse
    {
        $batch    = $request->validated();
        $response = response()->json(['schema_version' => 1, 'source_uuid' => $batch['source_uuid'], 'request_sha256' => hash('sha256', $request->getContent()), 'accepted' => $receiver->receive($batch), 'received_at' => now()->toIso8601String()]);
        $response->headers->set('X-Sync-Response-Signature', SyncProtocol::signature($response->getContent(), $batch['source_uuid'], $request->header('X-Sync-Timestamp'), hash('sha256', $request->getContent())));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
