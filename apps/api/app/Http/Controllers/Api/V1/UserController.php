<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\UseCases\GetAuthenticatedUserUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserController extends Controller
{
    public function __construct(
        private readonly GetAuthenticatedUserUseCase $getAuthenticatedUserUseCase,
    ) {}

    public function me(Request $request): JsonResponse
    {
        return new JsonResponse(
            data    : new UserResource($this->getAuthenticatedUserUseCase->execute($request->user())),
            status  : Response::HTTP_OK,
        );
    }
}
