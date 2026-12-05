<?php

declare(strict_types=1);

namespace App\Providers;

use App\Interfaces\OtpServiceInterface;
use App\Interfaces\PasswordResetTokenServiceInterface;
use App\Interfaces\PermissionRepositoryInterface;
use App\Interfaces\RoleRepositoryInterface;
use App\Interfaces\SettingRepositoryInterface;
use App\Interfaces\SettingsServiceInterface;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\SettingRepository;
use App\Repositories\TokenRepository;
use App\Repositories\UserRepository;
use App\Services\RedisOtpService;
use App\Services\RedisPasswordResetTokenService;
use App\Services\SettingsService;
use App\Services\TokenCreationService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OtpServiceInterface::class, RedisOtpService::class);
        $this->app->bind(RoleRepositoryInterface::class, RoleRepository::class);
        $this->app->bind(PermissionRepositoryInterface::class, PermissionRepository::class);
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(TokenRepositoryInterface::class, TokenRepository::class);
        $this->app->bind(TokenCreationServiceInterface::class, TokenCreationService::class);
        $this->app->bind(PasswordResetTokenServiceInterface::class, RedisPasswordResetTokenService::class);
        $this->app->bind(SettingRepositoryInterface::class, SettingRepository::class);
        $this->app->singleton(SettingsServiceInterface::class, SettingsService::class);
    }

    public function boot(): void
    {
        Gate::define('catalog.manage', fn (User $user): bool => $user->hasRole('admin'));
        Gate::define('inventory.manage', fn (User $user): bool => $user->hasRole('admin'));
        Gate::define('cash.manage', fn (User $user): bool => $user->hasAnyRole(['admin', 'caissier']));
        Gate::define('sales.view', fn (User $user): bool => $user->hasAnyRole(['admin', 'caissier', 'superviseur']));
    }
}
