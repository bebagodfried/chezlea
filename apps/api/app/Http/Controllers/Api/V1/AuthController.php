<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\TokenResource;
use App\UseCases\Auth\LoginUseCase;
use App\UseCases\Auth\RefreshTokenUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly LoginUseCase $loginUseCase,
        private readonly RefreshTokenUseCase $refreshTokenUseCase,
    ) {
    }

    public function login(LoginRequest $loginRequest): JsonResponse
    {
        $identifier = $loginRequest->getIdentifier();
        $password   = $loginRequest->input('password');

        $authTokens = $this->loginUseCase->execute($identifier, $password);

        return new JsonResponse(
            data: new TokenResource($authTokens),
            status: Response::HTTP_CREATED,
        );
    }

    public function refresh(Request $request): JsonResponse
    {
        $refreshToken = $this->refreshTokenUseCase->execute($request->user(), $request->bearerToken());

        return new JsonResponse(
            data: new TokenResource($refreshToken),
            status: Response::HTTP_OK,
        );
    }
}
