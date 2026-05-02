<?php

declare(strict_types=1);

namespace App\Providers;

use App\Interfaces\OtpServiceInterface;
use App\Interfaces\PasswordResetServiceInterface;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Repositories\TokenRepository;
use App\Repositories\UserRepository;
use App\Services\PasswordResetService;
use App\Services\RedisOtpService;
use App\Services\TokenCreationService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(OtpServiceInterface::class, RedisOtpService::class);
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(TokenRepositoryInterface::class, TokenRepository::class);
        $this->app->bind(TokenCreationServiceInterface::class, TokenCreationService::class);
        $this->app->bind(PasswordResetServiceInterface::class, PasswordResetService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
