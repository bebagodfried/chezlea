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
        $filters = $request->validated();
        $user    = $request->user();
        if ($user?->canOperateCash()) {
            $filters['cashier_id']     = $user->id;
            $filters['server_id']      = null;
            $filters['scoped_to_user'] = true;
        }

        return $exports->download($filters);
    }
}
