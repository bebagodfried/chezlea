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
        return new JsonResponse($reports->report($request->validated()));
    }
}
