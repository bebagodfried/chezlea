<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminUpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\UseCases\AdminDeleteUserUseCase;
use App\UseCases\AdminUpdateUserUseCase;
use App\UseCases\GetUserUseCase;
use App\UseCases\ListUsersUseCase;
use App\UseCases\ToggleUserActivationUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly ListUsersUseCase $listUsersUseCase,
        private readonly GetUserUseCase $getUserUseCase,
        private readonly AdminUpdateUserUseCase $adminUpdateUserUseCase,
        private readonly ToggleUserActivationUseCase $toggleUserActivationUseCase,
        private readonly AdminDeleteUserUseCase $adminDeleteUserUseCase,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = array_filter($request->only(['active']));

        $users = $this->listUsersUseCase->execute($filters);

        return new JsonResponse(
            data  : UserResource::collection($users)->response()->getData(true),
            status: Response::HTTP_OK,
        );
    }

    public function show(User $user): JsonResponse
    {
        return new JsonResponse(
            data  : new UserResource($user),
            status: Response::HTTP_OK,
        );
    }

    public function update(AdminUpdateUserRequest $request, User $user): JsonResponse
    {
        if ($request->has('active') && ! $request->boolean('active')) {
            $this->authorize('deactivate', $user);
        }
        $updated = $this->adminUpdateUserUseCase->execute($user, $request->validated());

        return new JsonResponse(
            data  : new UserResource($updated),
            status: Response::HTTP_OK,
        );
    }

    public function activate(Request $request, User $user): JsonResponse
    {
        $active = (bool) $request->input('active', true);

        if (! $active) {
            $this->authorize('deactivate', $user);
        }

        $updated = $this->toggleUserActivationUseCase->execute($user, $active);

        return new JsonResponse(
            data  : new UserResource($updated),
            status: Response::HTTP_OK,
        );
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $this->adminDeleteUserUseCase->execute($user);

        return new JsonResponse(status: Response::HTTP_NO_CONTENT);
    }
}
