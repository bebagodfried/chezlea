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
        $table = $catalog->save(new Table, $request->validated(), $request->user());

        return new JsonResponse(new TableResource(Table::query()->withOpenOrdersCount()->findOrFail($table->id)), 201);
    }

    public function update(UpdateTableRequest $request, Table $table, CatalogDefinitionService $catalog): JsonResponse
    {
        $catalog->save($table, $request->validated(), $request->user());

        return new JsonResponse(new TableResource(Table::query()->withOpenOrdersCount()->findOrFail($table->id)));
    }

    public function index(): JsonResponse
    {
        return new JsonResponse(data: TableResource::collection(Table::query()->withOpenOrdersCount()->orderBy('id')->get()));
    }
}
