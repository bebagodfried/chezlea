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
use App\Models\BonPreparation;
use App\Models\Order;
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
        Gate::before(function (User $user, string $ability): ?bool {
            if ($user->hasRole('cuisine')) {
                return false;
            }

            return $user->hasRole('superviseur') && in_array($ability, ['orders.create', 'orders.complement', 'preparations.update', 'catalog.manage', 'tables.create', 'inventory.manage', 'cash.configure', 'orders.cancel', 'corrections.manage', 'cash.manage'], true) ? false : null;
        });
        Gate::define('orders.create', fn (User $user): bool => $user->canTakeOrders());
        Gate::define('orders.viewAny', fn (User $user): bool => $user->hasAnyRole(['admin', 'caissier', 'serveur', 'superviseur']));
        Gate::define('orders.viewAll', fn (User $user): bool => $user->hasAnyRole(['admin', 'caissier', 'superviseur']));
        Gate::define('orders.view', fn (User $user, Order $order): bool => $user->can('orders.viewAll') || ($user->hasRole('serveur') && (int) $order->server_id === (int) $user->id));
        Gate::define('orders.complement', fn (User $user, Order $order): bool => $user->can('orders.create') && $user->can('orders.view', $order));
        Gate::define('preparations.print', fn (User $user, BonPreparation $batch): bool => $user->canOperateCash()
            || ($user->canTakeOrders() && (int) $batch->order->server_id === (int) $user->id));
        Gate::define('kitchen.view', fn (User $user): bool => false);
        Gate::define('orders.serve', fn (User $user, Order $order): bool => $user->canTakeOrders() && (int) $order->server_id === (int) $user->id);
        Gate::define('preparations.update', fn (User $user, BonPreparation $batch, ?string $status): bool => $status === 'served' && $user->can('orders.serve', $batch->order));
        Gate::define('catalog.manage', fn (User $user): bool => $user->hasRole('admin'));
        Gate::define('inventory.view', fn (User $user): bool => $user->hasAnyRole(['admin', 'superviseur']));
        Gate::define('cash.view', fn (User $user): bool => $user->hasAnyRole(['admin', 'caissier', 'superviseur']));
        Gate::define('corrections.view', fn (User $user): bool => $user->hasAnyRole(['admin', 'caissier', 'superviseur']));
        Gate::define('inventory.manage', fn (User $user): bool => $user->hasRole('admin'));
        Gate::define('cash.configure', fn (User $user): bool => $user->hasRole('admin') && ! $user->hasRole('superviseur'));
        Gate::define('tables.create', fn (User $user): bool => $user->hasAnyRole(['admin', 'serveur']) && ! $user->hasRole('superviseur'));
        Gate::define('orders.cancel', fn (User $user): bool => $user->hasRole('admin'));
        Gate::define('corrections.manage', fn (User $user): bool => $user->can('cash.manage'));
        Gate::define('cash.manage', fn (User $user): bool => $user->canOperateCash());
        Gate::define('audit.view', fn (User $user): bool => $user->hasRole('admin'));
        Gate::define('sales.view', fn (User $user): bool => $user->hasAnyRole(['admin', 'caissier', 'superviseur']));
    }
}
