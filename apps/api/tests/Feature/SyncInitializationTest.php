<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\EvenementSynchronisation;
use App\Models\Familly;
use App\Models\Setting;
use App\Models\User;
use App\Services\SyncInitialization;
use App\Services\SyncOutbox;
use App\Services\SyncProtocol;
use App\Services\SyncReceiver;
use App\Services\SyncSender;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['sync.mode' => 'disabled', 'sync.lock_store' => 'array', 'sync.key' => 'base64:' . base64_encode(str_repeat('i', 32)), 'sync.remote_url' => 'https://replica.example.test/api/v1/sync/events']);
    Http::preventStrayRequests();
    $this->maintenance = $this->mock(MaintenanceMode::class);
    $this->maintenance->shouldReceive('active')->andReturn(true)->byDefault();
    $this->user    = User::factory()->create();
    $this->deleted = User::factory()->create();
    $this->deleted->delete();
    $this->family  = Familly::query()->create(['name' => 'Boisson']);
    $this->article = Article::query()->create(['name' => 'Canette', 'price' => 500, 'stock' => 12, 'familly_id' => $this->family->id]);
    $this->legacy  = EvenementSynchronisation::query()->create(['type' => 'article.created', 'objet_type' => 'articles', 'objet_uuid' => $this->article->uuid, 'payload' => ['legacy' => true], 'statut' => 'en_attente', 'tentatives' => 0]);
});

it('previews without modifying data or sending requests', function (): void {
    $before = $this->legacy->fresh()->toArray();
    $this->artisan('sync:initialize')->expectsOutputToContain('Prévisualisation uniquement')->assertSuccessful();
    expect(SyncInitialization::state())->toBeNull()->and($this->legacy->fresh()->toArray())->toBe($before);
    $this->assertDatabaseCount('evenements_synchronisation', 1);
    Http::assertNothingSent();
});

it('prepares durable snapshots once including deleted staff and preserves the original outbox unchanged', function (): void {
    $before = $this->legacy->fresh()->toArray();
    $state  = app(SyncInitialization::class)->initialize();
    expect($state['total'])->toBe(4)->and($state['counts']['users'])->toBe(2)->and($state['cutoff'])->toBe($this->legacy->id)
        ->and($this->legacy->fresh()->toArray())->toBe($before)->and($this->legacy->fresh()->confirme_le)->toBeNull();
    $events = SyncInitialization::pending()->orderBy('id')->get();
    expect($events)->toHaveCount(4);
    foreach ($events as $event) {
        expect($event->payload['envelope']['sequence'])->toBe($event->id)
            ->and($event->payload['envelope']['context']['initialization_uuid'])->toBe($state['uuid']);
    }
    $staff = $events->where('objet_type', 'users');
    expect($staff->first()->payload['envelope']['data'])->not->toHaveKeys(['password', 'email', 'remember_token', 'two_fa_enabled']);
    expect($staff->firstWhere('objet_uuid', $this->deleted->uuid)->payload['envelope']['data']['deleted_at'])->not->toBeNull();
    expect(app(SyncInitialization::class)->initialize())->toEqual($state);
    $this->assertDatabaseCount('evenements_synchronisation', 5);
    Http::assertNothingSent();
});

it('requires maintenance before queuing initial snapshots', function (): void {
    $this->maintenance->shouldReceive('active')->andReturn(false);
    $this->artisan('sync:initialize', ['--enqueue' => true])->expectsOutputToContain('php artisan down')->assertFailed();
    expect(SyncInitialization::state())->toBeNull();
    $this->assertDatabaseCount('evenements_synchronisation', 1);
});

it('does not initialize a replica', function (): void {
    config(['sync.mode' => 'replica']);
    expect(fn () => app(SyncInitialization::class)->initialize())->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('evenements_synchronisation', 1);
});

it('shares the send lock to avoid initializing during an active transfer', function (): void {
    $lock = Cache::store('array')->lock('sync:push', 3600);
    expect($lock->get())->toBeTrue();
    try {
        expect(fn () => app(SyncInitialization::class)->initialize())->toThrow(RuntimeException::class, 'déjà en cours');
        expect(SyncInitialization::state())->toBeNull();
        $this->assertDatabaseCount('evenements_synchronisation', 1);
    } finally {
        $lock->release();
    }
});

it('rolls back the complete initialization when an object cannot fit in a transfer batch', function (): void {
    $this->article->update(['description' => str_repeat('a', 6000)]);
    config(['sync.max_bytes' => 4000]);
    expect(fn () => app(SyncInitialization::class)->initialize())->toThrow(RuntimeException::class, 'dépasse la taille');
    expect(SyncInitialization::state())->toBeNull()->and($this->legacy->fresh()->confirme_le)->toBeNull();
    $this->assertDatabaseCount('evenements_synchronisation', 1);
    expect($this->article->fresh()->stock)->toBe(12);
});

it('sends snapshots and subsequent changes through signed acknowledgments without confirming legacy events', function (): void {
    app(SyncInitialization::class)->initialize();
    $this->article->update(['price' => 700]);
    SyncOutbox::record('article.updated', $this->article);
    config(['sync.mode' => 'local']);
    Http::fake(function ($request) {
        $batch = json_decode($request->body(), true);
        expect($batch['events'][0]['type'])->toBe('snapshot.initialized');
        $accepted = app(SyncReceiver::class)->receive($batch);
        $body     = SyncProtocol::encode(['schema_version' => 1, 'source_uuid' => $batch['source_uuid'], 'request_sha256' => hash('sha256', $request->body()), 'accepted' => $accepted]);

        return Http::response($body, 200, ['X-Sync-Response-Signature' => SyncProtocol::signature($body, $batch['source_uuid'], $request->header('X-Sync-Timestamp')[0], hash('sha256', $request->body()))]);
    });
    expect(app(SyncSender::class)->push())->toBe(['state' => 'confirmed', 'confirmed' => 5]);
    expect(SyncInitialization::pending()->count())->toBe(0)->and($this->legacy->fresh()->confirme_le)->toBeNull();
    $article = DB::table('sync_objects')->where('object_uuid', $this->article->uuid)->value('data');
    expect(json_decode($article, true)['price'])->toBe(700);
    config(['sync.receive_source_uuid' => Setting::query()->where('key', 'sync_source_uuid')->value('value')]);
    $overview = app(App\Services\ReplicaOverviewService::class)->read([]);
    expect($overview['initialization']['complete'])->toBeTrue()->and($overview['summary']['users'])->toBe(1)
        ->and($overview['inventory']['data'][0]['price'])->toBe('700.00');
    expect(app(SyncSender::class)->push())->toBe(['state' => 'idle', 'confirmed' => 0]);
    $this->assertDatabaseCount('sync_received_events', 5);
    $this->artisan('sync:status')->expectsOutputToContain('Anciens événements conservés')->assertSuccessful();
});

it('fails closed if the source identity changes after initialization', function (): void {
    app(SyncInitialization::class)->initialize();
    Setting::query()->where('key', 'sync_source_uuid')->update(['value' => (string) Str::uuid()]);
    expect(fn () => SyncInitialization::pending())->toThrow(RuntimeException::class);
    Http::assertNothingSent();
});

it('initializes PostgreSQL under table locks and blocks concurrent business changes', function (): void {
    $database      = 'chezlea_init_test_' . str_replace('-', '', (string) Str::uuid());
    $configuration = [...config('database.connections.pgsql'), 'url' => null, 'database' => 'postgres'];
    config(['database.connections.init_pg_maintenance' => $configuration]);
    $maintenance = DB::connection('init_pg_maintenance');
    $maintenance->statement('CREATE DATABASE "' . $database . '" TEMPLATE template0');
    $original = config('database.default');
    try {
        config(['database.connections.init_pg_fixture' => [...$configuration, 'database' => $database], 'database.connections.init_pg_writer' => [...$configuration, 'database' => $database], 'telescope.storage.database.connection' => 'init_pg_fixture']);
        $this->artisan('migrate', ['--database' => 'init_pg_fixture', '--force' => true])->assertSuccessful();
        DB::setDefaultConnection('init_pg_fixture');
        User::factory()->create();
        $family  = Familly::query()->create(['name' => 'Fixture']);
        $article = Article::query()->create(['name' => 'Canette', 'price' => 500, 'stock' => 12, 'familly_id' => $family->id]);
        $blocked = false;
        EvenementSynchronisation::creating(function () use (&$blocked, $article): void {
            if ($blocked) {
                return;
            }
            $writer = DB::connection('init_pg_writer');
            $writer->statement("SET lock_timeout = '100ms'");
            try {
                $writer->table('articles')->where('id', $article->id)->update(['price' => 999]);
            } catch (Illuminate\Database\QueryException $exception) {
                expect($exception->getCode())->toBe('55P03');
                $blocked = true;
            }
        });
        $state = app(SyncInitialization::class)->initialize();
        expect($blocked)->toBeTrue()->and($state['total'])->toBe(3)->and($article->fresh()->price)->toBe(500);
        expect(SyncInitialization::pending()->count())->toBe(3);
    } finally {
        EvenementSynchronisation::flushEventListeners();
        EvenementSynchronisation::clearBootedModels();
        DB::setDefaultConnection($original);
        DB::purge('init_pg_writer');
        DB::purge('init_pg_fixture');
        $maintenance->statement('DROP DATABASE IF EXISTS "' . $database . '" WITH (FORCE)');
        DB::purge('init_pg_maintenance');
    }
})->skip(getenv('SYNC_POSTGRES_TEST') !== '1', 'Requires an explicitly enabled disposable PostgreSQL database.');
