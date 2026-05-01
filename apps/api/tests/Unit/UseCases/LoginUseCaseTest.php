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

// -----------------------------------------------------------------------------
// Préparation des mocks (beforeEach)
// -----------------------------------------------------------------------------
beforeEach(function () {
    // Mock du Translator pour que __() fonctionne sans erreur
    $this->mock(Translator::class, function ($mock) {
        $mock->shouldReceive('get')
            ->andReturnUsing(function ($key, $replace = [], $locale = null) {
                // Retourne une chaîne simple, mais on peut tester avec des clés précises
                return $key;
            });
    });

    // Mock du Hasher (Hash)
    $this->hasher = $this->mock(Hasher::class);

    // Mocks des autres dépendances
    $this->userRepo             = $this->mock(UserRepositoryInterface::class);
    $this->tokenRepo            = $this->mock(TokenRepositoryInterface::class);
    $this->tokenCreationService = $this->mock(TokenCreationServiceInterface::class);

    // Instanciation du use case avec les mocks
    $this->useCase = new LoginUseCase(
        $this->userRepo,
        $this->tokenCreationService,
        $this->tokenRepo,
    );
});

// -----------------------------------------------------------------------------
// 1. Échec : identifiant introuvable
// -----------------------------------------------------------------------------
it('returns failure when user not found', function () {
    $this->userRepo
        ->shouldReceive('findByIdentifier')
        ->with('john_doe')
        ->andReturn(null);

    // Le hasher ne sera pas appelé car l'utilisateur est null
    // (on peut éventuellement s'assurer qu'il n'est pas appelé)

    $result = $this->useCase->execute('john_doe', 'any');

    expect($result)->toBeInstanceOf(AuthTokenResult::class);
    expect($result->success)->toBeFalse();
    expect($result->errorMessage)->toBe(__('auth.failed'));
});

// -----------------------------------------------------------------------------
// 2. Échec : mot de passe incorrect
// -----------------------------------------------------------------------------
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

    // On simule que la vérification échoue
    $this->hasher
        ->shouldReceive('check')
        ->with('wrong-password', $user->password)
        ->andReturn(false);

    $result = $this->useCase->execute('jane', 'wrong-password');

    expect($result->success)->toBeFalse();
    expect($result->errorMessage)->toBe(__('auth.failed'));
});

// -----------------------------------------------------------------------------
// 3. Succès
// -----------------------------------------------------------------------------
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

    // Vérification mot de passe réussie
    $this->hasher
        ->shouldReceive('check')
        ->with('correct', $user->password)
        ->andReturn(true);

    // TokenRepo : s'attendre à la révocation
    $this->tokenRepo
        ->shouldReceive('revokeAllUserTokens')
        ->with($user)
        ->once();

    // TokenCreationService : retourner une paire de tokens factice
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
