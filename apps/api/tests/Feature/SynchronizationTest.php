<?php

declare(strict_types=1);

use App\Models\EvenementSynchronisation;
use App\Models\Setting;
use App\Services\SyncProtocol;
use App\Services\SyncSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->source = Setting::query()->where('key', 'sync_source_uuid')->value('value');
    config(['sync.mode' => 'replica', 'sync.receive_source_uuid' => $this->source, 'sync.key' => 'base64:' . base64_encode(str_repeat('s', 32)), 'sync.remote_url' => 'https://replica.example.test/api/v1/sync/events', 'sync.lock_store' => 'array']);
    Http::preventStrayRequests();
    $uuid           = (string) Str::uuid();
    $this->envelope = ['schema_version' => 1, 'event_uuid' => (string) Str::uuid(), 'source_uuid' => $this->source, 'sequence' => 1, 'occurred_at' => now()->toISOString(), 'type' => 'article.updated', 'object' => ['type' => 'articles', 'uuid' => $uuid], 'actor_uuid' => null, 'context' => [], 'data' => ['uuid' => $uuid, 'name' => 'Canette été', 'price' => 500, 'stock' => 12]];
    $this->deliver  = function (array $events, array $headers = []) {
        $body      = SyncProtocol::encode(['schema_version' => 1, 'source_uuid' => $this->source, 'events' => $events]);
        $timestamp = (string) now()->timestamp;

        return $this->call('POST', SyncProtocol::PATH, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SYNC_SOURCE' => $this->source, 'HTTP_X_SYNC_TIMESTAMP' => $timestamp, 'HTTP_X_SYNC_SIGNATURE' => SyncProtocol::signature($body, $this->source, $timestamp), ...$headers], $body);
    };
    $this->queue = function (?array $envelope = null): EvenementSynchronisation {
        $envelope ??= $this->envelope;

        return EvenementSynchronisation::query()->create(['uuid' => $envelope['event_uuid'], 'sequence' => $envelope['sequence'], 'type' => $envelope['type'], 'objet_type' => $envelope['object']['type'], 'objet_uuid' => $envelope['object']['uuid'], 'payload' => ['envelope' => $envelope], 'statut' => 'en_attente', 'tentatives' => 0]);
    };
    $this->ack = function ($request, array $changes = [], bool $signed = true) {
        $payload = json_decode($request->body(), true);
        $body    = SyncProtocol::encode(array_replace(['schema_version' => 1, 'source_uuid' => $this->source, 'request_sha256' => hash('sha256', $request->body()), 'accepted' => array_column($payload['events'], 'event_uuid')], $changes));

        return Http::response($body, 200, ['Content-Type' => 'application/json', 'X-Sync-Response-Signature' => $signed ? SyncProtocol::signature($body, $this->source, $request->header('X-Sync-Timestamp')[0], hash('sha256', $request->body())) : 'bad']);
    };
});

it('receives authentic events once and preserves full snapshots without changing operational tables', function (): void {
    $response = ($this->deliver)([$this->envelope])->assertOk()->assertJsonPath('accepted', [$this->envelope['event_uuid']]);
    expect($response->headers->get('X-Sync-Response-Signature'))->toHaveLength(64);
    ($this->deliver)([$this->envelope])->assertOk();
    $this->assertDatabaseCount('sync_received_events', 1);
    $this->assertDatabaseCount('sync_objects', 1);
    $this->assertDatabaseCount('articles', 0);
    expect(json_decode(DB::table('sync_objects')->value('data'), true)['name'])->toBe('Canette été');
});

it('rejects unsigned stale and unknown-source requests', function (string $damage): void {
    $headers = match ($damage) {
        'signature' => ['HTTP_X_SYNC_SIGNATURE' => 'bad'],
        'stale'     => ['HTTP_X_SYNC_TIMESTAMP' => (string) now()->subMinutes(6)->timestamp],
        'source'    => ['HTTP_X_SYNC_SOURCE' => (string) Str::uuid()],
    };
    ($this->deliver)([$this->envelope], $headers)->assertUnauthorized();
    $this->assertDatabaseCount('sync_received_events', 0);
})->with(['signature', 'stale', 'source']);

it('rejects changed replay identities and rolls a whole conflicting batch back', function (): void {
    ($this->deliver)([$this->envelope])->assertOk();
    $changed                  = $this->envelope;
    $changed['data']['price'] = 1;
    ($this->deliver)([$changed])->assertConflict();
    $next     = [...$this->envelope, 'sequence' => 2, 'event_uuid' => (string) Str::uuid()];
    $conflict = [...$this->envelope, 'sequence' => 3];
    ($this->deliver)([$next, $conflict])->assertConflict();
    $this->assertDatabaseCount('sync_received_events', 1);
    expect((int) DB::table('sync_sources')->value('last_sequence'))->toBe(1);
});

it('permits sequence gaps but refuses unknown late events without regressing snapshots', function (): void {
    $newer = [...$this->envelope, 'sequence' => 7];
    ($this->deliver)([$newer])->assertOk();
    $late = [...$this->envelope, 'sequence' => 3, 'event_uuid' => (string) Str::uuid()];
    ($this->deliver)([$late])->assertConflict();
    expect((int) DB::table('sync_objects')->value('sequence'))->toBe(7);
});

it('validates envelope identity shape order and batch size before writing', function (string $damage): void {
    $events = [$this->envelope];
    if ($damage === 'uuid') {
        $events[0]['data']['uuid'] = (string) Str::uuid();
    }
    if ($damage === 'table') {
        $events[0]['object']['type'] = 'personal_access_tokens';
    }
    if ($damage === 'version') {
        $events[0]['schema_version'] = 2;
    }
    if ($damage === 'order') {
        $events = [[...$this->envelope, 'sequence' => 2], [...$this->envelope, 'event_uuid' => (string) Str::uuid()]];
    }
    if ($damage === 'count') {
        $events = array_fill(0, 51, $this->envelope);
    }
    ($this->deliver)($events)->assertUnprocessable();
    $this->assertDatabaseCount('sync_sources', 0);
})->with(['uuid', 'table', 'version', 'order', 'count']);

it('rejects oversized requests and fails closed when disabled or missing the key', function (): void {
    config(['sync.max_bytes' => 10]);
    ($this->deliver)([$this->envelope])->assertStatus(413);
    config(['sync.max_bytes' => 1048576, 'sync.mode' => 'disabled']);
    ($this->deliver)([$this->envelope])->assertNotFound();
    config(['sync.mode' => 'replica']);
    $body      = SyncProtocol::encode(['schema_version' => 1, 'source_uuid' => $this->source, 'events' => [$this->envelope]]);
    $signature = SyncProtocol::signature($body, $this->source, (string) now()->timestamp);
    config(['sync.key' => null]);
    $this->call('POST', SyncProtocol::PATH, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SYNC_SOURCE' => $this->source, 'HTTP_X_SYNC_TIMESTAMP' => (string) now()->timestamp, 'HTTP_X_SYNC_SIGNATURE' => $signature], $body)->assertServiceUnavailable();
});

it('blocks remote business writes and receipt side effects even before route authorization', function (): void {
    $this->postJson('/api/v1/orders', [])->assertForbidden()->assertJsonPath('code', 'replica_read_only');
    $this->getJson('/api/v1/encaissements/1/recu')->assertForbidden()->assertJsonPath('code', 'replica_read_only');
    $this->postJson('/api/v1/auth/register', [])->assertForbidden();
});

it('signs outgoing batches and confirms only the acknowledged rows', function (): void {
    $event = ($this->queue)();
    config(['sync.mode' => 'local']);
    Http::fake(fn ($request) => ($this->ack)($request));
    expect(app(SyncSender::class)->push())->toBe(['state' => 'confirmed', 'confirmed' => 1]);
    expect($event->fresh()->confirme_le)->not->toBeNull()->and($event->fresh()->tentatives)->toBe(1);
    Http::assertSent(function ($request): bool {
        return hash_equals(SyncProtocol::signature($request->body(), $this->source, $request->header('X-Sync-Timestamp')[0]), $request->header('X-Sync-Signature')[0]);
    });
    expect(app(SyncSender::class)->push()['state'])->toBe('idle');
});

it('keeps events pending with backoff after network errors bad acknowledgments and server failures', function (string $failure): void {
    $event = ($this->queue)();
    config(['sync.mode' => 'local']);
    Http::fake(fn ($request) => match ($failure) {
        'timeout'       => Http::failedConnection(),
        '503'           => Http::response([], 503),
        'redirect'      => Http::response('', 302, ['Location' => 'https://elsewhere.example']),
        'unsigned'      => ($this->ack)($request, [], false),
        'missing'       => ($this->ack)($request, ['accepted' => []]),
        'wrong-source'  => ($this->ack)($request, ['source_uuid' => (string) Str::uuid()]),
        'wrong-request' => ($this->ack)($request, ['request_sha256' => str_repeat('0', 64)]),
    });
    $this->artisan('sync:push')->assertFailed();
    expect($event->fresh()->confirme_le)->toBeNull()->and($event->fresh()->tentatives)->toBe(1)->and($event->fresh()->prochaine_tentative_le->isFuture())->toBeTrue();
    expect(app(SyncSender::class)->push()['state'])->toBe('deferred');
    Http::assertSentCount(1);
    $this->travel(31)->seconds();
    app(SyncSender::class)->push();
    expect($event->fresh()->tentatives)->toBe(2)->and($event->fresh()->prochaine_tentative_le->diffInSeconds(now(), true))->toBeGreaterThanOrEqual(59);
})->with(['timeout', '503', 'redirect', 'unsigned', 'missing', 'wrong-source', 'wrong-request']);

it('handles a lost response by replaying the same event and receiving one durable copy', function (): void {
    $event = ($this->queue)();
    config(['sync.mode' => 'local']);
    $receiver = app(App\Services\SyncReceiver::class);
    $first    = true;
    Http::fake(function ($request) use (&$first, $receiver) {
        $receiver->receive(json_decode($request->body(), true));
        if ($first) {
            $first = false;

            return Http::failedConnection();
        }

        return ($this->ack)($request);
    });
    app(SyncSender::class)->push();
    expect($event->fresh()->confirme_le)->toBeNull();
    $this->travel(31)->seconds();
    expect(app(SyncSender::class)->push()['confirmed'])->toBe(1);
    $this->assertDatabaseCount('sync_received_events', 1);
});

it('does not bypass a deferred head or an active lock and never sends when disabled', function (): void {
    $event = ($this->queue)();
    $event->forceFill(['prochaine_tentative_le' => now()->addHour()])->save();
    ($this->queue)([...$this->envelope, 'sequence' => 2, 'event_uuid' => (string) Str::uuid()]);
    config(['sync.mode' => 'local']);
    expect(app(SyncSender::class)->push()['state'])->toBe('deferred');
    $lock = Cache::store('array')->lock('sync:push', 120);
    $lock->get();
    try {
        expect(app(SyncSender::class)->push()['state'])->toBe('busy');
    } finally {
        $lock->release();
    }
    config(['sync.mode' => 'disabled']);
    $this->artisan('sync:push')->assertSuccessful();
    Http::assertNothingSent();
});

it('rejects insecure or credential-bearing endpoints before sending', function (string $url): void {
    ($this->queue)();
    config(['sync.mode' => 'local', 'sync.remote_url' => $url]);
    $this->artisan('sync:push')->assertFailed();
    Http::assertNothingSent();
})->with(['http://replica.example.test/api/v1/sync/events', 'https://user@replica.example.test/api/v1/sync/events', 'https://replica.example.test/api/v1/sync/events?token=secret']);

it('preserves pending events when a real HTTP peer fails in the Postman simulation', function (string $failure): void {
    $url = getenv('SYNC_SIMULATION_URL');
    expect(parse_url($url, PHP_URL_HOST))->toBe('127.0.0.1');
    $event = ($this->queue)();
    config(['sync.mode' => 'local', 'sync.remote_url' => $url]);
    Http::allowStrayRequests([$url]);
    Http::globalRequestMiddleware(fn ($request) => $request->withHeader('x-mock-slug', 'replica')->withHeader('x-simulation-response', $failure));
    $expected = match ($failure) {
        'drop'        => 'http_502',
        'invalid_ack' => 'invalid_ack',
        default       => 'http_503',
    };
    expect(app(SyncSender::class)->push()['state'])->toBe($expected);
    expect($event->fresh()->confirme_le)->toBeNull()->and($event->fresh()->tentatives)->toBe(1)->and($event->fresh()->prochaine_tentative_le->isFuture())->toBeTrue();
})->with(['503', 'invalid_ack', 'drop'])->skip(! getenv('SYNC_SIMULATION_URL'), 'Opt-in real HTTP calls to the local Postman simulation only.');

it('migrates and receives atomic replay-safe batches on PostgreSQL', function (): void {
    $database      = 'chezlea_sync_test_' . str_replace('-', '', (string) Str::uuid());
    $configuration = [...config('database.connections.pgsql'), 'url' => null, 'database' => 'postgres'];
    config(['database.connections.sync_pg_maintenance' => $configuration]);
    $maintenance = DB::connection('sync_pg_maintenance');
    $maintenance->statement('CREATE DATABASE "' . $database . '" TEMPLATE template0');
    $original = config('database.default');
    try {
        config(['database.connections.sync_pg_fixture' => [...$configuration, 'database' => $database], 'telescope.storage.database.connection' => 'sync_pg_fixture']);
        $this->artisan('migrate', ['--database' => 'sync_pg_fixture', '--force' => true])->assertSuccessful();
        DB::setDefaultConnection('sync_pg_fixture');
        ($this->deliver)([$this->envelope])->assertOk();
        ($this->deliver)([$this->envelope])->assertOk();
        expect(DB::table('sync_received_events')->count())->toBe(1);
        $next = [...$this->envelope, 'sequence' => 2, 'event_uuid' => (string) Str::uuid()];
        ($this->deliver)([$next, [...$this->envelope, 'sequence' => 3]])->assertConflict();
        expect(DB::table('sync_received_events')->count())->toBe(1)->and((int) DB::table('sync_sources')->value('last_sequence'))->toBe(1);
        $source = Setting::query()->where('key', 'sync_source_uuid')->value('value');
        $valid  = ($this->queue)([...$this->envelope, 'source_uuid' => $source]);
        $legacy = EvenementSynchronisation::query()->create(['type' => 'article.updated', 'objet_type' => 'articles', 'objet_uuid' => $this->envelope['object']['uuid'], 'payload' => [], 'statut' => 'en_attente', 'tentatives' => 0]);
        config(['sync.mode' => 'local']);
        Http::fake(fn () => Http::response([], 503));
        expect(app(SyncSender::class)->push()['state'])->toBe('invalid_envelope')->and($valid->fresh()->tentatives)->toBe(0)->and($legacy->fresh()->tentatives)->toBe(1);
        Http::assertNothingSent();
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('sync_pg_fixture');
        $maintenance->statement('DROP DATABASE IF EXISTS "' . $database . '" WITH (FORCE)');
        DB::purge('sync_pg_maintenance');
    }
})->skip(getenv('SYNC_POSTGRES_TEST') !== '1', 'Requires an explicitly enabled disposable PostgreSQL test database.');

it('retains legacy events for explicit initialization instead of silently skipping them', function (): void {
    EvenementSynchronisation::query()->create(['type' => 'article.updated', 'objet_type' => 'articles', 'objet_uuid' => $this->envelope['object']['uuid'], 'payload' => [], 'statut' => 'en_attente', 'tentatives' => 0]);
    config(['sync.mode' => 'local']);
    expect(app(SyncSender::class)->push()['state'])->toBe('invalid_envelope');
    $this->artisan('sync:status')->expectsOutputToContain('Anciens événements à initialiser')->assertSuccessful();
    expect(EvenementSynchronisation::query()->first()->confirme_le)->toBeNull();
    Http::assertNothingSent();
});

it('retains oversized events without sending an invalid batch', function (): void {
    $envelope                        = $this->envelope;
    $envelope['data']['description'] = str_repeat('x', 1048576);
    $event                           = ($this->queue)($envelope);
    config(['sync.mode' => 'local']);
    expect(app(SyncSender::class)->push()['state'])->toBe('event_too_large')->and($event->fresh()->confirme_le)->toBeNull();
    Http::assertNothingSent();
});

it('drains ordered backlogs in bounded batches without losing the final partial batch', function (): void {
    foreach (range(1, 51) as $sequence) {
        ($this->queue)([...$this->envelope, 'sequence' => $sequence, 'event_uuid' => (string) Str::uuid()]);
    }
    config(['sync.mode' => 'local']);
    Http::fake(fn ($request) => ($this->ack)($request));
    expect(app(SyncSender::class)->push()['confirmed'])->toBe(50)->and(app(SyncSender::class)->push()['confirmed'])->toBe(1);
    expect(EvenementSynchronisation::query()->whereNotNull('confirme_le')->count())->toBe(51);
    Http::assertSentCount(2);
});
