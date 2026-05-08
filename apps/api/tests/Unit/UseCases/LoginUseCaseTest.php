<?php

declare(strict_types=1);

use App\Dto\AuthTokenResult;
use App\Dto\TokenPairResult;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use App\UseCases\LoginUseCase;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Translation\Translator;

beforeEach(function () {
    // Mock Translator so __() works without errors
    $this->mock(Translator::class, function ($mock) {
        $mock->shouldReceive('get')
            ->andReturnUsing(fn ($key) => $key);
    });

    $this->hasher = $this->mock(Hasher::class);

    $this->userRepo             = $this->mock(UserRepositoryInterface::class);
    $this->tokenRepo            = $this->mock(TokenRepositoryInterface::class);
    $this->tokenCreationService = $this->mock(TokenCreationServiceInterface::class);

    $this->useCase = new LoginUseCase(
        $this->userRepo,
        $this->tokenCreationService,
        $this->tokenRepo,
    );
});

it('returns failure when user not found', function () {
    $this->userRepo
        ->shouldReceive('findByIdentifier')
        ->with('john_doe')
        ->andReturn(null);

    $result = $this->useCase->execute('john_doe', 'any');

    expect($result)->toBeInstanceOf(AuthTokenResult::class);
    expect($result->success)->toBeFalse();
    expect($result->errorMessage)->toBe(__('auth.failed'));
});

it('returns failure when password is wrong', function () {
    $user = new User([
        'id'       => 1,
        'username' => 'jane',
        'password' => 'hashed-secret',
    ]);

    $this->userRepo
        ->shouldReceive('findByIdentifier')
        ->with('jane')
        ->andReturn($user);

    $this->hasher
        ->shouldReceive('check')
        ->with('wrong-password', $user->password)
        ->andReturn(false);

    $result = $this->useCase->execute('jane', 'wrong-password');

    expect($result->success)->toBeFalse();
    expect($result->errorMessage)->toBe(__('auth.failed'));
});

it('succeeds with valid credentials', function () {
    $user = new User([
        'id'       => 1,
        'username' => 'jane',
        'password' => 'hashed-correct',
    ]);

    $this->userRepo
        ->shouldReceive('findByIdentifier')
        ->with('jane')
        ->andReturn($user);

    $this->hasher
        ->shouldReceive('check')
        ->with('correct', $user->password)
        ->andReturn(true);

    $this->tokenRepo
        ->shouldReceive('revokeAllUserTokens')
        ->with($user)
        ->once();

    $pair = new TokenPairResult('access-token-123', 'refresh-token-456');
    $this->tokenCreationService
        ->shouldReceive('createNewTokenPair')
        ->with($user)
        ->andReturn($pair);

    $result = $this->useCase->execute('jane', 'correct');

    expect($result->success)->toBeTrue();
    expect($result->accessToken)->toBe('access-token-123');
    expect($result->refreshToken)->toBe('refresh-token-456');
    expect($result->user)->toBe($user);
});
