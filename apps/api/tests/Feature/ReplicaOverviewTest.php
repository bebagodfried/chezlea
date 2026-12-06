<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Familly;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Services\SyncReceiver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->source   = (string) Str::uuid();
    $this->sequence = 0;
    config(['sync.mode' => 'replica', 'sync.receive_source_uuid' => $this->source]);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    Sanctum::actingAs($this->admin, ['api:access']);
    $this->publish = function (string $type, array $data, array $context = [], ?string $eventType = null, ?string $source = null): void {
        $source ??= $this->source;
        app(SyncReceiver::class)->receive(['source_uuid' => $source, 'events' => [[
            'schema_version' => 1, 'event_uuid' => (string) Str::uuid(), 'source_uuid' => $source, 'sequence' => ++$this->sequence,
            'occurred_at'    => now()->toISOString(), 'type' => $eventType ?? $type . '.updated', 'object' => ['type' => $type, 'uuid' => $data['uuid']],
            'actor_uuid'     => null, 'context' => $context, 'data' => $data,
        ]]]);
    };
});

it('allows only administrators and supervisors to consult the remote overview', function (string $role): void {
    $actor = User::factory()->create();
    $actor->assignRole($role);
    if ($role === 'caissier') {
        SessionCaisse::query()->create(['user_id' => $actor->id, 'date_operationnelle' => now()->toDateString(), 'fond_initial' => 0, 'ouverte_le' => now()]);
    }
    Sanctum::actingAs($actor, ['api:access']);
    $response = $this->getJson('/api/v1/replica/overview');
    if (in_array($role, ['admin', 'superviseur'], true)) {
        $response->assertOk()->assertJsonPath('mode', 'replica')->assertJsonPath('summary.articles', 0)->assertJsonPath('initialization.complete', false);
    } else {
        $response->assertForbidden();
    }
})->with(['admin', 'superviseur', 'serveur', 'caissier', 'cuisine', 'user']);

it('reports local mode without exposing received data on a local installation', function (): void {
    config(['sync.mode' => 'disabled']);
    $this->getJson('/api/v1/replica/overview')->assertOk()->assertExactJson(['mode' => 'disabled']);
});

it('reads only the configured source and never imports snapshots into business or authentication tables', function (): void {
    $family = Familly::query()->create(['name' => 'Local']);
    $local  = Article::query()->create(['name' => 'LOCAL SECRET', 'price' => 9999, 'familly_id' => $family->id]);
    $uuid   = (string) Str::uuid();
    ($this->publish)('articles', ['uuid' => $uuid, 'id' => $local->id, 'name' => 'Canette reçue', 'price' => 500, 'stock' => 8]);
    ($this->publish)('articles', ['uuid' => (string) Str::uuid(), 'name' => 'AUTRE SOURCE', 'price' => 1], source: (string) Str::uuid());
    ($this->publish)('users', ['uuid' => (string) Str::uuid(), 'username' => 'serveur distant', 'password' => 'NE JAMAIS EXPOSER', 'email' => 'secret@example.test']);
    $this->getJson('/api/v1/replica/overview')->assertOk()->assertJsonPath('summary.articles', 1)->assertJsonPath('summary.users', 1)
        ->assertJsonPath('inventory.data.0.name', 'Canette reçue')->assertDontSee('LOCAL SECRET')->assertDontSee('AUTRE SOURCE')->assertDontSee('NE JAMAIS EXPOSER')->assertDontSee('secret@example.test');
    expect($local->fresh()->name)->toBe('LOCAL SECRET')->and($local->fresh()->price)->toBe(9999);
    $this->assertDatabaseCount('articles', 1);
    $this->assertDatabaseCount('users', 1);
});

it('derives current stock from the latest movement even when an older movement arrives nested in a later order snapshot', function (): void {
    $article = (string) Str::uuid();
    ($this->publish)('articles', ['uuid' => $article, 'name' => 'Canette', 'price' => 500, 'stock' => 10, 'updated_at' => '2026-12-01T00:00:00Z']);
    ($this->publish)('mouvements_stock', ['uuid' => (string) Str::uuid(), 'id' => 2, 'article_uuid' => $article, 'stock_apres' => 5, 'survenu_le' => '2026-12-01T02:00:00Z']);
    ($this->publish)('orders', ['uuid' => (string) Str::uuid(), 'status' => 'pending', 'total' => 500, 'stock_movements' => [['uuid' => (string) Str::uuid(), 'id' => 1, 'article_uuid' => $article, 'stock_apres' => 9, 'survenu_le' => '2026-12-01T01:00:00Z']]]);
    $this->getJson('/api/v1/replica/overview')->assertOk()->assertJsonPath('inventory.data.0.stock', 5);
    ($this->publish)('articles', ['uuid' => $article, 'name' => 'Canette', 'price' => 500, 'stock' => null]);
    $this->getJson('/api/v1/replica/overview')->assertOk()->assertJsonPath('inventory.data.0.stock', null);
});

it('withholds cumulative sales until the initial reception is complete and excludes cancelled credit exactly once', function (): void {
    $initialization = (string) Str::uuid();
    $context        = ['initialization_uuid' => $initialization, 'initialization_total' => 3];
    $server         = (string) Str::uuid();
    ($this->publish)('users', ['uuid' => $server, 'username' => 'paul'], $context, 'snapshot.initialized');
    $order = (string) Str::uuid();
    ($this->publish)('orders', ['uuid' => $order, 'id' => 42, 'server_uuid' => $server, 'status' => 'paid', 'total' => 1500, 'remise' => '150.00', 'annulations' => [['uuid' => (string) Str::uuid(), 'order_uuid' => $order, 'montant' => '900.00']]], $context, 'snapshot.initialized');
    $this->getJson('/api/v1/replica/overview')->assertOk()->assertJsonPath('initialization.complete', false)->assertJsonPath('summary.paid_sales', null);
    ($this->publish)('tables', ['uuid' => (string) Str::uuid(), 'label' => 'Table 1'], $context, 'snapshot.initialized');
    $this->getJson('/api/v1/replica/overview')->assertOk()->assertJsonPath('initialization.complete', true)->assertJsonPath('initialization.received', 3)
        ->assertJsonPath('summary.paid_sales', '450.00')->assertJsonPath('orders.0.server', 'paul');
});

it('keeps each cashiers identity and displays closure differences and their reasons', function (): void {
    $cashier = (string) Str::uuid();
    ($this->publish)('users', ['uuid' => $cashier, 'id' => $this->admin->id, 'username' => 'caisse distante']);
    ($this->publish)('sessions_caisse', ['uuid' => (string) Str::uuid(), 'id' => 1, 'user_uuid' => $cashier, 'fond_initial' => '100.00', 'montant_attendu' => '200.00', 'montant_compte' => '190.00', 'ecart' => '-10.00', 'cloturee_le' => now()->toISOString()], ['motif_ecart' => 'Erreur de comptage'], 'caisse.cloturee');
    $this->getJson('/api/v1/replica/overview')->assertOk()->assertJsonPath('sessions.0.cashier', 'caisse distante')->assertJsonPath('sessions.0.variance', '-10.00')->assertJsonPath('sessions.0.reason', 'Erreur de comptage');
    $this->assertDatabaseCount('sessions_caisse', 0);
});

it('paginates and filters the received inventory without leaking other sources', function (): void {
    foreach (range(1, 25) as $number) {
        ($this->publish)('articles', ['uuid' => (string) Str::uuid(), 'name' => sprintf('Canette %02d', $number), 'price' => 500]);
    }
    $this->getJson('/api/v1/replica/overview?page=2')->assertOk()->assertJsonCount(5, 'inventory.data')->assertJsonPath('inventory.total', 25)->assertJsonPath('inventory.page', 2);
    $this->getJson('/api/v1/replica/overview?q=Canette%2001')->assertOk()->assertJsonCount(1, 'inventory.data');
    $this->getJson('/api/v1/replica/overview?page=-1')->assertUnprocessable();
    $this->getJson('/api/v1/replica/overview?q=' . str_repeat('x', 121))->assertUnprocessable();
    $this->assertDatabaseCount('articles', 0);
    expect(DB::table('sync_objects')->count())->toBe(25);
});

it('reads a consistent PostgreSQL snapshot with JSON metadata without changing operational tables', function (): void {
    $database      = 'chezlea_overview_test_' . str_replace('-', '', (string) Str::uuid());
    $configuration = [...config('database.connections.pgsql'), 'url' => null, 'database' => 'postgres'];
    config(['database.connections.overview_pg_maintenance' => $configuration]);
    $maintenance = DB::connection('overview_pg_maintenance');
    $maintenance->statement('CREATE DATABASE "' . $database . '" TEMPLATE template0');
    $original = config('database.default');
    try {
        config(['database.connections.overview_pg_fixture' => [...$configuration, 'database' => $database], 'telescope.storage.database.connection' => 'overview_pg_fixture']);
        $this->artisan('migrate', ['--database' => 'overview_pg_fixture', '--force' => true])->assertSuccessful();
        DB::setDefaultConnection('overview_pg_fixture');
        ($this->publish)('articles', ['uuid' => (string) Str::uuid(), 'name' => 'Stock distant', 'price' => 500, 'stock' => 8], ['initialization_uuid' => (string) Str::uuid(), 'initialization_total' => 1], 'snapshot.initialized');
        ($this->publish)('sessions_caisse', ['uuid' => (string) Str::uuid(), 'ecart' => '-5.00', 'cloturee_le' => now()->toISOString()], ['motif_ecart' => 'Contrôle distant'], 'caisse.cloturee');
        $data = app(App\Services\ReplicaOverviewService::class)->read([]);
        expect($data['initialization']['complete'])->toBeTrue()->and($data['summary']['articles'])->toBe(1)
            ->and($data['inventory']['data'][0]['name'])->toBe('Stock distant')->and($data['sessions'][0]['reason'])->toBe('Contrôle distant');
        expect(DB::table('articles')->count())->toBe(0)->and(DB::table('sessions_caisse')->count())->toBe(0);
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('overview_pg_fixture');
        $maintenance->statement('DROP DATABASE IF EXISTS "' . $database . '" WITH (FORCE)');
        DB::purge('overview_pg_maintenance');
    }
})->skip(getenv('SYNC_POSTGRES_TEST') !== '1', 'Requires an explicitly enabled disposable PostgreSQL database.');
