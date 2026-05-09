<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\SettingRepositoryInterface;
use App\Interfaces\SettingsServiceInterface;
use Illuminate\Support\Collection;

readonly class UpdateSettingsUseCase
{
    public function __construct(
        private readonly SettingRepositoryInterface $settingRepository,
        private readonly SettingsServiceInterface $settingsService,
    ) {}

    public function execute(array $updates): Collection
    {
        foreach ($updates as $item) {
            $key   = $item['key'] ?? null;
            $value = $item['value'] ?? null;

            if (! $key || is_array($value)) {
                continue;
            }

            $setting = $this->settingRepository->findByKey((string) $key);

            if (! $setting || $setting->is_readonly) {
                continue;
            }

            $this->settingRepository->update($setting, (string) $value);
        }

        $this->settingsService->flush();
        $this->settingsService->applyToConfig();

        return $this->settingsService->all();
    }
}
