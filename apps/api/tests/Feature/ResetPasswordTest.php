<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('reset password with valid token', function () {
    $user = User::factory()->create();
    $token = 'valid-reset-token';

    // Insert a valid token
    DB::table('password_resets')->insert([
        'email' => $user->email,
        'token' => bcrypt($token),
        'created_at' => now(),
    ]);

    $response = $this->postJson('/v1/auth/reset-password', [
        'email' => $user->email,
        'token' => $token,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertStatus(200)
             ->assertJson([
                 'success' => true,
                 'message' => 'Your password has been reset.',
             ]);

    // Verify password was changed
    $user->refresh();
    expect(password_verify('newpassword123', $user->password))->toBeTrue();
});

test('reset password with invalid token', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/v1/auth/reset-password', [
        'email' => $user->email,
        'token' => 'invalid-token',
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertStatus(400)
             ->assertJson([
                 'success' => false,
                 'message' => 'This password reset token is invalid.',
             ]);
});

test('reset password validates required fields', function () {
    $response = $this->postJson('/v1/auth/reset-password', []);

    $response->assertStatus(422);
});
