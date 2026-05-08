<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\UseCases\ChangePasswordUseCase;
use App\UseCases\DeleteAccountUseCase;
use App\UseCases\GetAuthenticatedUserUseCase;
use App\UseCases\UpdateProfileUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserController extends Controller
{
    public function __construct(
        private readonly GetAuthenticatedUserUseCase $getAuthenticatedUserUseCase,
        private readonly UpdateProfileUseCase $updateProfileUseCase,
        private readonly ChangePasswordUseCase $changePasswordUseCase,
        private readonly DeleteAccountUseCase $deleteAccountUseCase,
    ) {}

    public function me(Request $request): JsonResponse
    {
        return new JsonResponse(
            data  : new UserResource($this->getAuthenticatedUserUseCase->execute($request->user())),
            status: Response::HTTP_OK,
        );
    }

    public function update(UpdateUserRequest $request): JsonResponse
    {
        $user = $this->updateProfileUseCase->execute($request->user(), $request->validated());

        return new JsonResponse(
            data  : new UserResource($user),
            status: Response::HTTP_OK,
        );
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $result = $this->changePasswordUseCase->execute(
            $request->user(),
            $request->input('current_password'),
            $request->input('password'),
        );

        return new JsonResponse(
            data  : [
                'success' => $result->success,
                'message' => $result->message,
            ],
            status: $result->success ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }

    public function destroy(DeleteAccountRequest $request): JsonResponse
    {
        $this->deleteAccountUseCase->execute($request->user(), $request->input('password'));

        return new JsonResponse(status: Response::HTTP_NO_CONTENT);
    }
}
