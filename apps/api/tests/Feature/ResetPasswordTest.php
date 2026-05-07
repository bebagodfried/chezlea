<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;

uses(RefreshDatabase::class);

test('reset password with valid OTP', function () {
    $user = User::factory()->create();

    // Simulate OTP generation (this would normally be done by ForgetPasswordUseCase)
    $otpToken = 'test-otp-token';
    $otpCode = '123456';

    Redis::hSet('otp:' . $otpToken, [
        'user_id' => $user->id,
        'code' => $otpCode,
        'attempts' => 0,
        'expires_at' => now()->addMinutes(5)->timestamp,
    ]);

    $response = $this->postJson('/v1/auth/reset-password', [
        'otpToken' => $otpToken,
        'otpCode' => $otpCode,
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

    // Verify OTP token was revoked
    expect(Redis::exists('otp:' . $otpToken))->toBeFalse();
});

test('reset password with invalid OTP token', function () {
    $response = $this->postJson('/v1/auth/reset-password', [
        'otpToken' => 'invalid-token',
        'otpCode' => '123456',
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertStatus(400)
             ->assertJson([
                 'success' => false,
                 'message' => 'Invalid OTP token or code.',
             ]);
});

test('reset password with wrong OTP code', function () {
    $user = User::factory()->create();

    $otpToken = 'test-otp-token';
    $wrongCode = '999999';

    Redis::hSet('otp:' . $otpToken, [
        'user_id' => $user->id,
        'code' => '123456', // Different from the wrong code
        'attempts' => 0,
        'expires_at' => now()->addMinutes(5)->timestamp,
    ]);

    $response = $this->postJson('/v1/auth/reset-password', [
        'otpToken' => $otpToken,
        'otpCode' => $wrongCode,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertStatus(400)
             ->assertJson([
                 'success' => false,
                 'message' => 'Invalid OTP token or code.',
             ]);
});

test('reset password validates required fields', function () {
    $response = $this->postJson('/v1/auth/reset-password', []);

    $response->assertStatus(422);
});
