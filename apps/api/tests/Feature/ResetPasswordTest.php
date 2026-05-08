<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;

uses(RefreshDatabase::class);

test('verify OTP for password reset with valid OTP', function () {
    $user = User::factory()->create();

    // Simulate OTP generation (this would normally be done by ForgetPasswordUseCase)
    $otpToken = 'test-otp-token';
    $otpCode  = '123456';

    Redis::hSet('otp:' . $otpToken, [
        'user_id'    => $user->id,
        'code'       => $otpCode,
        'attempts'   => 0,
        'expires_at' => now()->addMinutes(5)->timestamp,
    ]);

    $response = $this->postJson('/api/v1/auth/verify-otp-for-password-reset', [
        'otpToken' => $otpToken,
        'otpCode'  => $otpCode,
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'OTP verified successfully. You can now reset your password.',
        ])
        ->assertJsonStructure([
            'success',
            'resetToken',
            'message',
        ]);

    // Verify OTP token was revoked
    expect(Redis::exists('otp:' . $otpToken))->toBeFalse();

    // Verify reset token was created
    $resetToken = $response->json('resetToken');
    expect(Redis::exists('password_reset:' . $resetToken))->toBeTrue();
});

test('verify OTP for password reset with invalid OTP', function () {
    $response = $this->postJson('/api/v1/auth/verify-otp-for-password-reset', [
        'otpToken' => 'invalid-token',
        'otpCode'  => '123456',
    ]);

    $response->assertStatus(401)
        ->assertJson([
            'success' => false,
            'message' => 'OTP expired',
        ]);
});

test('reset password with valid reset token', function () {
    $user       = User::factory()->create();
    $resetToken = 'test-reset-token';

    // Simulate reset token creation
    Redis::set('password_reset:' . $resetToken, $user->id);
    Redis::expire('password_reset:' . $resetToken, 600);

    $response = $this->postJson('/api/v1/auth/reset-password', [
        'resetToken'            => $resetToken,
        'password'              => 'newpassword123',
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

    // Verify reset token was revoked
    expect(Redis::exists('password_reset:' . $resetToken))->toBeFalse();
});

test('reset password with invalid reset token', function () {
    $response = $this->postJson('/api/v1/auth/reset-password', [
        'resetToken'            => 'invalid-token',
        'password'              => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertStatus(400)
        ->assertJson([
            'success' => false,
            'message' => 'Invalid or expired reset token.',
        ]);
});

test('verify OTP for password reset validates required fields', function () {
    $response = $this->postJson('/api/v1/auth/verify-otp-for-password-reset', []);

    $response->assertStatus(422);
});

test('reset password validates required fields', function () {
    $response = $this->postJson('/api/v1/auth/reset-password', []);

    $response->assertStatus(422);
});
