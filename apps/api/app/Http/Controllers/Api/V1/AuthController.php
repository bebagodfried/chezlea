<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuthLoginRequest;
use App\Http\Resources\TokenResource;
use App\UseCases\AuthLoginUseCase;
use App\UseCases\AuthLogoutUseCase;
use App\UseCases\AuthRefreshTokenUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthLoginUseCase $loginUseCase,
        private readonly AuthLogoutUseCase $logoutUseCase,
        private readonly AuthRefreshTokenUseCase $refreshTokenUseCase,
    ) {}

    public function login(AuthLoginRequest $loginRequest): JsonResponse
    {
        $identifier = $loginRequest->getIdentifier();
        $password   = $loginRequest->input('password');

        return new JsonResponse(
            data    : new TokenResource($this->loginUseCase->execute($identifier, $password)),
            status  : Response::HTTP_CREATED,
        );
    }

    public function refresh(Request $request): JsonResponse
    {
        return new JsonResponse(
            data    : new TokenResource($this->refreshTokenUseCase->execute($request->user(), $request->bearerToken())),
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
