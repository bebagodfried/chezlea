<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\SyncRolePermissionsRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\UseCases\CreateRoleUseCase;
use App\UseCases\DeleteRoleUseCase;
use App\UseCases\ListRolesUseCase;
use App\UseCases\SyncRolePermissionsUseCase;
use App\UseCases\UpdateRoleUseCase;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class RoleController extends Controller
{
    public function __construct(
        private readonly ListRolesUseCase $listRolesUseCase,
        private readonly CreateRoleUseCase $createRoleUseCase,
        private readonly UpdateRoleUseCase $updateRoleUseCase,
        private readonly DeleteRoleUseCase $deleteRoleUseCase,
        private readonly SyncRolePermissionsUseCase $syncRolePermissionsUseCase,
    ) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(
            data  : RoleResource::collection($this->listRolesUseCase->execute()),
            status: Response::HTTP_OK,
        );
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $role = $this->createRoleUseCase->execute(
            $request->input('name'),
            $request->input('permissions', []),
        );

        return new JsonResponse(
            data  : new RoleResource($role),
            status: Response::HTTP_CREATED,
        );
    }

    public function update(UpdateRoleRequest $request, int $role): JsonResponse
    {
        $updated = $this->updateRoleUseCase->execute($role, $request->input('name'));

        return new JsonResponse(
            data  : new RoleResource($updated),
            status: Response::HTTP_OK,
        );
    }

    public function destroy(int $role): JsonResponse
    {
        $this->deleteRoleUseCase->execute($role);

        return new JsonResponse(status: Response::HTTP_NO_CONTENT);
    }

    public function syncPermissions(SyncRolePermissionsRequest $request, int $role): JsonResponse
    {
        $updated = $this->syncRolePermissionsUseCase->execute($role, $request->input('permissions'));

        return new JsonResponse(
            data  : new RoleResource($updated),
            status: Response::HTTP_OK,
        );
    }
}
