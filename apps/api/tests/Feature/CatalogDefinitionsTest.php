<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\EvenementAudit;
use App\Models\EvenementSynchronisation;
use App\Models\Familly;
use App\Models\Order;
use App\Models\Table;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->orderServer = User::factory()->create();
    $this->orderServer->assignRole('serveur');
    Sanctum::actingAs($this->admin, ['api:access']);
    $this->family       = Familly::query()->create(['name' => 'boisson']);
    $this->article      = Article::query()->create(['name' => 'Canette', 'price' => 500, 'familly_id' => $this->family->id, 'stock' => 10]);
    $this->table        = Table::query()->create(['label' => 'Table N01']);
    $this->orderPayload = ['type' => 'sur_place', 'table_id' => $this->table->id, 'cle_idempotence' => (string) Str::uuid(), 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]];
});

it('creates edits and reactivates families without detaching articles', function (): void {
    $id = $this->postJson('/api/v1/families', ['name' => 'Desserts', 'description' => 'Sucrés'])->assertCreated()->assertJsonPath('active', true)->assertJsonPath('articles_count', 0)->json('id');
    $this->putJson('/api/v1/families/' . $this->family->id, ['name' => 'Boissons fraîches', 'description' => 'Canettes', 'active' => false])->assertOk()->assertJsonPath('articles_count', 1)->assertJsonPath('active', false);
    $this->getJson('/api/v1/families')->assertOk()->assertJsonCount(2);
    expect($this->article->fresh()->familly_id)->toBe($this->family->id)->and($this->article->fresh()->active)->toBeTrue();
    $this->assertDatabaseHas('evenements_audit', ['action' => 'famille.creee', 'objet_type' => 'family']);
    $this->assertDatabaseHas('evenements_synchronisation', ['type' => 'family.updated', 'objet_uuid' => $this->family->uuid]);
    $audit = EvenementAudit::query()->where('action', 'famille.modifiee')->firstOrFail();
    expect($audit->avant['active'])->toBeTrue()->and($audit->apres['active'])->toBeFalse();
    $this->putJson('/api/v1/families/' . $this->family->id, ['name' => 'Boissons fraîches', 'active' => true])->assertOk()->assertJsonPath('active', true);
    $this->getJson('/api/v1/articles?active=1')->assertOk()->assertJsonCount(1);
    expect(Familly::query()->findOrFail($id)->name)->toBe('Desserts');
});

it('blocks new lines in inactive families but preserves accepted retries and historical orders', function (): void {
    $id = postOrderAsServer('/api/v1/orders', $this->orderPayload, $this->orderServer)->assertCreated()->json('id');
    $this->putJson('/api/v1/families/' . $this->family->id, ['name' => 'boisson', 'active' => false])->assertOk();
    $this->getJson('/api/v1/articles?active=1')->assertOk()->assertJsonCount(0);
    $this->getJson('/api/v1/articles')->assertOk()->assertJsonCount(1);
    $otherTable = Table::query()->create(['label' => 'Comptoir']);
    postOrderAsServer('/api/v1/orders', [...$this->orderPayload, 'table_id' => $otherTable->id, 'cle_idempotence' => (string) Str::uuid()], $this->orderServer)->assertUnprocessable()->assertJsonValidationErrors('items');
    postOrderAsServer('/api/v1/orders/' . $id . '/complements', ['cle_idempotence' => (string) Str::uuid(), 'items' => $this->orderPayload['items']], $this->orderServer)->assertUnprocessable();
    postOrderAsServer('/api/v1/orders', $this->orderPayload, $this->orderServer)->assertSuccessful()->assertJsonPath('id', $id);
    $this->getJson('/api/v1/orders/' . $id)->assertOk();
    expect($this->article->fresh()->stock)->toBe(9);
    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('bons_preparation', 1);
    $this->assertDatabaseCount('order_items', 1);
});

it('renames and disables tables while retaining their identity and existing orders', function (): void {
    $id   = postOrderAsServer('/api/v1/orders', $this->orderPayload, $this->orderServer)->assertCreated()->json('id');
    $uuid = $this->table->uuid;
    $this->putJson('/api/v1/tables/' . $this->table->id, ['label' => 'Terrasse 1', 'description' => 'Extérieur', 'active' => false])->assertOk()->assertJsonPath('uuid', $uuid)->assertJsonPath('active', false)->assertJsonPath('label', 'Terrasse 1');
    expect(Order::query()->findOrFail($id)->table_id)->toBe($this->table->id);
    postOrderAsServer('/api/v1/orders', [...$this->orderPayload, 'cle_idempotence' => (string) Str::uuid()], $this->orderServer)->assertUnprocessable()->assertJsonValidationErrors('table_id');
    postOrderAsServer('/api/v1/orders', $this->orderPayload, $this->orderServer)->assertSuccessful()->assertJsonPath('id', $id);
    postOrderAsServer('/api/v1/orders/' . $id . '/complements', ['cle_idempotence' => (string) Str::uuid(), 'items' => $this->orderPayload['items']], $this->orderServer)->assertSuccessful();
    $this->getJson('/api/v1/tables')->assertOk()->assertJsonCount(1);
    $this->assertDatabaseHas('evenements_audit', ['action' => 'table.modifiee', 'objet_uuid' => $uuid]);
    $this->putJson('/api/v1/tables/' . $this->table->id, ['label' => 'Terrasse 1', 'active' => true])->assertOk()->assertJsonPath('available', false);
    postOrderAsServer('/api/v1/orders', [...$this->orderPayload, 'cle_idempotence' => (string) Str::uuid()], $this->orderServer)->assertUnprocessable()->assertJsonValidationErrors('table_id');
    Order::query()->findOrFail($id)->update(['status' => 'paid']);
    postOrderAsServer('/api/v1/orders', [...$this->orderPayload, 'cle_idempotence' => (string) Str::uuid()], $this->orderServer)->assertCreated();
});

it('does not create duplicate audit or outbox events for unchanged updates', function (): void {
    foreach ([['tables', $this->table->id, ['label' => 'Table N01', 'active' => true]], ['families', $this->family->id, ['name' => 'boisson', 'active' => true]]] as [$path, $id, $data]) {
        $this->putJson('/api/v1/' . $path . '/' . $id, $data)->assertOk();
    }
    $this->assertDatabaseCount('evenements_audit', 0);
    $this->assertDatabaseCount('evenements_synchronisation', 0);
});

it('validates duplicate names missing labels and statuses', function (): void {
    $this->postJson('/api/v1/families', ['name' => 'boisson'])->assertUnprocessable();
    $other = Familly::query()->create(['name' => 'Autre']);
    $this->putJson('/api/v1/families/' . $other->id, ['name' => 'boisson'])->assertUnprocessable();
    $otherTable = Table::query()->create(['label' => 'Autre']);
    $this->putJson('/api/v1/tables/' . $otherTable->id, ['label' => 'Table N01'])->assertUnprocessable();
    $this->putJson('/api/v1/tables/' . $this->table->id, ['label' => ''])->assertUnprocessable();
    $this->putJson('/api/v1/families/' . $this->family->id, ['name' => 'boisson', 'active' => 'invalid'])->assertUnprocessable();
    $this->postJson('/api/v1/families', ['name' => 'Test', 'description' => str_repeat('a', 256)])->assertUnprocessable();
    $this->putJson('/api/v1/tables/999999', ['label' => 'Absent'])->assertNotFound();
    $this->putJson('/api/v1/families/999999', ['name' => 'Absente'])->assertNotFound();
});

it('restricts changes to administrators at the API and service boundaries', function (): void {
    $user = User::factory()->create();
    $user->assignRole('superviseur');
    Sanctum::actingAs($user, ['api:access']);
    $this->postJson('/api/v1/families', ['name' => 'Nouveau'])->assertForbidden();
    $this->putJson('/api/v1/families/' . $this->family->id, ['name' => 'Changé'])->assertForbidden();
    $this->putJson('/api/v1/tables/' . $this->table->id, ['label' => 'Changé'])->assertForbidden();
    expect(fn () => app(App\Services\CatalogDefinitionService::class)->save($this->table, ['active' => false], $user))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});

it('rolls definition changes and audit back if outbox persistence fails', function (): void {
    EvenementSynchronisation::creating(function (): void {
        throw new RuntimeException('Outbox unavailable');
    });
    try {
        $this->putJson('/api/v1/families/' . $this->family->id, ['name' => 'Erreur', 'active' => false])->assertServerError();
        $this->putJson('/api/v1/tables/' . $this->table->id, ['label' => 'Erreur', 'active' => false])->assertServerError();
        expect($this->family->fresh()->name)->toBe('boisson')->and($this->family->fresh()->active)->toBeTrue()->and($this->table->fresh()->label)->toBe('Table N01')->and($this->table->fresh()->active)->toBeTrue();
        $this->assertDatabaseCount('evenements_audit', 0);
    } finally {
        EvenementSynchronisation::flushEventListeners();
        EvenementSynchronisation::clearBootedModels();
    }
});
