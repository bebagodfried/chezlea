<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\EvenementAudit;
use App\Models\Familly;
use App\Models\Order;
use App\Models\SessionCaisse;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->server = User::factory()->create();
    $this->server->assignRole('serveur');
    $family        = Familly::query()->create(['name' => 'Repas']);
    $this->article = Article::query()->create(['name' => 'Plat', 'price' => 1500, 'familly_id' => $family->id, 'stock' => 10]);
    Sanctum::actingAs($this->server, ['api:access']);
    $id = $this->postJson('/api/v1/orders', [
        'type'  => 'a_emporter', 'cle_idempotence' => (string) Str::uuid(),
        'items' => [['article_id' => $this->article->id, 'quantity' => 1]],
    ])->assertCreated()->json('id');
    $this->order = Order::query()->findOrFail($id);
});

it('hands over after validation without settling the order and permits safe retries', function (): void {
    $url = '/api/v1/orders/' . $this->order->id;
    $this->getJson('/api/v1/orders')->assertJsonCount(1);
    $this->postJson($url . '/serve')->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('solde', '1500.00')->assertJsonPath('preparations.0.status', 'served');
    $this->postJson($url . '/serve')->assertOk();
    $this->getJson('/api/v1/orders')->assertJsonCount(0);
    $this->getJson($url)->assertOk();
    $this->getJson('/api/v1/orders?include_served=1')->assertJsonCount(1)->assertJsonPath('0.solde', '1500.00');
    expect($this->order->fresh()->total)->toBe(1500)->and($this->article->fresh()->stock)->toBe(9)
        ->and(EvenementAudit::query()->where('action', 'preparation.served')->count())->toBe(1);
    $this->assertDatabaseCount('paiements', 0);
    $this->assertDatabaseCount('mouvements_stock', 1);
    $this->assertDatabaseCount('impressions', 2);
    $cashier = User::factory()->create();
    $cashier->assignRole('caissier');
    $session = SessionCaisse::query()->create(['user_id' => $cashier->id, 'date_operationnelle' => now()->toDateString(), 'fond_initial' => 0, 'ouverte_le' => now()]);
    Sanctum::actingAs($cashier, ['api:access']);
    $this->getJson('/api/v1/orders')->assertJsonCount(1)->assertJsonPath('0.solde', '1500.00');
    app(App\Services\EncaissementService::class)->encaisser($cashier->id, $session->id, [$this->order->id], '1500.00', '0.00', 'especes', (string) Str::uuid());
    expect($this->order->fresh()->status)->toBe('paid');
});

it('resurfaces a new complement and hands over all remaining batches together', function (): void {
    $url = '/api/v1/orders/' . $this->order->id;
    $this->postJson($url . '/serve')->assertOk();
    $this->postJson($url . '/complements', ['cle_idempotence' => (string) Str::uuid(), 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]])->assertCreated();
    $this->getJson('/api/v1/orders')->assertJsonCount(1);
    $this->postJson($url . '/serve')->assertOk()->assertJsonPath('preparations.1.status', 'served');
    $this->getJson('/api/v1/orders')->assertJsonCount(0);
    expect(EvenementAudit::query()->where('action', 'preparation.served')->count())->toBe(2);
});

it('forbids handover by anyone except the assigned server', function (string $role): void {
    Role::findOrCreate($role, 'web');
    $other = User::factory()->create();
    $other->assignRole($role);
    if ($role === 'caissier') {
        SessionCaisse::query()->create(['user_id' => $other->id, 'date_operationnelle' => now()->toDateString(), 'fond_initial' => 0, 'ouverte_le' => now()]);
    }
    Sanctum::actingAs($other, ['api:access']);
    $this->postJson('/api/v1/orders/' . $this->order->id . '/serve')->assertForbidden();
    $this->patchJson('/api/v1/preparations/' . $this->order->preparations()->firstOrFail()->id, ['status' => 'served', 'expected_status' => 'pending'])->assertForbidden();
    expect($this->order->preparations()->firstOrFail()->status)->toBe('pending');
})->with(['serveur', 'admin', 'caissier', 'superviseur', 'cuisine']);

it('refuses handover for cancelled orders', function (): void {
    $this->order->update(['status' => 'cancelled']);
    $this->postJson('/api/v1/orders/' . $this->order->id . '/serve')->assertUnprocessable();
    expect($this->order->preparations()->firstOrFail()->status)->toBe('pending');
});

it('rolls back all handovers if an active complement is not confirmed', function (): void {
    $url = '/api/v1/orders/' . $this->order->id;
    $this->postJson($url . '/complements', ['cle_idempotence' => (string) Str::uuid(), 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]])->assertCreated();
    $this->order->preparations()->where('numero', 2)->firstOrFail()->forceFill(['emise_le' => null])->save();
    $this->postJson($url . '/serve')->assertUnprocessable();
    expect($this->order->preparations()->where('status', 'served')->count())->toBe(0)
        ->and(EvenementAudit::query()->where('action', 'preparation.served')->count())->toBe(0);
});

it('allows the assigned server to hand over a single batch directly and checks stale status', function (): void {
    $batch = $this->order->preparations()->firstOrFail();
    $url   = '/api/v1/preparations/' . $batch->id;
    $this->patchJson($url, ['status' => 'served', 'expected_status' => 'ready'])->assertUnprocessable();
    $this->patchJson($url, ['status' => 'served', 'expected_status' => 'pending'])->assertOk();
    $this->patchJson($url, ['status' => 'served', 'expected_status' => 'pending'])->assertOk();
    $this->getJson('/api/v1/orders')->assertJsonCount(0);
    expect(EvenementAudit::query()->where('action', 'preparation.served')->count())->toBe(1);
});
