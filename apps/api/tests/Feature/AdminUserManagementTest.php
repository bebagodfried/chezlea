<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeAdmin(): User
{
    $admin           = User::factory()->create();
    $admin->is_admin = true;
    $admin->active   = true;
    $admin->save();

    return $admin;
}

test('admin can list users', function () {
    $admin = makeAdmin();
    User::factory()->count(3)->create();

    $response = $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/users');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'username', 'firstname', 'lastname', 'email', 'active'],
            ],
            'meta',
            'links',
        ]);
});

test('admin can filter users by active status', function () {
    $admin = makeAdmin();
    User::factory()->count(2)->create(['active' => true]);
    User::factory()->count(3)->create(['active' => false]);

    $response = $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/users?active=true');

    $response->assertStatus(200);

    $data = $response->json('data');
    expect(collect($data)->every(fn ($u) => $u['active'] === true))->toBeTrue();
});

test('non-admin cannot list users', function () {
    $user        = User::factory()->create();
    $user->active = true;
    $user->save();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/users')
        ->assertStatus(403);
});

test('guest cannot list users', function () {
    $this->getJson('/api/v1/users')->assertStatus(401);
});

test('admin can get a user by id', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create();

    $response = $this->actingAs($admin, 'sanctum')
        ->getJson("/api/v1/users/{$target->id}");

    $response->assertStatus(200)
        ->assertJsonStructure(['id', 'username', 'firstname', 'lastname', 'email', 'active'])
        ->assertJsonFragment(['id' => $target->id]);
});

test('admin gets 404 for non-existing user', function () {
    $admin = makeAdmin();

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/users/99999')
        ->assertStatus(404);
});

test('admin can update a user', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create();

    $response = $this->actingAs($admin, 'sanctum')
        ->putJson("/api/v1/users/{$target->id}", [
            'firstname' => 'Updated',
            'lastname'  => 'Name',
            'email'     => 'updated@example.com',
        ]);

    $response->assertStatus(200)
        ->assertJsonFragment([
            'firstname' => 'Updated',
            'lastname'  => 'Name',
            'email'     => 'updated@example.com',
        ]);

    expect($target->fresh()->email)->toBe('updated@example.com');
});

test('admin cannot update user with duplicate email', function () {
    $admin   = makeAdmin();
    $target  = User::factory()->create();
    $other   = User::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/v1/users/{$target->id}", [
            'firstname' => 'Test',
            'lastname'  => 'User',
            'email'     => $other->email,
        ])
        ->assertStatus(422);
});

test('admin update validates required fields', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->putJson("/api/v1/users/{$target->id}", [])
        ->assertStatus(422);
});

test('admin can deactivate a user', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create(['active' => true]);

    $response = $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/users/{$target->id}/activate", ['active' => false]);

    $response->assertStatus(200)
        ->assertJsonFragment(['active' => false]);

    expect($target->fresh()->active)->toBeFalse();
});

test('admin can activate a user', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create(['active' => false]);

    $response = $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/users/{$target->id}/activate", ['active' => true]);

    $response->assertStatus(200)
        ->assertJsonFragment(['active' => true]);

    expect($target->fresh()->active)->toBeTrue();
});

test('admin can delete a user', function () {
    $admin  = makeAdmin();
    $target = User::factory()->create();

    $this->actingAs($admin, 'sanctum')
        ->deleteJson("/api/v1/users/{$target->id}")
        ->assertStatus(204);

    expect(User::find($target->id))->toBeNull();
});

test('non-admin cannot delete a user', function () {
    $user        = User::factory()->create();
    $user->active = true;
    $user->save();
    $target = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->deleteJson("/api/v1/users/{$target->id}")
        ->assertStatus(403);
});
