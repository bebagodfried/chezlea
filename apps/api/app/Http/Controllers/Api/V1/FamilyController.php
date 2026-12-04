<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\FamilyResource;
use App\Models\Familly;
use Illuminate\Http\JsonResponse;

class FamilyController extends Controller
{
    public function index(): JsonResponse
    {
        $families = Familly::query()->orderBy('name')->get();

        return new JsonResponse(data: FamilyResource::collection($families));
    }
}
