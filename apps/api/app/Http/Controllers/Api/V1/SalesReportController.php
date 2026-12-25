<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalesReportRequest;
use App\Services\SalesReportService;
use Illuminate\Http\JsonResponse;

class SalesReportController extends Controller
{
    public function __invoke(SalesReportRequest $request, SalesReportService $reports): JsonResponse
    {
        $filters = $request->validated();
        $user    = $request->user();
        if ($user?->canOperateCash()) {
            $filters['cashier_id']     = $user->id;
            $filters['server_id']      = null;
            $filters['scoped_to_user'] = true;
        }

        return new JsonResponse($reports->report($filters));
    }
}
