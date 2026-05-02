<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('forget password sends email for existing user', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/v1/auth/forget-password', [
        'email' => $user->email,
    ]);

    $response->assertStatus(200)
             ->assertJson([
                 'success' => true,
                 'message' => 'We have emailed your password reset link.',
             ]);
});

test('forget password returns success for non-existing user', function () {
    $response = $this->postJson('/v1/auth/forget-password', [
        'email' => 'nonexisting@example.com',
    ]);

    $response->assertStatus(200)
             ->assertJson([
                 'success' => true,
                 'message' => 'We have emailed your password reset link.',
             ]);
});

test('forget password validates email', function () {
    $response = $this->postJson('/v1/auth/forget-password', [
        'email' => 'invalid-email',
    ]);

    $response->assertStatus(422);
});
