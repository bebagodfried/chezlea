<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTableRequest;
use App\Http\Requests\UpdateTableRequest;
use App\Http\Resources\TableResource;
use App\Models\Table;
use App\Services\CatalogDefinitionService;
use Illuminate\Http\JsonResponse;

class TableController extends Controller
{
    public function store(StoreTableRequest $request, CatalogDefinitionService $catalog): JsonResponse
    {
        return new JsonResponse(new TableResource($catalog->save(new Table, $request->validated(), $request->user())), 201);
    }

    public function update(UpdateTableRequest $request, Table $table, CatalogDefinitionService $catalog): JsonResponse
    {
        return new JsonResponse(new TableResource($catalog->save($table, $request->validated(), $request->user())));
    }

    public function index(): JsonResponse
    {
        return new JsonResponse(data: TableResource::collection(Table::query()->orderBy('id')->get()));
    }
}
