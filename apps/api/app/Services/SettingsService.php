<?php

declare(strict_types=1);

namespace App\Services;

use App\Interfaces\SettingRepositoryInterface;
use App\Interfaces\SettingsServiceInterface;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Throwable;

class SettingsService implements SettingsServiceInterface
{
    private const CACHE_KEY = 'settings:all';

    private const CACHE_TTL = 3600;

    private const CONFIG_MAP = [
        'cash_mode_especes'      => 'cash.modes.especes',
        'cash_mode_mobile_money' => 'cash.modes.mobile_money',
        'cash_mode_carte'        => 'cash.modes.carte',
        'cash_mode_autre'        => 'cash.modes.autre',
        'cash_partial_payments'  => 'cash.partial_payments',
        'cash_discounts'         => 'cash.discounts',
        'otp_ttl'                => 'otp.ttl_seconds',
        'otp_allowed_attempts'   => 'otp.allowed_attempts',
        'otp_warning_attempts'   => 'otp.warning_attempts',
        'token_access_ttl'       => 'sanctum.ttl_access',
        'token_refresh_ttl'      => 'sanctum.ttl_refresh',
        'app_name'               => 'app.name',
        'app_env'                => 'app.env',
        'app_debug'              => 'app.debug',
    ];

    public function __construct(
        private readonly SettingRepositoryInterface $settingRepository,
    ) {}

    public function all(): Collection
    {
        $cached = Cache::get(self::CACHE_KEY);

        if ($cached !== null) {
            return $cached;
        }

        $settings = $this->settingRepository->all();

        if ($settings->isNotEmpty()) {
            Cache::put(self::CACHE_KEY, $settings, self::CACHE_TTL);
        }

        return $settings;
    }

    public function applyToConfig(): void
    {
        try {
            $settings = $this->settingRepository->all();

            $settings->each(function (Setting $setting) {
                $configKey = self::CONFIG_MAP[$setting->key] ?? null;

                if (! $configKey) {
                    return;
                }

                $value = $setting->getCastedValue();
                Config::set($configKey, $value);

                if ($setting->key === 'otp_ttl') {
                    Config::set('otp.ttl_minutes', (int) ceil((int) $value / 60));
                }
            });

            if ($settings->isNotEmpty()) {
                Cache::put(self::CACHE_KEY, $settings, self::CACHE_TTL);
            }
        } catch (Throwable $e) {
            Log::warning('Settings could not be loaded from database: ' . $e->getMessage());
        }
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
