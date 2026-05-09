<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SessionResource;
use App\UseCases\LogoutAllUseCase;
use App\UseCases\RevokeSessionUseCase;
use App\UseCases\SessionUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SessionController extends Controller
{
    public function __construct(
        private readonly SessionUseCase $sessionUseCase,
        private readonly LogoutAllUseCase $logoutAllUseCase,
        private readonly RevokeSessionUseCase $revokeSessionUseCase,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse(
            data  : SessionResource::collection($this->sessionUseCase->execute($request->user())),
            status: Response::HTTP_OK,
        );
    }

    public function destroy(Request $request, int $session): JsonResponse
    {
        $this->revokeSessionUseCase->execute($request->user(), $session);

        return new JsonResponse(status: Response::HTTP_NO_CONTENT);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        $this->logoutAllUseCase->execute($request->user());

        return new JsonResponse(status: Response::HTTP_NO_CONTENT);
    }
}
