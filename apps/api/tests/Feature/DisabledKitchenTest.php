<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
});

it('does not seed or expose the retired kitchen role and rejects its assignment', function (): void {
    Role::query()->where('name', 'cuisine')->delete();
    $this->seed(Database\Seeders\RoleSeeder::class);
    expect(Role::query()->where('name', 'cuisine')->exists())->toBeFalse();
    Role::findOrCreate('cuisine', 'web');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $user = User::factory()->create();
    Sanctum::actingAs($admin, ['api:access']);
    $this->getJson('/api/v1/roles')->assertOk()->assertJsonMissing(['name' => 'cuisine']);
    $this->postJson('/api/v1/users/' . $user->id . '/roles', ['role' => 'cuisine'])->assertUnprocessable();
    $this->putJson('/api/v1/users/' . $user->id, [
        'firstname' => $user->firstname, 'lastname' => $user->lastname, 'email' => $user->email, 'roles' => ['cuisine'],
    ])->assertUnprocessable();
    expect($user->fresh()->getRoleNames())->toBeEmpty();
});

it('rejects kitchen logins and new tokens even for an existing active account', function (): void {
    Role::findOrCreate('cuisine', 'web');
    $user = User::factory()->create(['password' => Illuminate\Support\Facades\Hash::make('Password123!'), 'active' => true]);
    $user->assignRole('cuisine');
    foreach ([App\UseCases\LoginUseCase::class, App\UseCases\LoginWithOtpUseCase::class] as $login) {
        expect(app($login)->execute($user->username, 'Password123!')->success)->toBeFalse();
    }
    expect(fn () => app(App\Services\TokenCreationService::class)->createNewTokenPair($user))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    expect($user->tokens()->count())->toBe(0);
});

it('disables the kitchen queue for every operational role', function (string $role): void {
    Role::findOrCreate($role, 'web');
    $user = User::factory()->create();
    $user->assignRole($role);
    Sanctum::actingAs($user, ['api:access']);
    $this->getJson('/api/v1/kitchen')->assertForbidden();
})->with(['admin', 'cuisine', 'serveur', 'caissier', 'superviseur']);
