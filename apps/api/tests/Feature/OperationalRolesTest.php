<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Familly;
use App\Models\SessionCaisse;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $family        = Familly::query()->create(['name' => 'Boissons']);
    $this->article = Article::query()->create(['name' => 'Canette', 'price' => 500, 'familly_id' => $family->id, 'stock' => 10]);
});

it('publishes cashier and server roles in the administrator role list', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Sanctum::actingAs($admin, ['api:access']);
    $response = $this->getJson('/api/v1/roles')->assertOk();
    expect($response->getContent())->toContain('caissier', 'serveur', 'superviseur');
});

it('allows only servers to create an order', function (string $role): void {
    $actor = User::factory()->create();
    $actor->assignRole($role);
    if ($role === 'caissier') {
        SessionCaisse::query()->create(['user_id' => $actor->id, 'date_operationnelle' => now()->toDateString(), 'fond_initial' => 0, 'ouverte_le' => now()]);
    }
    Sanctum::actingAs($actor, ['api:access']);
    $response = $this->postJson('/api/v1/orders', ['cle_idempotence' => (string) Str::uuid(), 'type' => 'a_emporter', 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]]);
    if ($role === 'serveur') {
        $response->assertCreated();
        $this->assertDatabaseHas('orders', ['server_id' => $actor->id]);
    } else {
        $response->assertForbidden();
        $this->assertDatabaseCount('orders', 0);
    }
})->with(['serveur', 'admin', 'caissier', 'superviseur', 'cuisine', 'user']);

it('allows only cashiers to open cash sessions', function (string $role): void {
    $actor = User::factory()->create();
    $actor->assignRole($role);
    Sanctum::actingAs($actor, ['api:access']);
    $response = $this->postJson('/api/v1/caisse/ouvrir', ['date_operationnelle' => now()->toDateString(), 'fond_initial' => 1000]);
    if ($role === 'caissier') {
        $response->assertCreated();
    } else {
        $response->assertForbidden();
        $this->assertDatabaseCount('sessions_caisse', 0);
    }
})->with(['serveur', 'admin', 'caissier', 'superviseur', 'cuisine', 'user']);

it('provides supervisor statistics inventory cash and exports in read only mode', function (): void {
    $cashier = User::factory()->create(['username' => 'caissier-test']);
    $cashier->assignRole('caissier');
    $session    = SessionCaisse::query()->create(['user_id' => $cashier->id, 'date_operationnelle' => now()->toDateString(), 'fond_initial' => 1000, 'ouverte_le' => now()]);
    $supervisor = User::factory()->create();
    $supervisor->assignRole('superviseur');
    Sanctum::actingAs($supervisor, ['api:access']);
    $this->getJson('/api/v1/inventory')->assertOk()->assertJsonPath('can_manage', false);
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('can_manage', false)->assertJsonPath('current', null)->assertJsonPath('sessions.0.id', $session->id)->assertJsonPath('sessions.0.cashier', 'caissier-test');
    $this->getJson('/api/v1/reports/sales')->assertOk();
    $this->get('/api/v1/reports/sales/export?format=csv', ['Accept' => 'application/json'])->assertOk();
    foreach (['/caisse/ouvrir', '/caisse/' . $session->id . '/cloturer', '/encaissements', '/decaissements', '/paiements/1/remboursements', '/inventory/' . $this->article->id . '/movements', '/caisse/policy'] as $path) {
        $this->postJson('/api/v1' . $path, [])->assertForbidden();
    }
    $this->getJson('/api/v1/encaissements/1/recu')->assertForbidden();
    $this->assertDatabaseCount('mouvements_stock', 0);
    $this->assertDatabaseCount('encaissements', 0);
    expect($session->fresh()->cloturee_le)->toBeNull();
});

it('keeps supervisors read only when additional operational roles are assigned', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole(['superviseur', 'caissier', 'serveur', 'admin']);
    Sanctum::actingAs($actor, ['api:access']);
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('can_manage', false);
    $this->postJson('/api/v1/caisse/ouvrir', [])->assertForbidden();
    $this->postJson('/api/v1/caisse/policy', [])->assertForbidden();
    $this->postJson('/api/v1/orders', [])->assertForbidden();
    $this->putJson('/api/v1/articles/' . $this->article->id, [])->assertForbidden();
});

it('does not let custom permissions replace the required operational roles', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole('admin');
    foreach (['orders.create', 'cash.manage'] as $permission) {
        Spatie\Permission\Models\Permission::findOrCreate($permission, 'web');
        $actor->givePermissionTo($permission);
    }
    Sanctum::actingAs($actor, ['api:access']);
    $payload = ['cle_idempotence' => (string) Str::uuid(), 'type' => 'a_emporter', 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]];
    $this->postJson('/api/v1/orders', $payload)->assertForbidden();
    $this->postJson('/api/v1/caisse/ouvrir', ['fond_initial' => 1000, 'date_operationnelle' => now()->toDateString()])->assertForbidden();
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('can_manage', false);
    expect(fn () => app(App\Services\OrderService::class)->create($payload, $actor))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    expect(fn () => app(App\Services\CaisseService::class)->ouvrir($actor->id, '1000.00', now()->toDateString()))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    expect(fn () => app(App\Services\OrderSettlementService::class)->settle(new App\Models\Order, $actor->id))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('sessions_caisse', 0);
});

it('adds missing operational roles idempotently without changing existing assignments', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole('serveur');
    $roleId = Spatie\Permission\Models\Role::findByName('serveur', 'web')->id;
    Spatie\Permission\Models\Role::findByName('caissier', 'web')->delete();
    $migration = require database_path('migrations/2026_12_06_021459_ensure_server_and_cashier_roles_exist.php');
    $migration->up();
    $migration->up();
    expect(Spatie\Permission\Models\Role::query()->where('name', 'caissier')->count())->toBe(1)
        ->and(Spatie\Permission\Models\Role::findByName('serveur', 'web')->id)->toBe($roleId)
        ->and($actor->fresh()->hasRole('serveur'))->toBeTrue();
});

it('forbids administrators from taking orders even with operational roles and permissions', function (): void {
    $actor = User::factory()->create();
    $actor->assignRole(['admin', 'serveur', 'caissier']);
    Spatie\Permission\Models\Permission::findOrCreate('orders.create', 'web');
    $actor->givePermissionTo('orders.create');
    SessionCaisse::query()->create(['user_id' => $actor->id, 'date_operationnelle' => now()->toDateString(), 'fond_initial' => 0, 'ouverte_le' => now()]);
    Sanctum::actingAs($actor, ['api:access']);
    $this->postJson('/api/v1/orders', [])->assertForbidden();
    $payload = ['cle_idempotence' => (string) Str::uuid(), 'type' => 'a_emporter', 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]];
    $this->postJson('/api/v1/orders', $payload)->assertForbidden();
    expect(fn () => app(App\Services\OrderService::class)->create($payload, $actor))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    $this->assertDatabaseCount('orders', 0);
    expect($this->article->fresh()->stock)->toBe(10);
});

it('keeps administrators out of cash operations even with cashier roles and explicit permissions', function (array $roles): void {
    $actor = User::factory()->create();
    $actor->assignRole($roles);
    foreach (['cash.manage', 'cash.configure', 'corrections.manage'] as $permission) {
        Spatie\Permission\Models\Permission::findOrCreate($permission, 'web');
        $actor->givePermissionTo($permission);
    }
    $session = SessionCaisse::query()->create(['user_id' => $actor->id, 'date_operationnelle' => now()->toDateString(), 'fond_initial' => 1000, 'ouverte_le' => now()]);
    Sanctum::actingAs($actor, ['api:access']);
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('can_manage', false)->assertJsonPath('can_configure', true)->assertJsonPath('current', null);
    $this->getJson('/api/v1/orders')->assertOk();
    $this->postJson('/api/v1/caisse/ouvrir', ['date_operationnelle' => now()->toDateString(), 'fond_initial' => 1000])->assertForbidden();
    $this->postJson('/api/v1/caisse/' . $session->id . '/cloturer', ['montant_compte' => 1000])->assertForbidden();
    foreach (['encaissements', 'decaissements', 'paiements/1/remboursements', 'preparations/1/issue', 'preparations/1/prints'] as $path) {
        $this->postJson('/api/v1/' . $path, [])->assertForbidden();
    }
    $this->getJson('/api/v1/encaissements/1/recu')->assertForbidden();
    $this->getJson('/api/v1/preparations/1/prints/' . Str::uuid())->assertForbidden();
    $denied = Illuminate\Auth\Access\AuthorizationException::class;
    expect(fn () => app(App\Services\CaisseService::class)->ouvrir($actor->id, '0.00', now()->toDateString()))->toThrow($denied);
    expect(fn () => app(App\Services\CaisseService::class)->cloturer($session->id, $actor->id, '1000.00', null))->toThrow($denied);
    expect(fn () => app(App\Services\EncaissementService::class)->encaisser($actor->id, $session->id, [], '1.00', '0.00', 'especes', (string) Str::uuid()))->toThrow($denied);
    expect(fn () => app(App\Services\CorrectionService::class)->refund(new App\Models\Paiement, $actor, $session->id, '1.00', 'Test', (string) Str::uuid()))->toThrow($denied);
    expect(fn () => app(App\Services\CorrectionService::class)->outflow($actor, $session->id, '1.00', 'achat', 'Test', null, (string) Str::uuid()))->toThrow($denied);
    expect(fn () => app(App\Services\PreparationPrintService::class)->generate(new App\Models\BonPreparation, $actor, (string) Str::uuid(), true))->toThrow($denied);
    expect($session->fresh()->cloturee_le)->toBeNull();
    $this->assertDatabaseCount('sessions_caisse', 1);
    foreach (['encaissements', 'paiements', 'remboursements', 'decaissements', 'impressions', 'evenements_audit'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
})->with([
    'admin'                    => [['admin']],
    'admin and cashier'        => [['admin', 'caissier']],
    'admin cashier and server' => [['admin', 'caissier', 'serveur']],
]);

it('reserves payment configuration for administrators without requiring a cash session', function (string $role): void {
    $actor = User::factory()->create();
    $actor->assignRole($role);
    if ($role === 'caissier') {
        SessionCaisse::query()->create(['user_id' => $actor->id, 'date_operationnelle' => now()->toDateString(), 'fond_initial' => 0, 'ouverte_le' => now()]);
        Spatie\Permission\Models\Permission::findOrCreate('cash.configure', 'web');
        $actor->givePermissionTo('cash.configure');
    }
    Sanctum::actingAs($actor, ['api:access']);
    $policy   = ['modes' => ['especes' => true, 'mobile_money' => false, 'carte' => false, 'autre' => false], 'partial_payments' => false, 'discounts' => false];
    $response = $this->postJson('/api/v1/caisse/policy', $policy);
    if ($role === 'admin') {
        $response->assertOk()->assertJsonPath('partial_payments', false);
        $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('can_manage', false)->assertJsonPath('can_configure', true);
        $this->assertDatabaseCount('sessions_caisse', 0);
    } else {
        $response->assertForbidden();
        expect(fn () => app(App\Services\CashPolicyService::class)->update($actor, $policy))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    }
})->with(['admin', 'caissier', 'serveur', 'superviseur', 'cuisine', 'user']);

it('lets a server add a table without editing existing tables or catalog families', function (): void {
    $server = User::factory()->create();
    $server->assignRole('serveur');
    Sanctum::actingAs($server, ['api:access']);
    $id = $this->postJson('/api/v1/tables', ['label' => 'Terrasse supplémentaire'])->assertCreated()->json('id');
    $this->putJson('/api/v1/tables/' . $id, ['label' => 'Autre'])->assertForbidden();
    $this->postJson('/api/v1/families', ['name' => 'Autre'])->assertForbidden();
    $this->assertDatabaseHas('tables', ['id' => $id, 'label' => 'Terrasse supplémentaire']);
    $this->assertDatabaseHas('evenements_audit', ['user_id' => $server->id, 'action' => 'table.creee']);
    $this->postJson('/api/v1/orders', ['type' => 'sur_place', 'table_id' => $id, 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]])->assertCreated();
});
