<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReplicaOverviewRequest;
use App\Services\ReplicaOverviewService;
use Illuminate\Http\JsonResponse;

class ReplicaOverviewController extends Controller
{
    public function __invoke(ReplicaOverviewRequest $request, ReplicaOverviewService $overview): JsonResponse
    {
        return response()->json(config('sync.mode') === 'replica' ? $overview->read($request->validated()) : ['mode' => config('sync.mode')])->header('Cache-Control', 'private, no-store');
    }
}
