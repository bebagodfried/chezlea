<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssignUserRoleRequest;
use App\Http\Resources\UserResource;
use App\UseCases\AssignUserRoleUseCase;
use App\UseCases\RevokeUserRoleUseCase;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class UserRoleController extends Controller
{
    public function __construct(
        private readonly AssignUserRoleUseCase $assignUserRoleUseCase,
        private readonly RevokeUserRoleUseCase $revokeUserRoleUseCase,
    ) {}

    public function store(AssignUserRoleRequest $request, int $user): JsonResponse
    {
        $updated = $this->assignUserRoleUseCase->execute($user, $request->input('role'));

        return new JsonResponse(
            data  : new UserResource($updated),
            status: Response::HTTP_OK,
        );
    }

    public function destroy(int $user, string $role): JsonResponse
    {
        $this->revokeUserRoleUseCase->execute($user, $role);

        return new JsonResponse(status: Response::HTTP_NO_CONTENT);
    }
}
