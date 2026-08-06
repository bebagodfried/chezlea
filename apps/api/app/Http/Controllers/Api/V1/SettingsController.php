<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Http\Resources\SettingResource;
use App\UseCases\GetSettingsUseCase;
use App\UseCases\UpdateSettingsUseCase;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class SettingsController extends Controller
{
    public function __construct(
        private readonly GetSettingsUseCase $getSettingsUseCase,
        private readonly UpdateSettingsUseCase $updateSettingsUseCase,
    ) {}

    public function index(): JsonResponse
    {
        $this->authorize(Permission::SettingsRead->value);

        return new JsonResponse(
            data  : SettingResource::collection($this->getSettingsUseCase->execute()),
            status: Response::HTTP_OK,
        );
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        $this->authorize(Permission::SettingsWrite->value);

        $settings = $this->updateSettingsUseCase->execute($request->input('settings'));

        return new JsonResponse(
            data  : SettingResource::collection($settings),
            status: Response::HTTP_OK,
        );
    }
}
