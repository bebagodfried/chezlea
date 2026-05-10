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
