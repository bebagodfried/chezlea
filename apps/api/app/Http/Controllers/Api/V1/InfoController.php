<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class InfoController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(
            data: [
                'name'        => config('api.name'),
                'version'     => config('api.version'),
                'description' => config('api.description'),
                'author'      => config('api.author'),
                'maintainer'  => config('api.maintainer'),
                'support'     => config('api.support'),
                'license'     => config('api.license'),
                'license_url' => config('api.license_url'),
                'environment' => config('app.env'),
                'timestamp'   => now()->toIso8601String(),
            ],
            status: Response::HTTP_OK,
        );
    }
}
