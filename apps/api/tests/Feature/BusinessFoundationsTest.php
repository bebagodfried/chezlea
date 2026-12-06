<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\EvenementAudit;
use App\Models\EvenementSynchronisation;
use App\Models\Familly;
use App\Models\MouvementStock;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use App\Services\CaisseService;
use App\Services\EncaissementService;
use App\Services\OrderSettlementService;
use App\Services\SyncSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->orderServer = User::factory()->create();
    $this->orderServer->assignRole('serveur');
    $this->family  = Familly::query()->create(['name' => 'Boissons']);
    $this->article = Article::query()->create(['name' => 'Canette', 'price' => 500, 'familly_id' => $this->family->id, 'stock' => 10]);
    $this->table   = Table::query()->create(['label' => 'Terrasse']);
    $this->payload = ['cle_idempotence' => (string) Str::uuid(), 'type' => 'sur_place', 'table_id' => $this->table->id, 'items' => [['article_id' => $this->article->id, 'quantity' => 2]]];
    Sanctum::actingAs($this->admin, ['api:access']);
});

it('assigns unique immutable identifiers while keeping numeric API identifiers', function (): void {
    $response = postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated();
    $order    = Order::query()->findOrFail($response->json('id'));
    foreach ([$this->admin, $this->family, $this->table, $this->article, $order, $order->orderItems()->firstOrFail()] as $model) {
        expect(Str::isUuid($model->uuid))->toBeTrue();
        expect(fn () => $model->forceFill(['uuid' => (string) Str::uuid()])->save())->toThrow(LogicException::class);
    }
    $response->assertJsonPath('uuid', $order->fresh()->uuid)->assertJsonPath('server.uuid', $this->orderServer->fresh()->uuid);
    $this->getJson('/api/v1/articles')->assertJsonPath('0.uuid', $this->article->fresh()->uuid);
});

it('replays an identical order after price or stock changes without applying it twice', function (): void {
    $first  = postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated();
    $event  = EvenementSynchronisation::query()->where('type', 'order.validated')->firstOrFail();
    $frozen = $event->payload;
    $this->article->refresh()->update(['price' => 900, 'stock' => 0]);
    postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertOk()->assertJsonPath('uuid', $first->json('uuid'))->assertJsonPath('total', 1000);
    expect(Order::query()->count())->toBe(1)->and(MouvementStock::query()->count())->toBe(1)
        ->and(EvenementSynchronisation::query()->count())->toBe(4)
        ->and(EvenementSynchronisation::query()->where('type', 'order.validated')->count())->toBe(1)
        ->and(EvenementSynchronisation::query()->where('type', 'impression.created')->count())->toBe(2)
        ->and(EvenementSynchronisation::query()->where('type', 'preparation.issued')->count())->toBe(1)
        ->and($event->fresh()->payload)->toBe($frozen)
        ->and($this->article->fresh()->stock)->toBe(0);
});

it('rejects a reused order key with a different payload or owner', function (string $change): void {
    postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated();
    $payload = $this->payload;
    if ($change === 'quantity') {
        $payload['items'][0]['quantity'] = 3;
    } elseif ($change === 'comment') {
        $payload['commentaire'] = 'Autre panier';
    } elseif ($change === 'table') {
        $payload['table_id'] = Table::query()->create(['label' => 'Autre'])->id;
    } else {
        $other = User::factory()->create();
        $other->assignRole('serveur');
        $this->orderServer = $other;
        Sanctum::actingAs($other, ['api:access']);
    }
    postOrderAsServer('/api/v1/orders', $payload, $this->orderServer)->assertUnprocessable()->assertJsonValidationErrors('cle_idempotence');
    expect(Order::query()->count())->toBe(1)->and($this->article->fresh()->stock)->toBe(8);
})->with(['quantity', 'comment', 'table', 'owner']);

it('verifies the payload of historical orders without a stored request fingerprint', function (): void {
    $id = postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated()->json('id');
    DB::table('orders')->where('id', $id)->update(['empreinte_requete' => null]);
    postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertOk();
    $this->payload['items'][0]['quantity'] = 3;
    postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertUnprocessable();
});

it('rolls back inventory audit and outbox together when a later order line fails', function (): void {
    $unavailable              = Article::query()->create(['name' => 'Rupture', 'price' => 1000, 'familly_id' => $this->family->id, 'stock' => 0]);
    $this->payload['items'][] = ['article_id' => $unavailable->id, 'quantity' => 1];
    postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertUnprocessable();
    expect($this->article->fresh()->stock)->toBe(10)->and(Order::query()->count())->toBe(0)
        ->and(MouvementStock::query()->count())->toBe(0)->and(EvenementAudit::query()->count())->toBe(0)->and(EvenementSynchronisation::query()->count())->toBe(0);
});

it('records a versioned immutable order envelope with stable references and historical lines', function (): void {
    postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated();
    $event    = EvenementSynchronisation::query()->where('type', 'order.validated')->firstOrFail();
    $envelope = $event->payload['envelope'];
    expect($envelope['schema_version'])->toBe(1)->and($envelope['event_uuid'])->toBe($event->uuid)
        ->and($envelope['sequence'])->toBe($event->id)->and((int) $event->sequence)->toBe($event->id)
        ->and($envelope['source_uuid'])->toBe(Setting::query()->where('key', 'sync_source_uuid')->value('value'))
        ->and($envelope['actor_uuid'])->toBe($this->orderServer->uuid)
        ->and($envelope['data']['server_uuid'])->toBe($this->orderServer->uuid)->and($envelope['data']['table_uuid'])->toBe($this->table->uuid)
        ->and($envelope['data']['items'][0]['article_uuid'])->toBe($this->article->uuid)
        ->and($envelope['data']['items'][0]['price'])->toBe(500)->and($envelope['data']['stock_movements'][0]['stock_apres'])->toBe('8.000');
    $event->update(['statut' => 'confirme', 'confirme_le' => now()]);
    expect(fn () => $event->update(['payload' => ['falsified' => true]]))->toThrow(LogicException::class);
    $audit = EvenementAudit::query()->firstOrFail();
    expect(fn () => $audit->update(['apres' => []]))->toThrow(LogicException::class);
    expect(fn () => $audit->delete())->toThrow(LogicException::class);
    $this->admin->forceFill(['remember_token' => 'secret-token'])->save();
    $userSnapshot = SyncSnapshot::capture($this->admin);
    expect($userSnapshot)->not->toHaveKeys(['password', 'remember_token', 'email', 'two_fa_enabled']);
});

it('requires full settlement and cash rights then records the status transition only once', function (): void {
    $id         = postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated()->json('id');
    $order      = Order::query()->findOrFail($id);
    $settlement = app(OrderSettlementService::class);
    $cashier    = User::factory()->create();
    $cashier->assignRole('caissier');
    expect(fn () => $settlement->settle($order, $cashier->id))->toThrow(ValidationException::class);
    $session = app(CaisseService::class)->ouvrir($cashier->id, '0.00', '2026-12-05');
    app(EncaissementService::class)->encaisser($cashier->id, $session->id, [$id], '1000.00', '0.00', 'especes', (string) Str::uuid());
    expect($order->fresh()->status)->toBe('paid');
    $settlement->settle($order, $cashier->id);
    expect(EvenementSynchronisation::query()->where('type', 'order.paid')->count())->toBe(1)
        ->and(EvenementAudit::query()->where('action', 'commande.soldee')->count())->toBe(1);
    $event = EvenementSynchronisation::query()->where('type', 'encaissement.created')->firstOrFail();
    expect($event->payload['envelope']['data']['payments'][0]['order_uuid'])->toBe($order->uuid)
        ->and($event->payload['envelope']['data']['session_caisse_uuid'])->toBe($session->uuid);
    expect(fn () => $order->refresh()->update(['status' => 'pending']))->toThrow(LogicException::class);
    expect(fn () => $order->refresh()->update(['total' => 5]))->toThrow(LogicException::class);
    $server = User::factory()->create();
    Spatie\Permission\Models\Role::findOrCreate('serveur', 'web');
    $server->assignRole('serveur');
    expect(fn () => $settlement->settle($order, $server->id))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});

it('keeps cancelled orders terminal including the historical spelling', function (string $status): void {
    $order = Order::query()->create(['server_id' => $this->admin->id, 'type' => 'a_emporter', 'status' => $status, 'total' => 500]);
    expect(fn () => $order->update(['status' => 'pending']))->toThrow(LogicException::class);
    $cashier = User::factory()->create();
    $cashier->assignRole('caissier');
    expect(fn () => app(OrderSettlementService::class)->settle($order, $cashier->id))->toThrow(ValidationException::class);
})->with(['cancelled', 'canceled']);

it('traces catalog creation and stock adjustments using durable article identifiers', function (): void {
    $id      = $this->postJson('/api/v1/articles', ['name' => 'Jus', 'price' => 700, 'familly_id' => $this->family->id, 'destockable' => true, 'stock_initial' => 4])->assertCreated()->json('id');
    $article = Article::query()->findOrFail($id);
    $audit   = EvenementAudit::query()->where('action', 'stock.ajuste')->firstOrFail();
    expect($audit->objet_uuid)->toBe($article->uuid);
    $event = EvenementSynchronisation::query()->where('type', 'article.created')->firstOrFail();
    expect($event->payload['envelope']['data']['familly_uuid'])->toBe($this->family->uuid)
        ->and($event->payload['envelope']['actor_uuid'])->toBe($this->admin->uuid);
    $this->postJson('/api/v1/tables', ['label' => 'Nouvelle'])->assertCreated();
    expect(EvenementSynchronisation::query()->where('type', 'table.created')->count())->toBe(1);
    $cashier = User::factory()->create();
    $cashier->assignRole('caissier');
    app(CaisseService::class)->cloturer(app(CaisseService::class)->ouvrir($cashier->id, '1000.00', '2026-12-05')->id, $cashier->id, '900.00', 'Erreur de comptage');
    $closed = EvenementSynchronisation::query()->where('type', 'caisse.cloturee')->firstOrFail();
    expect($closed->payload['envelope']['context']['motif_ecart'])->toBe('Erreur de comptage');
});

it('upgrades a populated historical database without losing rows relationships or amounts', function (): void {
    postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated();
    $tables = ['users', 'famillies', 'tables', 'articles', 'orders', 'order_items'];
    $legacy = [];
    foreach ($tables as $table) {
        $legacy[$table] = DB::table($table)->get()->map(function ($row) use ($table): array {
            $data = (array) $row;
            if ($table !== 'orders') {
                unset($data['uuid']);
            }
            unset($data['empreinte_requete']);
            if (in_array($table, ['famillies', 'tables'], true)) {
                unset($data['active']);
            }
            if ($table === 'articles') {
                unset($data['active'], $data['unit'], $data['stock_threshold']);
            }
            if ($table === 'order_items') {
                unset($data['bon_preparation_id'], $data['designation'], $data['commentaire'], $data['annulation_id'], $data['annule_le']);
            }

            return $data;
        })->all();
    }
    $original       = DB::getDefaultConnection();
    $originalSchema = DB::connection()->getSchemaBuilder();
    config(['database.connections.foundation_upgrade' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
    DB::setDefaultConnection('foundation_upgrade');
    Illuminate\Support\Facades\Schema::swap(DB::connection()->getSchemaBuilder());
    try {
        foreach (glob(database_path('migrations/*.php')) as $file) {
            if (str_starts_with(basename($file), '2026_12_04_') || in_array(basename($file), ['0001_01_01_000000_create_users_table.php', '2026_05_08_000001_add_two_fa_enabled_to_users_table.php', '2026_05_08_000003_create_settings_table.php', '2026_12_05_033209_add_cash_tender_to_encaissements_table.php'], true)) {
                (require $file)->up();
            }
        }
        foreach ($tables as $table) {
            DB::table($table)->insert($legacy[$table]);
        }
        $add      = require database_path('migrations/2026_12_05_094658_add_stable_uuids_to_business_tables.php');
        $backfill = require database_path('migrations/2026_12_05_094659_backfill_stable_business_identifiers.php');
        $require  = require database_path('migrations/2026_12_05_094700_require_stable_business_identifiers.php');
        $add->up();
        $backfill->up();
        $require->up();
        $firstPass = [];
        foreach ($tables as $table) {
            $rows = DB::table($table)->get()->map(fn ($row): array => (array) $row)->all();
            foreach ($rows as $index => $row) {
                expect(Str::isUuid($row['uuid']))->toBeTrue();
                if ($table !== 'orders') {
                    unset($row['uuid']);
                }
                unset($row['empreinte_requete']);
                expect($row)->toBe($legacy[$table][$index]);
            }
            $firstPass[$table] = $rows;
        }
        $source = Setting::query()->where('key', 'sync_source_uuid')->value('value');
        $backfill->up();
        foreach ($tables as $table) {
            expect(DB::table($table)->get()->map(fn ($row): array => (array) $row)->all())->toBe($firstPass[$table]);
        }
        expect(Setting::query()->where('key', 'sync_source_uuid')->value('value'))->toBe($source);
        expect(DB::select('PRAGMA foreign_key_check'))->toBe([]);
        $require->down();
        $require->up();
        foreach ($tables as $table) {
            expect(DB::table($table)->get()->map(fn ($row): array => (array) $row)->all())->toBe($firstPass[$table]);
        }
    } finally {
        DB::setDefaultConnection($original);
        Illuminate\Support\Facades\Schema::swap($originalSchema);
        DB::purge('foundation_upgrade');
    }
});

it('protects validated line amounts and keeps lines in the history', function (): void {
    $id   = postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated()->json('id');
    $line = Order::query()->findOrFail($id)->orderItems()->firstOrFail();
    expect(fn () => $line->update(['price' => 1]))->toThrow(LogicException::class);
    expect(fn () => $line->refresh()->update(['quantity' => 999]))->toThrow(LogicException::class);
    expect(fn () => $line->refresh()->delete())->toThrow(LogicException::class);
    expect($line->fresh()->price)->toBe(500)->and($line->fresh()->quantity)->toBe(2);
});

it('batches event reference lookups independently of the number of order lines', function (): void {
    $id    = postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated()->json('id');
    $order = Order::query()->findOrFail($id);
    DB::enableQueryLog();
    try {
        DB::flushQueryLog();
        SyncSnapshot::capture($order);
        $queriesForOneLine = count(DB::getQueryLog());
        foreach (range(1, 12) as $index) {
            $order->orderItems()->create(['article_id' => $this->article->id, 'quantity' => 1, 'price' => 500, 'status' => 'pending']);
        }
        DB::flushQueryLog();
        $snapshot = SyncSnapshot::capture($order);
        expect(count(DB::getQueryLog()))->toBe($queriesForOneLine)->and($snapshot['items'])->toHaveCount(13);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
});

it('canonicalizes item ordering when retrying the same cart', function (): void {
    $second                   = Article::query()->create(['name' => 'Jus', 'price' => 900, 'familly_id' => $this->family->id]);
    $this->payload['items'][] = ['article_id' => $second->id, 'quantity' => 1];
    $id                       = postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertCreated()->json('id');
    $this->payload['items']   = array_reverse($this->payload['items']);
    postOrderAsServer('/api/v1/orders', $this->payload, $this->orderServer)->assertOk()->assertJsonPath('id', $id);
    expect(Order::query()->count())->toBe(1)->and($this->article->fresh()->stock)->toBe(8);
});
