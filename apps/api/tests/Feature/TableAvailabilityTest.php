<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Familly;
use App\Models\Order;
use App\Models\Table;
use App\Models\User;
use App\Services\CaisseService;
use App\Services\EncaissementService;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->server = User::factory()->create();
    $this->server->assignRole('serveur');
    $this->family  = Familly::query()->create(['name' => 'Boissons']);
    $this->article = Article::query()->create(['name' => 'Canette', 'price' => 500, 'familly_id' => $this->family->id, 'stock' => 10]);
    $this->table   = Table::query()->create(['label' => 'Terrasse']);
    $this->payload = [
        'cle_idempotence' => (string) Str::uuid(),
        'type'            => 'sur_place',
        'table_id'        => $this->table->id,
        'items'           => [['article_id' => $this->article->id, 'quantity' => 2]],
    ];
    Sanctum::actingAs($this->admin, ['api:access']);
});

it('marks a table unavailable while its order is open and frees it after payment', function (): void {
    $this->getJson('/api/v1/tables')->assertOk()->assertJsonPath('0.active', true)->assertJsonPath('0.available', true);

    $response = postOrderAsServer('/api/v1/orders', $this->payload, $this->server)->assertCreated();
    $id       = (int) $response->json('id');

    $this->getJson('/api/v1/tables')->assertOk()->assertJsonPath('0.active', true)->assertJsonPath('0.available', false);
    postOrderAsServer('/api/v1/orders', [...$this->payload, 'cle_idempotence' => (string) Str::uuid()], $this->server)->assertUnprocessable()->assertJsonValidationErrors('table_id');
    postOrderAsServer('/api/v1/orders', $this->payload, $this->server)->assertOk()->assertJsonPath('id', $id);
    $this->putJson('/api/v1/tables/' . $this->table->id, ['label' => 'Terrasse'])->assertOk()->assertJsonPath('available', false);

    $cashier = User::factory()->create();
    $cashier->assignRole('caissier');
    $session = app(CaisseService::class)->ouvrir($cashier->id, '0.00', now()->toDateString());
    app(EncaissementService::class)->encaisser($cashier->id, $session->id, [$id], '1000.00', '0.00', 'especes', (string) Str::uuid());

    expect(Order::query()->findOrFail($id)->status)->toBe('paid');
    $this->getJson('/api/v1/tables')->assertOk()->assertJsonPath('0.available', true);
    postOrderAsServer('/api/v1/orders', [...$this->payload, 'cle_idempotence' => (string) Str::uuid()], $this->server)->assertCreated();
});

it('frees a table once its order is no longer open', function (string $status): void {
    $order = Order::query()->create([
        'server_id' => $this->server->id,
        'table_id'  => $this->table->id,
        'type'      => 'sur_place',
        'status'    => 'pending',
        'total'     => 500,
    ]);
    $this->getJson('/api/v1/tables')->assertOk()->assertJsonPath('0.available', false);

    $order->update(['status' => $status]);

    $this->getJson('/api/v1/tables')->assertOk()->assertJsonPath('0.available', true);
})->with(['paid', 'cancelled', 'canceled']);

it('does not block a table for takeaway orders', function (): void {
    postOrderAsServer('/api/v1/orders', [...$this->payload, 'type' => 'a_emporter', 'table_id' => null], $this->server)->assertCreated();

    $this->getJson('/api/v1/tables')->assertOk()->assertJsonPath('0.available', true);
});
