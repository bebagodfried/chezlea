<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\EvenementAudit;
use App\Models\Familly;
use App\Models\Order;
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
    $family        = Familly::query()->create(['name' => 'boisson', 'description' => '']);
    $this->payload = ['name' => 'Canette', 'price' => 500, 'familly_id' => $family->id];
    $this->article = Article::query()->create([...$this->payload, 'stock' => 20]);
});

it('preserves existing defaults and exposes configurable catalogue fields', function (): void {
    $this->postJson('/api/v1/articles', $this->payload)->assertCreated()
        ->assertJsonPath('active', true)->assertJsonPath('unit', 'pièce')->assertJsonPath('stock_threshold', 5);
    $this->postJson('/api/v1/articles', [...$this->payload, 'active' => false, 'unit' => 'canette', 'stock_threshold' => 12])
        ->assertCreated()->assertJsonPath('active', false)->assertJsonPath('unit', 'canette')->assertJsonPath('stock_threshold', 12);
});

it('audits and synchronizes catalogue changes without altering stock or old order lines', function (): void {
    $id = postOrderAsServer('/api/v1/orders', ['type' => 'a_emporter', 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]], $this->orderServer)->assertCreated()->json('id');
    $this->putJson('/api/v1/articles/' . $this->article->id, [...$this->payload, 'name' => 'Nouveau nom', 'price' => 800, 'active' => false, 'unit' => 'canette', 'stock_threshold' => 15])
        ->assertOk()->assertJsonPath('stock', 19)->assertJsonPath('active', false);
    $line = Order::query()->findOrFail($id)->orderItems()->firstOrFail();
    expect($line->price)->toBe(500)->and($line->designation)->toBe('Canette');
    $audit = EvenementAudit::query()->where('action', 'article.modifie')->firstOrFail();
    expect($audit->avant['active'])->toBeTrue()->and($audit->apres['active'])->toBeFalse()->and($audit->apres['stock_threshold'])->toBe(15);
    $event = App\Models\EvenementSynchronisation::query()->where('type', 'article.updated')->firstOrFail();
    expect(json_encode($event->toArray(), JSON_THROW_ON_ERROR))->toContain('stock_threshold', 'canette');
    $this->assertDatabaseCount('mouvements_stock', 1);
    $this->getJson('/api/v1/articles?active=1')->assertOk()->assertJsonCount(0);
    $this->getJson('/api/v1/articles?active=0')->assertOk()->assertJsonCount(1);
    $this->getJson('/api/v1/articles')->assertOk()->assertJsonCount(1);
    $this->getJson('/api/v1/articles?active=invalid')->assertUnprocessable();
    $this->putJson('/api/v1/articles/' . $this->article->id, [...$this->payload, 'active' => true])->assertOk()->assertJsonPath('active', true)->assertJsonPath('unit', 'canette');
});

it('rejects inactive articles atomically even in a stale cart', function (): void {
    $inactive = Article::query()->create([...$this->payload, 'active' => false, 'stock' => 8]);
    postOrderAsServer('/api/v1/orders', ['type' => 'a_emporter', 'items' => [
        ['article_id' => $this->article->id, 'quantity' => 1], ['article_id' => $inactive->id, 'quantity' => 1],
    ]], $this->orderServer)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect($this->article->fresh()->stock)->toBe(20)->and($inactive->fresh()->stock)->toBe(8);
    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('bons_preparation', 0);
    $this->assertDatabaseCount('mouvements_stock', 0);
});

it('replays accepted orders and complements after deactivation but rejects new complements', function (): void {
    $data       = ['cle_idempotence' => (string) Str::uuid(), 'type' => 'a_emporter', 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]];
    $id         = postOrderAsServer('/api/v1/orders', $data, $this->orderServer)->assertCreated()->json('id');
    $complement = ['cle_idempotence' => (string) Str::uuid(), 'items' => $data['items']];
    postOrderAsServer('/api/v1/orders/' . $id . '/complements', $complement, $this->orderServer)->assertSuccessful();
    $this->article->update(['active' => false]);
    postOrderAsServer('/api/v1/orders', $data, $this->orderServer)->assertSuccessful()->assertJsonPath('id', $id);
    postOrderAsServer('/api/v1/orders/' . $id . '/complements', $complement, $this->orderServer)->assertSuccessful();
    postOrderAsServer('/api/v1/orders/' . $id . '/complements', [...$complement, 'cle_idempotence' => (string) Str::uuid()], $this->orderServer)->assertUnprocessable();
    expect($this->article->fresh()->stock)->toBe(18);
    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('bons_preparation', 2);
    $this->assertDatabaseCount('order_items', 2);
});

it('uses each article threshold including zero while retaining inactive inventory', function (): void {
    $this->article->update(['stock' => 10, 'stock_threshold' => 12, 'unit' => 'canette', 'active' => false]);
    Article::query()->create([...$this->payload, 'stock' => 3, 'stock_threshold' => 2]);
    Article::query()->create([...$this->payload, 'stock' => 2, 'stock_threshold' => 2]);
    Article::query()->create([...$this->payload, 'stock' => 1, 'stock_threshold' => 0]);
    Article::query()->create([...$this->payload, 'stock' => 0, 'stock_threshold' => 0]);
    Article::query()->create([...$this->payload, 'stock' => null, 'stock_threshold' => 100]);
    $response = $this->getJson('/api/v1/inventory?stock=low')->assertOk()->assertJsonPath('summary.low', 2)->assertJsonPath('summary.out', 1)->assertJsonPath('summary.tracked', 5)->assertJsonPath('summary.untracked', 1)->assertJsonCount(2, 'articles.data');
    $row      = collect($response->json('articles.data'))->firstWhere('id', $this->article->id);
    expect($row['stock_threshold'])->toBe(12)->and($row['unit'])->toBe('canette')->and($row['active'])->toBeFalse();
});

it('validates catalogue configuration', function (array $invalid): void {
    $this->postJson('/api/v1/articles', [...$this->payload, ...$invalid])->assertUnprocessable();
    $this->putJson('/api/v1/articles/' . $this->article->id, [...$this->payload, ...$invalid])->assertUnprocessable();
})->with([
    [['active' => 'unknown']], [['stock_threshold'           => -1]], [['stock_threshold' => 1.5]],
    [['stock_threshold' => 1000000001]], [['stock_threshold' => null]], [['unit' => '']], [['unit' => str_repeat('x', 33)]],
]);

it('keeps configuration administrator only', function (): void {
    Spatie\Permission\Models\Role::findOrCreate('serveur', 'web');
    $server = User::factory()->create();
    $server->assignRole('serveur');
    Sanctum::actingAs($server, ['api:access']);
    $this->putJson('/api/v1/articles/' . $this->article->id, [...$this->payload, 'active' => false])->assertForbidden();
    expect($this->article->fresh()->active)->toBeTrue();
});

it('rolls configuration and audit back if synchronization fails', function (): void {
    App\Models\EvenementSynchronisation::creating(function (): void {
        throw new RuntimeException('Outbox unavailable');
    });
    try {
        $this->putJson('/api/v1/articles/' . $this->article->id, [...$this->payload, 'active' => false, 'unit' => 'canette', 'stock_threshold' => 15])->assertServerError();
        expect($this->article->fresh()->active)->toBeTrue()->and($this->article->fresh()->stock_threshold)->toBe(5);
        $this->assertDatabaseCount('evenements_audit', 0);
    } finally {
        App\Models\EvenementSynchronisation::flushEventListeners();
        App\Models\EvenementSynchronisation::clearBootedModels();
    }
});
