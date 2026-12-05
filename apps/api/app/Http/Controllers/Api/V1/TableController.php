<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTableRequest;
use App\Http\Resources\TableResource;
use App\Models\Table;
use Illuminate\Http\JsonResponse;

class TableController extends Controller
{
    public function store(StoreTableRequest $request): JsonResponse
    {
        $record = Table::query()->create($request->validated());

        return new JsonResponse(new TableResource($record), 201);
    }

    public function index(): JsonResponse
    {
        $tables = Table::query()->orderBy('id')->get();

        return new JsonResponse(data: TableResource::collection($tables));
    }
}
