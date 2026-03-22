<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateUserRequest;
use App\Http\Requests\UpdateUserProfileRequest;
use App\Http\Resources\UserResource;
use App\UseCases\DeleteUserUseCase;
use App\UseCases\FindUsersUseCase;
use App\UseCases\ListUsersUseCase;
use App\UseCases\StoreUserUseCase;
use App\UseCases\UpdateUserProfileUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, ListUsersUseCase $listUsersUseCase): JsonResponse
    {
        $filters = $request->only([
            'username',
            'firstname',
            'lastname'
        ]);

        $perPage = $request->input('per_page', 12);

        $users = $listUsersUseCase->paginate($perPage, $filters);

        return new JsonResponse(
            data: [
                'data' => UserResource::collection($users),
                'meta' => [
                    'currentPage'   => $users->currentPage(),
                    'lastPage'      => $users->lastPage(),
                    'perPage'       => $users->perPage(),
                    'total'         => $users->total(),
                ]
            ],
            status: Response::HTTP_OK
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateUserRequest $createUserRequest, StoreUserUseCase $storeUserUseCase)
    {
        $user = $storeUserUseCase->execute($createUserRequest);

        return new JsonResponse(
            data   : new UserResource($user),
            status : Response::HTTP_CREATED
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(int $userId, FindUsersUseCase $findUsersUseCase): JsonResponse
    {
        $user = $findUsersUseCase->findById($userId);

        return new JsonResponse(
            data   : new UserResource($user),
            status : Response::HTTP_OK
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserProfileRequest $updateUserProfileRequest, int $id, UpdateUserProfileUseCase $updateUserProfileUseCase): JsonResponse
    {
        $user = $updateUserProfileUseCase->execute($updateUserProfileRequest, $id);

        return new JsonResponse(
            data   : new UserResource($user),
            status : Response::HTTP_OK
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $userId, DeleteUserUseCase $deleteUserUseCase)
    {
        $user = $deleteUserUseCase->execute($userId);

        return new JsonResponse(
            data   : new UserResource($user),
            status : Response::HTTP_NO_CONTENT
        );
    }
}
