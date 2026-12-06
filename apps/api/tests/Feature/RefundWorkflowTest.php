<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\EvenementAudit;
use App\Models\Familly;
use App\Models\Order;
use App\Models\Paiement;
use App\Models\Remboursement;
use App\Models\User;
use App\Services\CaisseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

$refundTrainingScenario = function (): void {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-12-06 12:00:00 UTC'));
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $server = User::factory()->create();
    $server->assignRole('serveur');
    $cashier = User::factory()->create();
    $cashier->assignRole('caissier');
    $family  = Familly::query()->create(['name' => 'Boissons formation']);
    $can     = Article::query()->create(['name' => 'Canette formation', 'price' => 500, 'stock' => 10, 'familly_id' => $family->id]);
    $juice   = Article::query()->create(['name' => 'Jus fermé formation', 'price' => 700, 'stock' => 6, 'familly_id' => $family->id]);
    $session = app(CaisseService::class)->ouvrir($cashier->id, '10000.00', now()->toDateString());
    Sanctum::actingAs($cashier, ['api:access']);
    $first = postOrderAsServer('/api/v1/orders', ['type' => 'a_emporter', 'items' => [['article_id' => $can->id, 'quantity' => 1]]], $server)->assertCreated()->json('id');
    $this->postJson('/api/v1/encaissements', ['cle_idempotence' => (string) Str::uuid(), 'session_caisse_id' => $session->id, 'order_ids' => [$first], 'montant' => '500.00', 'montant_recu' => '2000.00', 'remise' => '0.00', 'mode' => 'especes'])->assertCreated()->assertJsonPath('monnaie_rendue', '1500.00');
    $second = postOrderAsServer('/api/v1/orders', ['type' => 'a_emporter', 'items' => [['article_id' => $can->id, 'quantity' => 1], ['article_id' => $juice->id, 'quantity' => 1]]], $server)->assertCreated()->json('id');
    $this->postJson('/api/v1/encaissements', ['cle_idempotence' => (string) Str::uuid(), 'session_caisse_id' => $session->id, 'order_ids' => [$second], 'montant' => '1200.00', 'montant_recu' => '1200.00', 'remise' => '0.00', 'mode' => 'especes'])->assertCreated();
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('current.attendu', '11700.00');
    expect($can->fresh()->stock)->toBe(8)->and($juice->fresh()->stock)->toBe(5);
    $source = Paiement::query()->where('order_id', $second)->where('nature', 'encaissement')->firstOrFail();
    $url    = '/api/v1/paiements/' . $source->id . '/remboursements';
    $refund = ['cle_idempotence' => (string) Str::uuid(), 'session_caisse_id' => $session->id, 'montant' => '700.00', 'motif' => 'Retour de la bouteille fermée'];
    $this->postJson($url, $refund)->assertUnprocessable();
    $line = Order::query()->findOrFail($second)->orderItems()->where('article_id', $juice->id)->firstOrFail();
    postAsUser('/api/v1/orders/' . $second . '/cancellations', ['cle_idempotence' => (string) Str::uuid(), 'order_item_ids' => [$line->id], 'restituer_stock' => true, 'motif' => 'Bouteille restée fermée et récupérable'], $admin)->assertCreated()->assertJsonPath('montant', '700.00');
    $this->getJson('/api/v1/orders/' . $second)->assertOk()->assertJsonPath('a_rembourser', '700.00');
    expect($juice->fresh()->stock)->toBe(6);
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('current.attendu', '11700.00');
    postAsUser($url, $refund, $admin)->assertForbidden();
    postAsUser($url, $refund, $server)->assertForbidden();
    $emptyCashier = User::factory()->create();
    $emptyCashier->assignRole('caissier');
    $emptySession = app(CaisseService::class)->ouvrir($emptyCashier->id, '0.00', now()->toDateString());
    postAsUser($url, [...$refund, 'session_caisse_id' => $emptySession->id], $emptyCashier)->assertUnprocessable();
    expect(app(CaisseService::class)->attendu($emptySession))->toBe(0);
    $this->postJson($url, [...$refund, 'montant' => '700.01'])->assertUnprocessable();
    $this->postJson($url, [...$refund, 'motif' => ''])->assertUnprocessable();
    $id = $this->postJson($url, $refund)->assertCreated()->assertJsonPath('mode', 'especes')->json('id');
    $this->postJson($url, $refund)->assertCreated()->assertJsonPath('id', $id);
    $this->postJson($url, [...$refund, 'cle_idempotence' => (string) Str::uuid(), 'montant' => '0.01'])->assertUnprocessable();
    $this->getJson('/api/v1/orders/' . $second)->assertOk()->assertJsonPath('status', 'paid')->assertJsonPath('solde', '0.00')->assertJsonPath('a_rembourser', '0.00');
    $this->getJson('/api/v1/caisse')->assertOk()->assertJsonPath('current.attendu', '11000.00')->assertJsonPath('current.bilan.remboursements_especes', '700.00');
    $this->getJson('/api/v1/reports/sales?period=today')->assertOk()->assertJsonPath('summary.net_revenue', '1000.00')->assertJsonPath('summary.collected', '1700.00')->assertJsonPath('summary.refunded', '700.00')->assertJsonPath('summary.net_collected', '1000.00');
    expect($can->fresh()->stock)->toBe(8)->and($juice->fresh()->stock)->toBe(6)->and($source->fresh()->montant)->toBe('1200.00');
    $this->assertDatabaseCount('remboursements', 1);
    $this->assertDatabaseHas('paiements', ['nature' => 'remboursement', 'paiement_origine_id' => $source->id, 'remboursement_id' => $id, 'montant' => '700.00']);
    expect(EvenementAudit::query()->where('action', 'paiement.rembourse')->count())->toBe(1)
        ->and(Remboursement::query()->firstOrFail()->user_id)->toBe($cashier->id);
};

it('refunds the training scenario once with correct cash stock and sales totals', $refundTrainingScenario);

it('runs the complete refund workflow on an isolated PostgreSQL database', function () use ($refundTrainingScenario): void {
    $database      = 'chezlea_refund_test_' . str_replace('-', '', (string) Str::uuid());
    $configuration = [...config('database.connections.pgsql'), 'url' => null, 'database' => 'postgres'];
    config(['database.connections.refund_pg_maintenance' => $configuration]);
    $maintenance = DB::connection('refund_pg_maintenance');
    $maintenance->statement('CREATE DATABASE "' . $database . '" TEMPLATE template0');
    $original = config('database.default');
    try {
        config(['database.connections.refund_pg_fixture' => [...$configuration, 'database' => $database], 'telescope.storage.database.connection' => 'refund_pg_fixture']);
        $this->artisan('migrate', ['--database' => 'refund_pg_fixture', '--force' => true])->assertSuccessful();
        DB::setDefaultConnection('refund_pg_fixture');
        $refundTrainingScenario->call($this);
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('refund_pg_fixture');
        $maintenance->statement('DROP DATABASE IF EXISTS "' . $database . '" WITH (FORCE)');
        DB::purge('refund_pg_maintenance');
    }
})->skip(getenv('REFUND_POSTGRES_TEST') !== '1', 'Requires an explicitly enabled disposable PostgreSQL database.');
