<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\SettingsServiceInterface;
use Illuminate\Support\Collection;

readonly class GetSettingsUseCase
{
    public function __construct(
        private readonly SettingsServiceInterface $settingsService,
    ) {}

    public function execute(): Collection
    {
        return $this->settingsService->all();
    }
}
