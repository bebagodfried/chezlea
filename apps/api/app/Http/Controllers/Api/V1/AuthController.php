<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Dto\AuthTokenResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\ForgetPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\OtpRequest;
use App\Http\Requests\OtpVerifyRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\VerifyOtpForPasswordResetRequest;
use App\Http\Resources\TokenResource;
use App\UseCases\ForgetPasswordUseCase;
use App\UseCases\LoginUseCase;
use App\UseCases\LoginWithOtpUseCase;
use App\UseCases\LogoutUseCase;
use App\UseCases\OtpRequestUseCase;
use App\UseCases\OtpVerifyUseCase;
use App\UseCases\RefreshTokenUseCase;
use App\UseCases\RegisterUseCase;
use App\UseCases\ResetPasswordUseCase;
use App\UseCases\VerifyOtpForPasswordResetUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly RegisterUseCase $registerUseCase,
        private readonly LoginUseCase $loginUseCase,
        private readonly LogoutUseCase $logoutUseCase,
        private readonly LoginWithOtpUseCase $loginWithOtpUseCase,
        private readonly OtpRequestUseCase $otpRequestUseCase,
        private readonly OtpVerifyUseCase $otpVerifyUseCase,
        private readonly RefreshTokenUseCase $refreshTokenUseCase,
        private readonly ForgetPasswordUseCase $forgetPasswordUseCase,
        private readonly VerifyOtpForPasswordResetUseCase $verifyOtpForPasswordResetUseCase,
        private readonly ResetPasswordUseCase $resetPasswordUseCase,
    ) {}

    public function register(StoreUserRequest $request): JsonResponse
    {
        $result = $this->registerUseCase->execute($request->validated());

        return new JsonResponse(
            data  : new TokenResource($result),
            status: Response::HTTP_CREATED,
        );
    }

    public function login(LoginRequest $loginRequest): JsonResponse
    {
        $identifier = $loginRequest->getIdentifier();
        $password   = $loginRequest->input('password');

        if (config('auth.2fa.enabled')) {
            $result = $this->loginWithOtpUseCase->execute($identifier, $password);

            if ($result instanceof AuthTokenResult && ! $result->success) {
                return new JsonResponse(
                    data : [
                        'success' => $result->success,
                        'message' => $result->errorMessage,
                    ],
                    status : Response::HTTP_UNAUTHORIZED,
                );
            }

            return new JsonResponse(
                data : [
                    'success'  => $result->success,
                    'otpToken' => $result->otpToken,
                    'message'  => $result->message,
                ],
                status : Response::HTTP_OK,
            );
        }

        $authTokens = $this->loginUseCase->execute($identifier, $password);

        if (! $authTokens->success) {
            return new JsonResponse(
                data    : [
                    'success' => $authTokens->success,
                    'message' => $authTokens->errorMessage,
                ],
                status  : Response::HTTP_UNAUTHORIZED,
            );
        }

        return new JsonResponse(
            data    : new TokenResource($authTokens),
            status  : Response::HTTP_CREATED,
        );
    }

    public function refresh(Request $request): JsonResponse
    {
        $refreshTokens = $this->refreshTokenUseCase->execute($request->user(), $request->bearerToken());

        return new JsonResponse(
            data    : new TokenResource($refreshTokens),
            status  : Response::HTTP_OK,
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $this->logoutUseCase->execute($request->user(), $request->bearerToken());

        return new JsonResponse(
            status: Response::HTTP_NO_CONTENT,
        );
    }

    public function requestOtp(OtpRequest $otpRequest): JsonResponse
    {
        $otpRequestResult = $this->otpRequestUseCase->execute($otpRequest->getIdentifier());

        if (! $otpRequestResult->success) {
            return new JsonResponse(
                data    : [
                    'success' => $otpRequestResult->success,
                    'message' => $otpRequestResult->message,
                ],
                status  : Response::HTTP_BAD_REQUEST,
            );
        }

        return new JsonResponse(
            data    : [
                'success'  => $otpRequestResult->success,
                'otpToken' => $otpRequestResult->otpToken,
                'message'  => $otpRequestResult->message,
            ],
            status  : Response::HTTP_OK,
        );
    }

    public function verifyOtp(OtpVerifyRequest $otpVerifyRequest): JsonResponse
    {
        $otpToken    = $otpVerifyRequest->input('otpToken');
        $otpCode     = $otpVerifyRequest->input('otpCode');
        $otpVerified = $this->otpVerifyUseCase->execute($otpToken, $otpCode);

        if (! $otpVerified->success) {
            return new JsonResponse(
                data    : [
                    'success' => $otpVerified->success,
                    'message' => $otpVerified->errorMessage,
                ],
                status  : Response::HTTP_UNAUTHORIZED,
            );
        }

        return new JsonResponse(
            data    : new TokenResource($otpVerified),
            status  : Response::HTTP_CREATED,
        );
    }

    public function forgetPassword(ForgetPasswordRequest $request): JsonResponse
    {
        $result = $this->forgetPasswordUseCase->execute($request->getEmail());

        if ($result->success && $result->otpToken) {
            return new JsonResponse(
                data    : [
                    'success'  => $result->success,
                    'otpToken' => $result->otpToken,
                    'message'  => $result->message,
                ],
                status  : Response::HTTP_OK,
            );
        }

        return new JsonResponse(
            data    : [
                'success' => $result->success,
                'message' => $result->message,
            ],
            status  : $result->success ? Response::HTTP_OK : Response::HTTP_BAD_REQUEST,
        );
    }

    public function verifyOtpForPasswordReset(VerifyOtpForPasswordResetRequest $request): JsonResponse
    {
        $result = $this->verifyOtpForPasswordResetUseCase->execute(
            $request->input('otpToken'),
            $request->input('otpCode'),
        );

        if (! $result->success) {
            return new JsonResponse(
                data    : [
                    'success' => $result->success,
                    'message' => $result->message,
                ],
                status  : Response::HTTP_UNAUTHORIZED,
            );
        }

        return new JsonResponse(
            data    : [
                'success'    => $result->success,
                'resetToken' => $result->resetToken,
                'message'    => $result->message,
            ],
            status  : Response::HTTP_OK,
        );
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $result = $this->resetPasswordUseCase->execute(
            $request->input('resetToken'),
            $request->input('password'),
        );

        return new JsonResponse(
            data    : [
                'success' => $result->success,
                'message' => $result->message,
            ],
            status  : $result->success ? Response::HTTP_OK : Response::HTTP_BAD_REQUEST,
        );
    }
}
