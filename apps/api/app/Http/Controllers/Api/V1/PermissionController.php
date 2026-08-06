<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePermissionRequest;
use App\Http\Requests\UpdatePermissionRequest;
use App\Http\Resources\PermissionResource;
use App\UseCases\CreatePermissionUseCase;
use App\UseCases\DeletePermissionUseCase;
use App\UseCases\ListPermissionsUseCase;
use App\UseCases\UpdatePermissionUseCase;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class PermissionController extends Controller
{
    public function __construct(
        private readonly ListPermissionsUseCase $listPermissionsUseCase,
        private readonly CreatePermissionUseCase $createPermissionUseCase,
        private readonly UpdatePermissionUseCase $updatePermissionUseCase,
        private readonly DeletePermissionUseCase $deletePermissionUseCase,
    ) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(
            data  : PermissionResource::collection($this->listPermissionsUseCase->execute()),
            status: Response::HTTP_OK,
        );
    }

    public function store(StorePermissionRequest $request): JsonResponse
    {
        $permission = $this->createPermissionUseCase->execute($request->input('name'));

        return new JsonResponse(
            data  : new PermissionResource($permission),
            status: Response::HTTP_CREATED,
        );
    }

    public function update(UpdatePermissionRequest $request, int $permission): JsonResponse
    {
        $updated = $this->updatePermissionUseCase->execute($permission, $request->input('name'));

        return new JsonResponse(
            data  : new PermissionResource($updated),
            status: Response::HTTP_OK,
        );
    }

    public function destroy(int $permission): JsonResponse
    {
        $this->deletePermissionUseCase->execute($permission);

        return new JsonResponse(status: Response::HTTP_NO_CONTENT);
    }
}
