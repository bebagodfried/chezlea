<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role as RoleModel;

uses(RefreshDatabase::class);

function makeAdmin(): User
{
    $admin = User::factory()->create(['active' => true]);
    $role  = RoleModel::query()->firstOrCreate(['name' => Role::Admin->value, 'guard_name' => 'web']);
    $admin->assignRole($role);

    return $admin;
}

test('admin can list users', function () {
    $admin = makeAdmin();
    User::factory()->count(3)->create();

    Sanctum::actingAs($admin, ['api:access']);

    $this->getJson('/api/v1/users')
        ->assertStatus(200)
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'username', 'firstname', 'lastname', 'email', 'email_verified_at', 'active', 'two_fa_enabled', 'roles', 'permissions'],
            ],
            'meta',
            'links',
        ]);
});

test('admin can filter users by active status', function () {
    $admin = makeAdmin();
    User::factory()->count(2)->create(['active' => true]);
    User::factory()->count(3)->create(['active' => false]);

    Sanctum::actingAs($admin, ['api:access']);

    $response = $this->getJson('/api/v1/users?active=true');
    $response->assertStatus(200);

    $data = $response->json('data');
    expect(collect($data)->every(fn ($u) => $u['active'] === true))->toBeTrue();
});

test('non-admin cannot list users', function () {
    $user = User::factory()->create(['active' => true]);

    Sanctum::actingAs($user, ['api:access']);

    $this->getJson('/api/v1/users')->assertStatus(403);
});

test('guest cannot list users', function () {
    $this->getJson('/api/v1/users')->assertStatus(401);
});

test('admin can get a user by id', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create();

    Sanctum::actingAs($admin, ['api:access']);

    $this->getJson("/api/v1/users/{$target->id}")
        ->assertStatus(200)
        ->assertJsonStructure(['id', 'username', 'firstname', 'lastname', 'email', 'active'])
        ->assertJsonFragment(['id' => $target->id]);
});

test('admin gets 404 for non-existing user', function () {
    $admin = makeAdmin();

    Sanctum::actingAs($admin, ['api:access']);

    $this->getJson('/api/v1/users/99999')->assertStatus(404);
});

test('admin can update a user', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create();

    Sanctum::actingAs($admin, ['api:access']);

    $this->putJson("/api/v1/users/{$target->id}", [
        'firstname' => 'Updated',
        'lastname'  => 'Name',
        'email'     => 'updated@example.com',
    ])
        ->assertStatus(200)
        ->assertJsonFragment([
            'firstname' => 'Updated',
            'lastname'  => 'Name',
            'email'     => 'updated@example.com',
        ]);

    expect($target->fresh()->email)->toBe('updated@example.com');
});

test('admin cannot update user with duplicate email', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create();
    $other  = User::factory()->create();

    Sanctum::actingAs($admin, ['api:access']);

    $this->putJson("/api/v1/users/{$target->id}", [
        'firstname' => 'Test',
        'lastname'  => 'User',
        'email'     => $other->email,
    ])->assertStatus(422);
});

test('admin update validates required fields', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create();

    Sanctum::actingAs($admin, ['api:access']);

    $this->putJson("/api/v1/users/{$target->id}", [])->assertStatus(422);
});

test('admin can deactivate a user', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create(['active' => true]);

    Sanctum::actingAs($admin, ['api:access']);

    $this->patchJson("/api/v1/users/{$target->id}/activate", ['active' => false])
        ->assertStatus(200)
        ->assertJsonFragment(['active' => false]);

    expect($target->fresh()->active)->toBeFalse();
});

test('admin can activate a user', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create(['active' => false]);

    Sanctum::actingAs($admin, ['api:access']);

    $this->patchJson("/api/v1/users/{$target->id}/activate", ['active' => true])
        ->assertStatus(200)
        ->assertJsonFragment(['active' => true]);

    expect($target->fresh()->active)->toBeTrue();
});

test('admin can delete a user', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create();

    Sanctum::actingAs($admin, ['api:access']);

    $this->deleteJson("/api/v1/users/{$target->id}")->assertStatus(204);

    expect(User::query()->find($target->id))->toBeNull();
});

test('non-admin cannot delete a user', function () {
    $user   = User::factory()->create(['active' => true]);
    $target = User::factory()->create();

    Sanctum::actingAs($user, ['api:access']);

    $this->deleteJson("/api/v1/users/{$target->id}")->assertStatus(403);
});

test('admin saves profile roles and activation together and revokes deactivated user sessions', function () {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin  = makeAdmin();
    $target = User::factory()->create(['active' => true]);
    $target->assignRole('serveur');
    $target->createToken('access', ['api:access']);
    $target->createToken('refresh', ['api:refresh']);
    Sanctum::actingAs($admin, ['api:access']);
    $this->putJson('/api/v1/users/' . $target->id, [
        'firstname' => 'Nouveau', 'lastname' => 'Personnel', 'username' => 'nouveau.caissier',
        'email'     => 'nouveau@example.com', 'active' => false, 'roles' => ['caissier'],
    ])->assertOk()->assertJsonPath('active', false)->assertJsonPath('username', 'nouveau.caissier')->assertJsonCount(1, 'roles');
    expect($target->fresh()->hasExactRoles(['caissier']))->toBeTrue()
        ->and($target->fresh()->active)->toBeFalse()->and($target->tokens()->count())->toBe(0);
});

test('admin reactivates a user and replaces their role', function () {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin  = makeAdmin();
    $target = User::factory()->create(['active' => false]);
    $target->assignRole('serveur');
    Sanctum::actingAs($admin, ['api:access']);
    $this->putJson('/api/v1/users/' . $target->id, [
        'firstname' => $target->firstname, 'lastname' => $target->lastname, 'email' => $target->email,
        'active'    => true, 'roles' => ['caissier'],
    ])->assertOk()->assertJsonPath('active', true)->assertJsonPath('roles.0', 'caissier');
    expect($target->fresh()->hasExactRoles(['caissier']))->toBeTrue();
});

test('profile only updates preserve status roles and sessions', function () {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin  = makeAdmin();
    $target = User::factory()->create(['active' => true]);
    $target->assignRole('serveur');
    $target->createToken('access', ['api:access']);
    Sanctum::actingAs($admin, ['api:access']);
    $this->putJson('/api/v1/users/' . $target->id, [
        'firstname' => 'Modifie', 'lastname' => $target->lastname, 'email' => $target->email,
    ])->assertOk()->assertJsonPath('active', true)->assertJsonPath('roles.0', 'serveur');
    expect($target->tokens()->count())->toBe(1);
});

test('invalid status or roles reject the entire user update', function (array $changes) {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin  = makeAdmin();
    $target = User::factory()->create(['active' => true]);
    $target->assignRole('serveur');
    Sanctum::actingAs($admin, ['api:access']);
    $this->putJson('/api/v1/users/' . $target->id, [
        'firstname' => 'Modifie', 'lastname' => $target->lastname, 'email' => $target->email, ...$changes,
    ])->assertUnprocessable();
    expect($target->fresh()->firstname)->toBe($target->firstname)
        ->and($target->fresh()->active)->toBeTrue()->and($target->fresh()->hasExactRoles(['serveur']))->toBeTrue();
})->with([
    'unknown role'    => [['roles' => ['inexistant'], 'active' => false]],
    'multiple roles'  => [['roles' => ['serveur', 'caissier']]],
    'empty roles'     => [['roles' => []]],
    'duplicate roles' => [['roles' => ['serveur', 'serveur']]],
    'invalid status'  => [['active' => 'inactif']],
]);

test('admin cannot deactivate their own account through a combined update', function () {
    $admin = makeAdmin();
    Sanctum::actingAs($admin, ['api:access']);
    $this->putJson('/api/v1/users/' . $admin->id, [
        'firstname' => 'Modifie', 'lastname' => $admin->lastname, 'email' => $admin->email, 'active' => false,
    ])->assertForbidden();
    expect($admin->fresh()->active)->toBeTrue()->and($admin->fresh()->firstname)->toBe($admin->firstname);
});

test('non administrators cannot update personnel roles or status', function (string $role) {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $actor = User::factory()->create();
    $actor->assignRole($role);
    $target = User::factory()->create(['active' => true]);
    Sanctum::actingAs($actor, ['api:access']);
    $this->putJson('/api/v1/users/' . $target->id, [
        'firstname' => 'Modifie', 'lastname' => $target->lastname, 'email' => $target->email, 'active' => false, 'roles' => ['admin'],
    ])->assertForbidden();
    expect($target->fresh()->active)->toBeTrue()->and($target->fresh()->hasRole('admin'))->toBeFalse();
})->with(['serveur', 'caissier', 'cuisine', 'superviseur', 'user']);

test('user profile roles activation and sessions roll back together if deactivation fails', function () {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin  = makeAdmin();
    $target = User::factory()->create(['active' => true]);
    $target->assignRole('serveur');
    $target->createToken('access', ['api:access']);
    $this->mock(App\Interfaces\TokenRepositoryInterface::class, function (Mockery\MockInterface $mock): void {
        $mock->shouldReceive('revokeAllUserTokens')->once()->andReturnUsing(function (User $user): void {
            $user->tokens()->delete();
            throw new RuntimeException('Token storage failure');
        });
    });
    Sanctum::actingAs($admin, ['api:access']);
    $this->putJson('/api/v1/users/' . $target->id, [
        'firstname' => 'Modifie', 'lastname' => $target->lastname, 'email' => $target->email,
        'active'    => false, 'roles' => ['caissier'],
    ])->assertServerError();
    expect($target->fresh()->firstname)->toBe($target->firstname)
        ->and($target->fresh()->active)->toBeTrue()->and($target->fresh()->hasExactRoles(['serveur']))->toBeTrue()
        ->and($target->tokens()->count())->toBe(1);
});

test('assigning a user role replaces the previous role instead of accumulating roles', function () {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin  = makeAdmin();
    $target = User::factory()->create();
    $target->assignRole('user');
    Sanctum::actingAs($admin, ['api:access']);
    foreach (['serveur', 'caissier', 'caissier'] as $role) {
        $this->postJson('/api/v1/users/' . $target->id . '/roles', ['role' => $role])->assertOk()->assertJsonCount(1, 'roles')->assertJsonPath('roles.0', $role);
        expect($target->fresh()->hasExactRoles([$role]))->toBeTrue();
    }
    $this->deleteJson('/api/v1/users/' . $target->id . '/roles/user')->assertNoContent();
    expect($target->fresh()->hasExactRoles(['caissier']))->toBeTrue();
});

test('the last user role cannot be revoked without a replacement', function () {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin  = makeAdmin();
    $target = User::factory()->create();
    $target->assignRole('serveur');
    Sanctum::actingAs($admin, ['api:access']);
    $this->deleteJson('/api/v1/users/' . $target->id . '/roles/serveur')->assertUnprocessable()->assertJsonValidationErrors('role');
    expect($target->fresh()->hasExactRoles(['serveur']))->toBeTrue();
});
