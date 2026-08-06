<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\ConfirmEmailVerificationRequest;
use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\Update2FARequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\UseCases\ChangePasswordUseCase;
use App\UseCases\ConfirmEmailVerificationUseCase;
use App\UseCases\DeleteAccountUseCase;
use App\UseCases\GetAuthenticatedUserUseCase;
use App\UseCases\RequestEmailVerificationUseCase;
use App\UseCases\Toggle2FAUseCase;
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
        private readonly RequestEmailVerificationUseCase $requestEmailVerificationUseCase,
        private readonly ConfirmEmailVerificationUseCase $confirmEmailVerificationUseCase,
        private readonly Toggle2FAUseCase $toggle2FAUseCase,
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

    public function requestEmailVerification(Request $request): JsonResponse
    {
        $result = $this->requestEmailVerificationUseCase->execute($request->user());

        if (! $result->success) {
            return new JsonResponse(
                data  : ['success' => $result->success, 'message' => $result->message],
                status: Response::HTTP_BAD_REQUEST,
            );
        }

        return new JsonResponse(
            data  : ['success' => $result->success, 'otpToken' => $result->otpToken, 'message' => $result->message],
            status: Response::HTTP_OK,
        );
    }

    public function confirmEmailVerification(ConfirmEmailVerificationRequest $request): JsonResponse
    {
        $result = $this->confirmEmailVerificationUseCase->execute(
            $request->user(),
            $request->input('otpToken'),
            $request->input('otpCode'),
        );

        return new JsonResponse(
            data  : ['success' => $result->success, 'message' => $result->message],
            status: $result->success ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }

    public function update2FA(Update2FARequest $request): JsonResponse
    {
        $user = $this->toggle2FAUseCase->execute($request->user(), (bool) $request->input('enabled'));

        return new JsonResponse(
            data  : new UserResource($user),
            status: Response::HTTP_OK,
        );
    }
}
