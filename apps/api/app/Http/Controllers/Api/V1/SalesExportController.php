<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalesExportRequest;
use App\Services\SalesExportService;
use Symfony\Component\HttpFoundation\Response;

class SalesExportController extends Controller
{
    public function __invoke(SalesExportRequest $request, SalesExportService $exports): Response
    {
        return $exports->download($request->validated());
    }
}
