<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\BonPreparation;
use App\Models\EvenementAudit;
use App\Models\Familly;
use App\Models\Impression;
use App\Models\MouvementStock;
use App\Models\Order;
use App\Models\User;
use App\Services\CaisseService;
use App\Services\EncaissementService;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    foreach (['serveur', 'caissier', 'cuisine'] as $role) {
        Spatie\Permission\Models\Role::findOrCreate($role, 'web');
    }
    $this->cashier = User::factory()->create();
    $this->cashier->assignRole('caissier');
    App\Models\SessionCaisse::query()->create(['user_id' => $this->cashier->id, 'date_operationnelle' => '2026-12-05', 'fond_initial' => 0, 'ouverte_le' => now()]);
    $this->server = User::factory()->create();
    $this->server->assignRole('serveur');
    $this->orderServer = $this->server;
    $this->kitchen     = User::factory()->create();
    $this->kitchen->assignRole('cuisine');
    $family        = Familly::query()->create(['name' => 'Repas']);
    $this->article = Article::query()->create(['name' => 'Plat initial', 'price' => 1500, 'familly_id' => $family->id, 'stock' => 10]);
    Sanctum::actingAs($this->server, ['api:access']);
    $this->original = ['type' => 'a_emporter', 'cle_idempotence' => (string) Str::uuid(), 'commentaire' => 'Allergie arachide', 'items' => [['article_id' => $this->article->id, 'quantity' => 1, 'commentaire' => 'Sans piment']]];
    $id             = postOrderAsServer('/api/v1/orders', $this->original, $this->orderServer)->assertCreated()->json('id');
    $this->order    = Order::query()->findOrFail($id);
    $this->batch    = $this->order->preparations()->firstOrFail();
    $this->key      = (string) Str::uuid();
});

function issueKitchenBon(BonPreparation $batch, User $cashier): string
{
    Sanctum::actingAs($cashier, ['api:access']);

    return test()->postJson('/api/v1/preparations/' . $batch->id . '/issue', ['cle_idempotence' => (string) Str::uuid()])->assertOk()->json('print_key');
}

it('issues both documents and sends the validated order directly to the kitchen', function (): void {
    Sanctum::actingAs($this->kitchen, ['api:access']);
    expect($this->batch->emise_le)->not->toBeNull();
    $this->assertDatabaseCount('encaissements', 0);
    $this->patchJson('/api/v1/preparations/' . $this->batch->id, ['status' => 'preparing', 'expected_status' => 'pending'])->assertOk();
    $this->getJson('/api/v1/kitchen')->assertOk()->assertJsonPath('data.0.numero', 1)->assertJsonPath('data.0.items.0.commentaire', 'Sans piment')->assertJsonPath('data.0.commentaire', 'Allergie arachide');
    expect(Impression::query()->count())->toBe(2)->and($this->article->fresh()->stock)->toBe(9);
});

it('generates the original documents once and traces explicit reprints without stock or payment side effects', function (): void {
    Sanctum::actingAs($this->cashier, ['api:access']);
    $url         = '/api/v1/preparations/' . $this->batch->id;
    $payload     = ['cle_idempotence' => $this->key];
    $originalKey = $this->postJson($url . '/issue', $payload)->assertOk()->json('print_key');
    $this->postJson($url . '/issue', $payload)->assertOk();
    $this->postJson($url . '/issue', ['cle_idempotence' => (string) Str::uuid()])->assertOk()->assertJsonPath('print_key', $originalKey);
    expect(Impression::query()->count())->toBe(2);
    $document = $this->get($url . '/prints/' . $originalKey)->assertOk()->assertSee('BON CUISINE')->assertSee('TICKET DE CAISSE')->assertSee('Sans piment')->assertDontSee('onclick=', false);
    $csp      = $document->headers->get('Content-Security-Policy');
    preg_match("/nonce-([a-f0-9]+)'/", $csp, $match);
    $document->assertSee('nonce="' . $match[1] . '"', false);
    $this->get($url . '/prints/' . $originalKey)->assertOk();
    expect(Impression::query()->count())->toBe(2);
    $newKey = (string) Str::uuid();
    $this->postJson($url . '/prints', ['cle_idempotence' => $newKey])->assertOk();
    $this->postJson($url . '/prints', ['cle_idempotence' => $newKey])->assertOk();
    $this->get($url . '/prints/' . $newKey)->assertOk()->assertSee('DUPLICATA');
    expect(Impression::query()->count())->toBe(4)->and(Impression::query()->whereNotNull('impression_origine_id')->count())->toBe(2)
        ->and(EvenementAudit::query()->where('action', 'bon.reimprime')->count())->toBe(1)->and(MouvementStock::query()->count())->toBe(1)
        ->and($this->article->fresh()->stock)->toBe(9);
    $this->assertDatabaseCount('encaissements', 0);
});

it('preserves historical names and prices on both documents after a catalog edit', function (): void {
    $this->article->update(['name' => 'Nouveau nom', 'price' => 9000]);
    $key = issueKitchenBon($this->batch, $this->cashier);
    $this->get('/api/v1/preparations/' . $this->batch->id . '/prints/' . $key)->assertOk()->assertSee('Plat initial')->assertDontSee('Nouveau nom')->assertSee('1500')->assertDontSee('9000');
    $this->getJson('/api/v1/orders/' . $this->order->id)->assertJsonPath('items.0.name', 'Plat initial')->assertJsonPath('total', 1500);
});

it('enforces ordered preparation transitions and allows only the assigned server to hand over', function (): void {
    issueKitchenBon($this->batch, $this->cashier);
    $url = '/api/v1/preparations/' . $this->batch->id;
    Sanctum::actingAs($this->kitchen, ['api:access']);
    $this->patchJson($url, ['status' => 'ready', 'expected_status' => 'pending'])->assertUnprocessable();
    $this->patchJson($url, ['status' => 'preparing', 'expected_status' => 'pending'])->assertOk();
    $this->patchJson($url, ['status' => 'preparing', 'expected_status' => 'pending'])->assertOk();
    $this->patchJson($url, ['status' => 'ready', 'expected_status' => 'pending'])->assertUnprocessable();
    $this->patchJson($url, ['status' => 'ready', 'expected_status' => 'preparing'])->assertOk();
    $this->patchJson($url, ['status' => 'served', 'expected_status' => 'ready'])->assertForbidden();
    $other = User::factory()->create();
    $other->assignRole('serveur');
    Sanctum::actingAs($other, ['api:access']);
    $this->patchJson($url, ['status' => 'served', 'expected_status' => 'ready'])->assertForbidden();
    Sanctum::actingAs($this->server, ['api:access']);
    $this->patchJson($url, ['status' => 'served', 'expected_status' => 'ready'])->assertOk();
    $this->patchJson($url, ['status' => 'preparing', 'expected_status' => 'served'])->assertForbidden();
    Sanctum::actingAs($this->kitchen, ['api:access']);
    $this->getJson('/api/v1/kitchen')->assertJsonCount(0, 'data');
    expect(EvenementAudit::query()->where('action', 'preparation.preparing')->count())->toBe(1)->and($this->batch->fresh()->servie_le)->not->toBeNull()
        ->and($this->order->fresh()->status)->toBe('pending');
});

it('keeps paid takeaway orders available for preparation and handover without reopening the payment', function (): void {
    issueKitchenBon($this->batch, $this->cashier);
    $session = App\Models\SessionCaisse::query()->where('user_id', $this->cashier->id)->whereNull('cloturee_le')->firstOrFail();
    app(EncaissementService::class)->encaisser($this->cashier->id, $session->id, [$this->order->id], '1500.00', '0.00', 'especes', (string) Str::uuid());
    expect($this->order->fresh()->status)->toBe('paid');
    Sanctum::actingAs($this->kitchen, ['api:access']);
    $this->getJson('/api/v1/kitchen')->assertJsonPath('data.0.order.status', 'paid');
    $url = '/api/v1/preparations/' . $this->batch->id;
    $this->patchJson($url, ['status' => 'preparing', 'expected_status' => 'pending'])->assertOk();
    $this->patchJson($url, ['status' => 'ready', 'expected_status' => 'preparing'])->assertOk();
    Sanctum::actingAs($this->server, ['api:access']);
    $this->getJson('/api/v1/orders')->assertJsonPath('0.id', $this->order->id)->assertJsonPath('0.solde', '0.00');
    $this->patchJson($url, ['status' => 'served', 'expected_status' => 'ready'])->assertOk();
    $this->getJson('/api/v1/orders')->assertJsonCount(0);
    expect($this->order->fresh()->status)->toBe('paid');
});

it('adds a separately numbered complement using current prices and only new lines on its documents', function (): void {
    issueKitchenBon($this->batch, $this->cashier);
    $family = Familly::query()->firstOrFail();
    $extra  = Article::query()->create(['name' => 'Dessert complément', 'price' => 800, 'familly_id' => $family->id, 'stock' => 5]);
    Sanctum::actingAs($this->server, ['api:access']);
    $payload = ['cle_idempotence' => $this->key, 'commentaire' => 'À partager', 'items' => [['article_id' => $extra->id, 'quantity' => 2, 'commentaire' => 'Deux cuillères']]];
    $url     = '/api/v1/orders/' . $this->order->id . '/complements';
    $id      = postOrderAsServer($url, $payload, $this->orderServer)->assertCreated()->assertJsonPath('numero', 2)->assertJsonCount(1, 'items')->assertJsonPath('items.0.price', 800)->json('id');
    $extra->refresh()->update(['price' => 900, 'stock' => 0]);
    postOrderAsServer($url, $payload, $this->orderServer)->assertOk()->assertJsonPath('id', $id);
    expect($this->order->fresh()->total)->toBe(3100)->and($extra->fresh()->stock)->toBe(0)->and($this->article->fresh()->stock)->toBe(9)
        ->and(MouvementStock::query()->count())->toBe(2)->and(BonPreparation::query()->count())->toBe(2);
    $payload['items'][0]['quantity'] = 3;
    postOrderAsServer($url, $payload, $this->orderServer)->assertUnprocessable();
    $key = issueKitchenBon(BonPreparation::query()->findOrFail($id), $this->cashier);
    $this->get('/api/v1/preparations/' . $id . '/prints/' . $key)->assertOk()->assertSee('Dessert complément')->assertSee('Deux cuillères')->assertSee('Allergie arachide')->assertDontSee('Plat initial')->assertSee('1600');
    Sanctum::actingAs($this->server, ['api:access']);
    postOrderAsServer('/api/v1/orders', $this->original, $this->orderServer)->assertOk()->assertJsonPath('id', $this->order->id)->assertJsonCount(2, 'items');
});

it('rolls back a failed complement without changing previous lines total stock or batch numbering', function (): void {
    $payload = ['cle_idempotence' => $this->key, 'items' => [['article_id' => $this->article->id, 'quantity' => 100]]];
    $url     = '/api/v1/orders/' . $this->order->id . '/complements';
    postOrderAsServer($url, $payload, $this->orderServer)->assertUnprocessable();
    expect($this->order->fresh()->total)->toBe(1500)->and(BonPreparation::query()->count())->toBe(1)->and($this->article->fresh()->stock)->toBe(9);
    $payload['items'][0]['quantity'] = 1;
    postOrderAsServer($url, $payload, $this->orderServer)->assertCreated()->assertJsonPath('numero', 2);
    $this->assertDatabaseCount('order_items', 2);
});

it('rejects operational access by read-only accounts and access to another servers order', function (string $role): void {
    $user = User::factory()->create();
    $user->assignRole($role);
    Sanctum::actingAs($user, ['api:access']);
    $this->postJson('/api/v1/orders/' . $this->order->id . '/complements', ['cle_idempotence' => $this->key, 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]])->assertForbidden();
    $this->postJson('/api/v1/preparations/' . $this->batch->id . '/issue', ['cle_idempotence' => $this->key])->assertForbidden();
    $this->getJson('/api/v1/kitchen')->assertForbidden();
})->with(['superviseur', 'user', 'serveur']);

it('rejects complements on terminated orders while accepting a retry of an already validated complement', function (): void {
    $url     = '/api/v1/orders/' . $this->order->id . '/complements';
    $payload = ['cle_idempotence' => $this->key, 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]];
    postOrderAsServer($url, $payload, $this->orderServer)->assertCreated();
    Sanctum::actingAs($this->cashier, ['api:access']);
    $session = App\Models\SessionCaisse::query()->where('user_id', $this->cashier->id)->whereNull('cloturee_le')->firstOrFail();
    app(EncaissementService::class)->encaisser($this->cashier->id, $session->id, [$this->order->id], '3000.00', '0.00', 'especes', (string) Str::uuid());
    Sanctum::actingAs($this->server, ['api:access']);
    postOrderAsServer($url, $payload, $this->orderServer)->assertOk();
    postOrderAsServer($url, [...$payload, 'cle_idempotence' => (string) Str::uuid()], $this->orderServer)->assertUnprocessable();
});

it('refuses unissued reprints unrelated print keys and duplicate keys on another batch', function (): void {
    Illuminate\Support\Facades\DB::table('impressions')->where('bon_preparation_id', $this->batch->id)->delete();
    $this->batch->forceFill(['emise_le' => null])->save();
    Sanctum::actingAs($this->cashier, ['api:access']);
    $url = '/api/v1/preparations/' . $this->batch->id;
    $this->postJson($url . '/prints', ['cle_idempotence' => $this->key])->assertUnprocessable();
    $this->get($url . '/prints/' . $this->key)->assertNotFound();
    $this->postJson($url . '/issue', ['cle_idempotence' => $this->key])->assertOk();
    $id = postOrderAsServer('/api/v1/orders/' . $this->order->id . '/complements', ['cle_idempotence' => (string) Str::uuid(), 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]], $this->orderServer)->assertCreated()->json('id');
    $this->postJson('/api/v1/preparations/' . $id . '/issue', ['cle_idempotence' => $this->key])->assertUnprocessable();
    expect(BonPreparation::query()->findOrFail($id)->emise_le)->not->toBeNull();
});

it('requires the cashiers personal cash session before confirming kitchen documents', function (): void {
    $cashier = User::factory()->create();
    $cashier->assignRole('caissier');
    Sanctum::actingAs($cashier, ['api:access']);
    $url = '/api/v1/preparations/' . $this->batch->id . '/issue';
    $this->postJson($url, ['cle_idempotence' => $this->key])->assertForbidden()->assertJsonPath('code', 'cash_session_required');
    app(CaisseService::class)->ouvrir($cashier->id, '0.00', '2026-12-05');
    $this->postJson($url, ['cle_idempotence' => $this->key])->assertOk();
});

it('adds complements after a partial payment without losing amounts already collected', function (): void {
    Sanctum::actingAs($this->cashier, ['api:access']);
    $session = App\Models\SessionCaisse::query()->where('user_id', $this->cashier->id)->whereNull('cloturee_le')->firstOrFail();
    app(EncaissementService::class)->encaisser($this->cashier->id, $session->id, [$this->order->id], '500.00', '0.00', 'especes', (string) Str::uuid());
    Sanctum::actingAs($this->server, ['api:access']);
    postOrderAsServer('/api/v1/orders/' . $this->order->id . '/complements', ['cle_idempotence' => $this->key, 'items' => [['article_id' => $this->article->id, 'quantity' => 1]]], $this->orderServer)->assertCreated();
    $this->getJson('/api/v1/orders/' . $this->order->id)->assertJsonPath('total', 3000)->assertJsonPath('solde', '2500.00');
    expect($this->order->fresh()->status)->toBe('pending');
});

it('backfills open historical orders once without changing amounts stock or historical lines', function (): void {
    Illuminate\Support\Facades\DB::table('impressions')->where('bon_preparation_id', $this->batch->id)->delete();
    Illuminate\Support\Facades\DB::table('order_items')->where('order_id', $this->order->id)->update(['bon_preparation_id' => null]);
    Illuminate\Support\Facades\DB::table('bons_preparation')->where('id', $this->batch->id)->delete();
    $migration = require database_path('migrations/2026_12_05_154848_backfill_pending_order_preparations.php');
    $migration->up();
    $id = BonPreparation::query()->where('order_id', $this->order->id)->value('uuid');
    $migration->up();
    expect(BonPreparation::query()->count())->toBe(1)->and(BonPreparation::query()->firstOrFail()->uuid)->toBe($id)
        ->and(BonPreparation::query()->firstOrFail()->emise_le)->toBeNull()->and($this->order->fresh()->total)->toBe(1500)->and($this->article->fresh()->stock)->toBe(9)
        ->and($this->order->orderItems()->firstOrFail()->price)->toBe(1500)->and($this->order->orderItems()->firstOrFail()->bon_preparation_id)->not->toBeNull();
});

it('hides cancelled orders from kitchen and refuses their remaining preparation actions', function (): void {
    issueKitchenBon($this->batch, $this->cashier);
    $this->order->update(['status' => 'cancelled']);
    Sanctum::actingAs($this->kitchen, ['api:access']);
    $this->getJson('/api/v1/kitchen')->assertJsonCount(0, 'data');
    $this->patchJson('/api/v1/preparations/' . $this->batch->id, ['status' => 'preparing', 'expected_status' => 'pending'])->assertUnprocessable();
});

it('preserves a comment containing the character zero when validating a complement', function (): void {
    postOrderAsServer('/api/v1/orders/' . $this->order->id . '/complements', ['cle_idempotence' => $this->key, 'items' => [['article_id' => $this->article->id, 'quantity' => 1, 'commentaire' => '0']]], $this->orderServer)->assertCreated()->assertJsonPath('items.0.commentaire', '0');
});

it('returns the same two documents when the server retries order validation', function (): void {
    Sanctum::actingAs($this->server, ['api:access']);
    $response = $this->postJson('/api/v1/orders', $this->original)->assertOk();
    $key      = $response->json('preparations.0.print_key');
    expect($key)->toBeString()->not->toBeEmpty();
    $this->get('/api/v1/preparations/' . $this->batch->id . '/prints/' . $key)->assertOk()
        ->assertSee('TICKET DE CAISSE')->assertSee('BON CUISINE')->assertSee('window.addEventListener', false);
    $this->assertDatabaseCount('impressions', 2);
    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('mouvements_stock', 1);
    $this->assertDatabaseCount('paiements', 0);
    $this->postJson('/api/v1/encaissements', [])->assertForbidden();
});

it('keeps useful order details and a printed cut mark on each ticket without technical identifiers', function (): void {
    Sanctum::actingAs($this->server, ['api:access']);
    $copies   = Impression::query()->where('bon_preparation_id', $this->batch->id)->get();
    $key      = $copies->first()->cle_idempotence;
    $response = $this->get('/api/v1/preparations/' . $this->batch->id . '/prints/' . $key)->assertOk()
        ->assertSee('Commande #' . $this->order->id)->assertSee('À EMPORTER')->assertSee('Serveur :')
        ->assertSee('Allergie arachide')->assertSee('Sans piment')->assertSee('À RÉGLER')
        ->assertDontSee($this->order->uuid)->assertDontSee($this->batch->uuid)
        ->assertDontSee('Document :')->assertDontSee('Ce document ne constitue pas un reçu');
    foreach ($copies as $copy) {
        $response->assertDontSee($copy->uuid);
    }
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">' . $response->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//article/footer[@data-cut-mark]')->length)->toBe(2);
    foreach ($xpath->query('//article/footer[@data-cut-mark]') as $index => $mark) {
        expect($mark->textContent)->toContain('✂', ($index + 1) . ' / 2')->not->toContain('Découpe', 'Bon');
    }
});

it('automatically issues only the new complement and reuses its documents on retry', function (): void {
    Sanctum::actingAs($this->server, ['api:access']);
    $payload  = ['cle_idempotence' => $this->key, 'items' => [['article_id' => $this->article->id, 'quantity' => 2, 'commentaire' => 'Complément sans sel']]];
    $url      = '/api/v1/orders/' . $this->order->id . '/complements';
    $response = $this->postJson($url, $payload)->assertCreated();
    $id       = $response->json('id');
    $key      = $response->json('print_key');
    expect($key)->toBeString()->not->toBeEmpty();
    $this->postJson($url, $payload)->assertOk()->assertJsonPath('print_key', $key);
    $this->get('/api/v1/preparations/' . $id . '/prints/' . $key)->assertOk()->assertSee('Complément sans sel')->assertSee('2 ×');
    $this->assertDatabaseCount('impressions', 4);
    $this->assertDatabaseCount('bons_preparation', 2);
    $this->assertDatabaseCount('mouvements_stock', 2);
    $this->assertDatabaseCount('encaissements', 0);
});

it('allows a server to access and reprint only their own preparation documents', function (): void {
    $key   = Impression::query()->where('bon_preparation_id', $this->batch->id)->value('cle_idempotence');
    $url   = '/api/v1/preparations/' . $this->batch->id;
    $other = User::factory()->create();
    $other->assignRole('serveur');
    Sanctum::actingAs($other, ['api:access']);
    $this->get($url . '/prints/' . $key)->assertForbidden();
    $this->postJson($url . '/issue', ['cle_idempotence' => (string) Str::uuid()])->assertForbidden();
    $this->postJson($url . '/prints', ['cle_idempotence' => (string) Str::uuid()])->assertForbidden();
    Sanctum::actingAs($this->server, ['api:access']);
    $this->get($url . '/prints/' . $key)->assertOk();
    $newKey = (string) Str::uuid();
    $this->postJson($url . '/prints', ['cle_idempotence' => $newKey])->assertOk();
    $this->get($url . '/prints/' . $newKey)->assertOk()->assertSee('DUPLICATA');
    $this->assertDatabaseCount('impressions', 4);
});

it('rolls back order validation and stock when document generation fails', function (): void {
    $this->mock(App\Services\PreparationPrintService::class)->shouldReceive('generate')->once()->andThrow(new RuntimeException('Printer document failure'));
    $this->withoutExceptionHandling();
    Sanctum::actingAs($this->server, ['api:access']);
    expect(fn () => $this->postJson('/api/v1/orders', [...$this->original, 'cle_idempotence' => (string) Str::uuid()]))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('orders', 1);
    $this->assertDatabaseCount('impressions', 2);
    $this->assertDatabaseCount('mouvements_stock', 1);
    expect($this->article->fresh()->stock)->toBe(9);
});
