<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuthLoginRequest;
use App\Http\Resources\TokenResource;
use App\UseCases\Auth\LoginUseCase;
use App\UseCases\Auth\LogoutUseCase;
use App\UseCases\Auth\RefreshTokenUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly LoginUseCase $loginUseCase,
        private readonly LogoutUseCase $logoutUseCase,
        private readonly RefreshTokenUseCase $refreshTokenUseCase,
    ) {
    }

    public function login(AuthLoginRequest $loginRequest): JsonResponse
    {
        $identifier = $loginRequest->getIdentifier();
        $password   = $loginRequest->input('password');

        $authTokens = $this->loginUseCase->execute($identifier, $password);

        return new JsonResponse(
            data    : new TokenResource($authTokens),
            status  : Response::HTTP_CREATED,
        );
    }

    public function refresh(Request $request): JsonResponse
    {
        $refreshToken = $this->refreshTokenUseCase->execute($request->user(), $request->bearerToken());

        return new JsonResponse(
            data    : new TokenResource($refreshToken),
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
}
