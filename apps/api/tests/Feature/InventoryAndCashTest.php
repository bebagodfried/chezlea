<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Familly;
use App\Models\MouvementStock;
use App\Models\Order;
use App\Models\SessionCaisse;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->cashier = User::factory()->create();
    $this->cashier->assignRole('caissier');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->orderServer = User::factory()->create();
    $this->orderServer->assignRole('serveur');
    Sanctum::actingAs($this->cashier, ['api:access']);
    $family        = Familly::query()->create(['name' => 'pizza', 'description' => '']);
    $this->article = Article::query()->create(['name' => 'Pizza', 'price' => 1000, 'familly_id' => $family->id, 'stock' => null]);
});
function stockPayload(string $nature = 'initial', int $quantity = 10, ?int $expected = null): array
{
    return ['cle_idempotence' => (string) Str::uuid(), 'nature' => $nature, 'quantite' => $quantity, 'stock_attendu' => $expected, 'motif' => 'Comptage de contrôle'];
}
function cashOrder(User $user, int $total = 1000): Order
{
    return Order::query()->create(['server_id' => $user->id, 'type' => 'a_emporter', 'status' => 'pending', 'total' => $total]);
}
function paymentPayload(SessionCaisse $session, array $ids, string $amount = '1000', string $mode = 'especes'): array
{
    return ['cle_idempotence' => (string) Str::uuid(), 'session_caisse_id' => $session->id, 'order_ids' => $ids, 'montant' => $amount, 'mode' => $mode, 'remise' => '0'];
}
function openTestCash(User $user): SessionCaisse
{
    $user->assignRole('caissier');

    return app(App\Services\CaisseService::class)->ouvrir($user->id, '100.00', now()->toDateString());
}
it('initializes and adjusts stock with an audit and idempotent retries', function (): void {
    Sanctum::actingAs($this->admin, ['api:access']);
    $url     = '/api/v1/inventory/' . $this->article->id . '/movements';
    $payload = stockPayload();
    $this->postJson($url, $payload)->assertCreated()->assertJsonPath('stock', 10);
    $this->postJson($url, $payload)->assertCreated();
    expect(MouvementStock::query()->count())->toBe(1);
    $this->postJson($url, stockPayload('entree', 5, 10))->assertCreated()->assertJsonPath('stock', 15);
    $this->postJson($url, stockPayload('sortie', 3, 15))->assertCreated()->assertJsonPath('stock', 12);
    $this->postJson($url, stockPayload('inventaire', 9, 12))->assertCreated()->assertJsonPath('stock', 9);
    $this->assertDatabaseCount('evenements_audit', 4);
    $this->getJson('/api/v1/inventory')->assertOk()->assertJsonPath('summary.tracked', 1)->assertJsonPath('articles.data.0.stock', 9)->assertJsonPath('movements.total', 4);
});
it('rejects stale counts, negative stock and altered retry payloads atomically', function (): void {
    Sanctum::actingAs($this->admin, ['api:access']);
    $url     = '/api/v1/inventory/' . $this->article->id . '/movements';
    $payload = stockPayload();
    $this->postJson($url, $payload)->assertCreated();
    $this->postJson($url, [...$payload, 'quantite' => 11])->assertUnprocessable();
    $this->postJson($url, stockPayload('sortie', 11, 10))->assertUnprocessable();
    $this->postJson($url, stockPayload('inventaire', 5, 9))->assertUnprocessable();
    $this->postJson($url, stockPayload('initial', 5, 10))->assertUnprocessable();
    expect($this->article->fresh()->stock)->toBe(10);
    $this->assertDatabaseCount('mouvements_stock', 1);
});
it('filters stock and forbids financial and inventory access to ordinary users', function (): void {
    Sanctum::actingAs($this->admin, ['api:access']);
    $this->article->update(['stock' => 0]);
    $this->getJson('/api/v1/inventory?stock=out&q=Pizza')->assertOk()->assertJsonPath('summary.out', 1)->assertJsonPath('articles.total', 1);
    $this->getJson('/api/v1/inventory?stock=low')->assertOk()->assertJsonPath('articles.total', 0);
    Sanctum::actingAs(User::factory()->create(), ['api:access']);
    $this->getJson('/api/v1/inventory')->assertForbidden();
    $this->postJson('/api/v1/inventory/' . $this->article->id . '/movements', stockPayload())->assertForbidden();
    $this->getJson('/api/v1/caisse')->assertForbidden();
    $this->postJson('/api/v1/caisse/ouvrir', [])->assertForbidden();
    $this->postJson('/api/v1/encaissements', [])->assertForbidden();
});
it('opens one cash session and requires a reason for closing differences', function (): void {
    $payload = ['fond_initial' => '100', 'date_operationnelle' => now()->toDateString()];
    $this->cashier->assignRole('caissier');
    $id = $this->postJson('/api/v1/caisse/ouvrir', $payload)->assertCreated()->json('id');
    $this->postJson('/api/v1/caisse/ouvrir', $payload)->assertUnprocessable();
    $this->postJson("/api/v1/caisse/{$id}/cloturer", ['montant_compte' => '95'])->assertUnprocessable()->assertJsonValidationErrors('motif_ecart');
    $this->postJson("/api/v1/caisse/{$id}/cloturer", ['montant_compte' => '95', 'motif_ecart' => 'Écart constaté'])->assertOk()->assertJsonPath('ecart', '-5.00');
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('current', null)->assertJsonPath('sessions.0.motif_ecart', 'Écart constaté');
    $this->postJson("/api/v1/caisse/{$id}/cloturer", ['montant_compte' => '95'])->assertForbidden();
});
it('supports partial payments and mixed modes without deducting stock twice', function (): void {
    $session = openTestCash($this->cashier);
    $order   = cashOrder($this->cashier);
    $this->postJson('/api/v1/encaissements', paymentPayload($session, [$order->id], '400'))->assertCreated();
    $this->getJson('/api/v1/orders')->assertOk()->assertJsonPath('0.solde', '600.00');
    expect($order->fresh()->status)->toBe('pending');
    $this->postJson('/api/v1/encaissements', paymentPayload($session, [$order->id], '600', 'mobile_money'))->assertCreated();
    expect($order->fresh()->status)->toBe('paid');
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('current.attendu', '500.00');
    $this->assertDatabaseCount('paiements', 2);
    $this->assertDatabaseCount('mouvements_stock', 0);
});
it('replays a payment once even after closure and rejects a changed amount', function (): void {
    $session = openTestCash($this->cashier);
    $order   = cashOrder($this->cashier);
    $payload = paymentPayload($session, [$order->id]);
    $id      = $this->postJson('/api/v1/encaissements', $payload)->assertCreated()->json('id');
    $this->postJson('/api/v1/encaissements', $payload)->assertCreated()->assertJsonPath('id', $id);
    $this->postJson('/api/v1/encaissements', [...$payload, 'montant' => '900'])->assertUnprocessable();
    $this->postJson("/api/v1/caisse/{$session->id}/cloturer", ['montant_compte' => '1100'])->assertOk();
    app(App\Services\CaisseService::class)->ouvrir($this->cashier->id, '0.00', now()->toDateString());
    $this->postJson('/api/v1/encaissements', $payload)->assertCreated()->assertJsonPath('id', $id);
    $this->assertDatabaseCount('paiements', 1);
    $this->assertDatabaseCount('encaissements', 1);
});
it('rejects overpayments, cancelled orders and another cashiers session', function (): void {
    $session = openTestCash($this->cashier);
    $order   = cashOrder($this->cashier);
    $this->postJson('/api/v1/encaissements', paymentPayload($session, [$order->id], '1001'))->assertUnprocessable();
    $order->update(['status' => 'cancelled']);
    $this->postJson('/api/v1/encaissements', paymentPayload($session, [$order->id]))->assertUnprocessable();
    $other = User::factory()->create();
    $other->assignRole('caissier');
    app(App\Services\CaisseService::class)->ouvrir($other->id, '0.00', now()->toDateString());
    Sanctum::actingAs($other, ['api:access']);
    $this->postJson('/api/v1/encaissements', paymentPayload($session, [$order->id]))->assertUnprocessable();
    $this->postJson("/api/v1/caisse/{$session->id}/cloturer", ['montant_compte' => '100'])->assertUnprocessable();
    $this->assertDatabaseCount('paiements', 0);
});
it('allocates discounts across orders and restricts receipts to the collecting cashier', function (): void {
    $session = openTestCash($this->cashier);
    $a       = cashOrder($this->cashier);
    $b       = cashOrder($this->cashier, 2000);
    $payload = [...paymentPayload($session, [$a->id, $b->id], '2700'), 'remise' => '300'];
    $id      = $this->postJson('/api/v1/encaissements', $payload)->assertCreated()->json('id');
    expect($a->fresh()->status)->toBe('paid')->and($b->fresh()->status)->toBe('paid');
    $this->get('/api/v1/encaissements/' . $id . '/recu', ['Accept' => 'text/html'])->assertOk()->assertSee('2700.00');
    $this->assertDatabaseCount('impressions', 3);
    $other = User::factory()->create();
    Spatie\Permission\Models\Role::findOrCreate('caissier', 'web');
    $other->assignRole('caissier');
    Sanctum::actingAs($other, ['api:access']);
    $this->get('/api/v1/encaissements/' . $id . '/recu')->assertForbidden();
    $this->assertDatabaseCount('impressions', 3);
});
it('deducts tracked stock on orders and rolls back insufficient stock', function (): void {
    $this->article->update(['stock' => 3]);
    $payload = ['type' => 'a_emporter', 'items' => [['article_id' => $this->article->id, 'quantity' => 2]]];
    postOrderAsServer('/api/v1/orders', $payload, $this->orderServer)->assertCreated();
    expect($this->article->fresh()->stock)->toBe(1);
    postOrderAsServer('/api/v1/orders', $payload, $this->orderServer)->assertUnprocessable();
    expect($this->article->fresh()->stock)->toBe(1);
    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('mouvements_stock', 1);
});

it('allows a cashier to operate cash but not adjust inventory', function (): void {
    $user = User::factory()->create();
    Spatie\Permission\Models\Role::findOrCreate('caissier', 'web');
    $user->assignRole('caissier');
    Sanctum::actingAs($user, ['api:access']);
    $this->getJson('/api/v1/caisse')->assertOk();
    $this->postJson('/api/v1/caisse/ouvrir', ['fond_initial' => '0', 'date_operationnelle' => now()->toDateString()])->assertCreated();
    $this->getJson('/api/v1/inventory')->assertForbidden();
});
it('keeps exact fractional amounts and excludes noncash payments from counted cash', function (): void {
    $session = openTestCash($this->cashier);
    $order   = cashOrder($this->cashier);
    $this->postJson('/api/v1/encaissements', paymentPayload($session, [$order->id], '1.25'))->assertCreated();
    $this->postJson('/api/v1/encaissements', [...paymentPayload($session, [$order->id], '998.74', 'carte'), 'remise' => '0.01'])->assertCreated();
    expect($order->fresh()->status)->toBe('paid');
    $this->getJson('/api/v1/caisse')->assertJsonPath('current.attendu', '101.25');
    $this->postJson("/api/v1/caisse/{$session->id}/cloturer", ['montant_compte' => '101.25'])->assertOk()->assertJsonPath('ecart', '0.00');
});
it('does not expose inventory or cash without an access token', function (): void {
    auth()->forgetGuards();
    $this->getJson('/api/v1/inventory')->assertUnauthorized();
    $this->getJson('/api/v1/caisse')->assertUnauthorized();
});

it('requires a cashier to open a cash session before accessing workspace actions', function (): void {
    $user = User::factory()->create();
    Spatie\Permission\Models\Role::findOrCreate('caissier', 'web');
    $user->assignRole('caissier');
    Sanctum::actingAs($user, ['api:access']);
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('current', null);
    $this->getJson('/api/v1/orders')->assertForbidden()->assertJsonPath('code', 'cash_session_required');
    $this->getJson('/api/v1/tables')->assertForbidden();
    $this->getJson('/api/v1/reports/sales')->assertForbidden();
    $this->postJson('/api/v1/orders', ['type' => 'a_emporter', 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]])->assertForbidden();
    $session = openTestCash($user);
    $this->getJson('/api/v1/orders')->assertOk();
    $this->getJson('/api/v1/tables')->assertOk();
    $this->getJson('/api/v1/reports/sales')->assertOk();
    $this->postJson("/api/v1/caisse/{$session->id}/cloturer", ['montant_compte' => '100'])->assertOk();
    $this->getJson('/api/v1/orders')->assertForbidden()->assertJsonPath('code', 'cash_session_required');
});
it('does not accept another users open session as a cashiers own session', function (): void {
    openTestCash($this->cashier);
    $user = User::factory()->create();
    Spatie\Permission\Models\Role::findOrCreate('caissier', 'web');
    $user->assignRole('caissier');
    Sanctum::actingAs($user, ['api:access']);
    $this->getJson('/api/v1/orders')->assertForbidden();
});

it('records the tender and change while counting only the settled amount as cash', function (): void {
    $session = openTestCash($this->cashier);
    $order   = cashOrder($this->cashier, 500);
    $payload = [...paymentPayload($session, [$order->id], '500'), 'montant_recu' => '2000', 'monnaie_rendue' => '9999'];
    $id      = $this->postJson('/api/v1/encaissements', $payload)->assertCreated()
        ->assertJsonPath('montant', '500.00')->assertJsonPath('montant_recu', '2000.00')->assertJsonPath('monnaie_rendue', '1500.00')->json('id');
    $this->postJson('/api/v1/encaissements', $payload)->assertCreated()->assertJsonPath('id', $id);
    $this->postJson('/api/v1/encaissements', [...$payload, 'montant_recu' => '5000'])->assertUnprocessable();
    expect($order->fresh()->status)->toBe('paid');
    $this->assertDatabaseCount('paiements', 1);
    $this->assertDatabaseHas('paiements', ['montant' => '500.00']);
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('current.attendu', '600.00')->assertJsonPath('encaissements.0.monnaie_rendue', '1500.00');
    $this->get('/api/v1/encaissements/' . $id . '/recu')->assertOk()->assertSee('ESPÈCES REÇUES : 2000.00')->assertSee('MONNAIE RENDUE : 1500.00');
});
it('rejects insufficient tender and tender entered for a noncash payment', function (): void {
    $session = openTestCash($this->cashier);
    $order   = cashOrder($this->cashier, 500);
    $this->postJson('/api/v1/encaissements', [...paymentPayload($session, [$order->id], '500'), 'montant_recu' => '400'])->assertUnprocessable();
    $this->postJson('/api/v1/encaissements', [...paymentPayload($session, [$order->id], '500', 'carte'), 'montant_recu' => '2000'])->assertUnprocessable();
    $this->assertDatabaseCount('encaissements', 0);
    $this->assertDatabaseCount('paiements', 0);
});
it('computes fractional change exactly for a partial payment with a discount', function (): void {
    $session = openTestCash($this->cashier);
    $order   = cashOrder($this->cashier, 1000);
    $this->postJson('/api/v1/encaissements', [...paymentPayload($session, [$order->id], '499.99'), 'remise' => '0.01', 'montant_recu' => '2000'])->assertCreated()->assertJsonPath('monnaie_rendue', '1500.01');
    $this->getJson('/api/v1/orders')->assertOk()->assertJsonPath('0.solde', '500.00');
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('current.attendu', '599.99');
});
it('defaults cash tender to the settled amount and leaves it empty for electronic payments', function (): void {
    $session = openTestCash($this->cashier);
    $order   = cashOrder($this->cashier, 1000);
    $this->postJson('/api/v1/encaissements', paymentPayload($session, [$order->id], '500'))->assertCreated()->assertJsonPath('montant_recu', '500.00')->assertJsonPath('monnaie_rendue', '0.00');
    $this->postJson('/api/v1/encaissements', paymentPayload($session, [$order->id], '500', 'mobile_money'))->assertCreated()->assertJsonPath('montant_recu', null)->assertJsonPath('monnaie_rendue', null);
});

it('matches closure reasons to historical sessions and keeps other cashiers reasons private', function (): void {
    $service = app(App\Services\CaisseService::class);
    $closed  = openTestCash($this->cashier);
    $service->cloturer($closed->id, $this->cashier->id, '90.00', 'Erreur de comptage');
    $other        = User::factory()->create();
    $otherSession = openTestCash($other);
    $service->cloturer($otherSession->id, $other->id, '80.00', 'Motif confidentiel');
    $open = openTestCash($this->cashier);
    $this->getJson('/api/v1/caisse')->assertOk()
        ->assertJsonCount(2, 'sessions')
        ->assertJsonPath('sessions.0.id', $open->id)
        ->assertJsonPath('sessions.0.motif_ecart', null)
        ->assertJsonPath('sessions.1.id', $closed->id)
        ->assertJsonPath('sessions.1.motif_ecart', 'Erreur de comptage')
        ->assertDontSee('Motif confidentiel');
});

it('allows the receipt print script with a fresh nonce while forbidding inline handlers', function (): void {
    $session = openTestCash($this->cashier);
    $order   = cashOrder($this->cashier);
    $id      = $this->postJson('/api/v1/encaissements', paymentPayload($session, [$order->id]))->assertCreated()->json('id');
    $first   = $this->get('/api/v1/encaissements/' . $id . '/recu')->assertOk();
    $policy  = $first->headers->get('Content-Security-Policy');
    preg_match("/script-src 'nonce-([a-f0-9]+)'/", $policy, $match);
    expect($match)->toHaveCount(2)->and(strlen($match[1]))->toBe(32);
    $first->assertSee('nonce="' . $match[1] . '"', false)->assertSee('id="print-receipt"', false)->assertSee('window.print()', false)->assertDontSee('onclick=', false);
    $first->assertSee("window.addEventListener('load', function () { window.print(); }, { once: true });", false);
    expect($policy)->not->toContain("script-src 'unsafe-inline'")->toContain("frame-ancestors 'none'");
    $second = $this->get('/api/v1/encaissements/' . $id . '/recu')->assertOk();
    expect($second->headers->get('Content-Security-Policy'))->not->toBe($policy);
    $this->assertDatabaseCount('paiements', 1);
    $this->assertDatabaseCount('encaissements', 1);
});
