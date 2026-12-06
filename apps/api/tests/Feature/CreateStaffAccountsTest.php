<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('creates the requested active staff with one role and stable UUIDs without verifying email', function (): void {
    $this->artisan('staff:create', ['--domain' => 'Restaurant.Example.test'])
        ->expectsQuestion('Mot de passe initial commun (8 caractères minimum)', 'Formation@2026')
        ->expectsQuestion('Confirmez le mot de passe initial', 'Formation@2026')
        ->expectsOutputToContain('16 compte(s) créé(s), 0 compte(s) conservé(s).')
        ->doesntExpectOutputToContain('Formation@2026')
        ->assertSuccessful();

    expect(User::count())->toBe(16)
        ->and(User::role('serveur')->count())->toBe(10)
        ->and(User::role('admin')->count())->toBe(3)
        ->and(User::role('caissier')->count())->toBe(3);
    foreach (User::with('roles')->get() as $user) {
        expect($user->roles)->toHaveCount(1)
            ->and($user->active)->toBeTrue()
            ->and($user->email_verified_at)->toBeNull()
            ->and(Str::isUuid($user->uuid))->toBeTrue()
            ->and($user->email)->toBe($user->username . '@restaurant.example.test')
            ->and(Hash::check('Formation@2026', $user->password))->toBeTrue();
    }
    expect(User::where('username', 'admin01')->firstOrFail()->can('settings:write'))->toBeTrue();
});

it('fills only missing accounts then does nothing on retry preserving passwords profiles and inactive status', function (): void {
    $existing = User::factory()->create([
        'username' => 'serveur01', 'email' => 'serveur01@restaurant.test', 'active' => false, 'firstname' => 'Personnel existant',
    ]);
    $existing->assignRole('serveur');
    $attributes = $existing->fresh()->getAttributes();
    $this->artisan('staff:create', ['--domain' => 'restaurant.test'])
        ->expectsQuestion('Mot de passe initial commun (8 caractères minimum)', 'Formation@2026')
        ->expectsQuestion('Confirmez le mot de passe initial', 'Formation@2026')
        ->expectsOutputToContain('15 compte(s) créé(s), 1 compte(s) conservé(s).')->assertSuccessful();
    $before = User::orderBy('id')->get()->map->getAttributes()->all();
    $this->artisan('staff:create', ['--domain' => 'restaurant.test', '--no-interaction' => true])
        ->expectsOutputToContain('0 compte(s) créé(s), 16 compte(s) conservé(s).')->assertSuccessful();
    expect($existing->fresh()->getAttributes())->toBe($attributes)
        ->and(User::orderBy('id')->get()->map->getAttributes()->all())->toBe($before);
});

it('rejects conflicting existing accounts without overwriting or creating accounts', function (string $conflict): void {
    $existing = User::factory()->create([
        'username' => $conflict === 'email' ? 'autre-personne' : 'caissier03',
        'email'    => $conflict === 'domain' ? 'autre@restaurant.test' : 'caissier03@restaurant.test',
    ]);
    $existing->assignRole($conflict === 'role' ? 'admin' : 'caissier');
    if ($conflict === 'multiple_roles') {
        $existing->assignRole('serveur');
    }
    if ($conflict === 'deleted') {
        $existing->delete();
    }
    $before = $existing->fresh()->getAttributes();
    $this->artisan('staff:create', ['--domain' => 'restaurant.test'])
        ->expectsOutputToContain('Conflit pour caissier03')->assertFailed();
    expect(User::withTrashed()->count())->toBe(1)
        ->and($existing->fresh()->getAttributes())->toBe($before);
})->with(['role', 'email', 'domain', 'multiple_roles', 'deleted']);

it('rejects invalid email domains before requesting a password', function (string $domain): void {
    $this->artisan('staff:create', ['--domain' => $domain])
        ->expectsOutputToContain('Renseignez un domaine e-mail valide')->assertFailed();
    expect(User::count())->toBe(0);
})->with(['', 'https://restaurant.test', 'restaurant.test/path', 'invalid domain.test', str_repeat('a', 250) . '.test']);

it('rejects short mismatched and oversized passwords without creating users', function (string $password, string $confirmation): void {
    $this->artisan('staff:create', ['--domain' => 'restaurant.test'])
        ->expectsQuestion('Mot de passe initial commun (8 caractères minimum)', $password)
        ->expectsQuestion('Confirmez le mot de passe initial', $confirmation)
        ->expectsOutputToContain('Mot de passe invalide')->assertFailed();
    expect(User::count())->toBe(0);
})->with([['court', 'court'], ['Formation@2026', 'different'], [str_repeat('é', 40), str_repeat('é', 40)]]);

it('requires an interactive terminal for new passwords and seeded roles', function (): void {
    $this->artisan('staff:create', ['--domain' => 'restaurant.test', '--no-interaction' => true])
        ->expectsOutputToContain('terminal interactif')->assertFailed();
    Role::where('name', 'caissier')->firstOrFail()->delete();
    $this->artisan('staff:create', ['--domain' => 'restaurant.test'])
        ->expectsOutputToContain('RoleSeeder')->assertFailed();
    expect(User::count())->toBe(0);
});

it('refuses creating operational staff on the read only replica', function (): void {
    config(['sync.mode' => 'replica']);
    $this->artisan('staff:create', ['--domain' => 'restaurant.test'])
        ->expectsOutputToContain('uniquement sur l’installation locale')->assertFailed();
    expect(User::count())->toBe(0);
});

it('does not overlap another staff creation command', function (): void {
    $lock = Cache::store('file')->lock('staff:create', 600);
    expect($lock->get())->toBeTrue();
    try {
        $this->artisan('staff:create', ['--domain' => 'restaurant.test'])
            ->expectsOutputToContain('déjà en cours')->assertFailed();
        expect(User::count())->toBe(0);
    } finally {
        $lock->release();
    }
});

it('rolls back users roles and sync events if a later creation fails', function (): void {
    Exceptions::fake();
    Event::listen('eloquent.creating: ' . User::class, function (User $user): void {
        if ($user->username === 'serveur05') {
            throw new RuntimeException('Simulated creation failure');
        }
    });
    $this->artisan('staff:create', ['--domain' => 'restaurant.test'])
        ->expectsQuestion('Mot de passe initial commun (8 caractères minimum)', 'Formation@2026')
        ->expectsQuestion('Confirmez le mot de passe initial', 'Formation@2026')
        ->expectsOutputToContain('aucun nouveau compte conservé')->assertFailed();
    expect(User::count())->toBe(0);
    $this->assertDatabaseCount('model_has_roles', 0);
    $this->assertDatabaseCount('evenements_synchronisation', 0);
    Exceptions::assertReported(RuntimeException::class);
});
