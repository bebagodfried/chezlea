<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFamilyRequest;
use App\Http\Resources\FamilyResource;
use App\Models\Familly;
use App\Services\CatalogDefinitionService;
use Illuminate\Http\JsonResponse;

class FamilyController extends Controller
{
    public function index(): JsonResponse
    {
        return new JsonResponse(data: FamilyResource::collection(Familly::query()->withCount('articles')->orderBy('name')->orderBy('id')->get()));
    }

    public function store(StoreFamilyRequest $request, CatalogDefinitionService $catalog): JsonResponse
    {
        $family = $catalog->save(new Familly, $request->validated(), $request->user());

        return new JsonResponse(new FamilyResource($family->loadCount('articles')), 201);
    }

    public function update(StoreFamilyRequest $request, Familly $family, CatalogDefinitionService $catalog): JsonResponse
    {
        $family = $catalog->save($family, $request->validated(), $request->user());

        return new JsonResponse(new FamilyResource($family->loadCount('articles')));
    }
}
