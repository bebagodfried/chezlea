<?php

declare(strict_types=1);

namespace App\Providers;

use App\Interfaces\SettingsServiceInterface;
use Illuminate\Support\ServiceProvider;

class SettingsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(SettingsServiceInterface::class)->applyToConfig();
    }
}
