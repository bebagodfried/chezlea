<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SessionResource;
use App\UseCases\SessionUseCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SessionController extends Controller
{
    public function __construct(
        private readonly SessionUseCase $sessionUseCase
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $sessions = $this->sessionUseCase->execute($request->user());

        return new JsonResponse(
            data    : SessionResource::collection($sessions),
            status  : Response::HTTP_OK
        );
    }
}
