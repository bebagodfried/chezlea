<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\BonPreparation;
use App\Models\Familly;
use App\Models\NetworkPrintJob;
use App\Models\PrintConfiguration;
use App\Models\User;
use App\Services\CaisseService;
use App\Services\EscPosRenderer;
use App\Services\NetworkPrinterTransport;
use App\Services\NetworkPrintService;
use App\Services\NetworkPrintTransferException;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    foreach (['server' => 'serveur', 'cashier' => 'caissier', 'admin' => 'admin'] as $key => $role) {
        $this->$key = User::factory()->create();
        $this->$key->assignRole($role);
    }
    $this->cash          = app(CaisseService::class)->ouvrir($this->cashier->id, '10000', now()->toDateString());
    $family              = Familly::query()->create(['name' => 'Plats']);
    $this->meal          = Article::query()->create(['name' => 'Riz épicé', 'price' => 1000, 'familly_id' => $family->id, 'stock' => null]);
    $this->drink         = Article::query()->create(['name' => 'Canette', 'price' => 500, 'familly_id' => $family->id, 'stock' => 10]);
    $this->endpoint      = ['host' => '192.168.1.50', 'port' => 9100, 'dots' => 576, 'cut' => true];
    $this->configuration = ['mode' => 'network', 'printers' => ['caisse' => $this->endpoint, 'cuisine' => [...$this->endpoint, 'host' => '192.168.1.51']]];
    PrintConfiguration::current()->update($this->configuration);
    Sanctum::actingAs($this->server, ['api:access']);
    $this->orderId  = $this->postJson('/api/v1/orders', ['type' => 'a_emporter', 'cle_idempotence' => (string) Str::uuid(), 'commentaire' => 'Allergie arachide', 'items' => [['article_id' => $this->meal->id, 'quantity' => 1, 'commentaire' => 'Sans piment'], ['article_id' => $this->drink->id, 'quantity' => 1]]])->assertCreated()->json('id');
    $batch          = BonPreparation::with('impressions')->where('order_id', $this->orderId)->firstOrFail();
    $this->document = ['type' => 'preparation', 'id' => $batch->id, 'key' => $batch->impressions->first()->cle_idempotence];
});

it('routes two destinations with stable content and does not duplicate a resumed document', function (): void {
    $jobs = $this->postJson('/api/v1/printing/documents', $this->document)->assertOk()->assertJsonCount(2, 'jobs')->json('jobs');
    expect(array_column($jobs, 'destination'))->toBe(['cuisine', 'caisse']);
    expect($jobs[0])->not->toHaveKey('content')->not->toHaveKey('endpoint')->not->toHaveKey('layout');
    $kitchen = NetworkPrintJob::findOrFail($jobs[0]['id']);
    expect($kitchen->layout['version'])->toBe(1);
    expect(collect($kitchen->layout['blocks'])->where('type', 'item')->pluck('name')->all())->toBe(['Riz épicé']);
    $snapshot = $kitchen->layout;
    expect($kitchen->content)->toContain('Riz épicé', 'Sans piment', 'Allergie arachide')->not->toContain('Canette');
    expect(NetworkPrintJob::findOrFail($jobs[1]['id'])->content)->toContain('Canette', '1500');
    $this->meal->update(['name' => 'Renommé']);
    PrintConfiguration::current()->update(['printers' => ['caisse' => $this->endpoint, 'cuisine' => $this->endpoint]]);
    $this->postJson('/api/v1/printing/documents', $this->document)->assertOk()->assertJsonPath('jobs.0.id', $jobs[0]['id']);
    expect($kitchen->fresh()->endpoint['host'])->toBe('192.168.1.51');
    expect($kitchen->fresh()->layout)->toBe($snapshot);
    $this->assertDatabaseCount('network_print_jobs', 2);
    $this->assertDatabaseCount('orders', 1);
    expect($this->drink->fresh()->stock)->toBe(9);
});

it('rejects another server, admins, supervisors and invalid document references', function (): void {
    foreach (['serveur', 'superviseur', 'admin'] as $role) {
        $other = User::factory()->create();
        $other->assignRole($role);
        postAsUser('/api/v1/printing/documents', $this->document, $other)->assertForbidden();
    }
    $this->postJson('/api/v1/printing/documents', [...$this->document, 'key' => (string) Str::uuid()])->assertNotFound();
    $this->postJson('/api/v1/printing/documents', ['type' => 'table', 'order_ids' => []])->assertUnprocessable();
    $this->assertDatabaseCount('network_print_jobs', 0);
});

it('reserves configuration to admin and rejects nonprivate destinations', function (): void {
    $this->putJson('/api/v1/printing/configuration', $this->configuration)->assertForbidden();
    Sanctum::actingAs($this->admin, ['api:access']);
    foreach (['127.0.0.1', '169.254.169.254', '8.8.8.8', 'printer.local', '192.168.1.1:80', '::1'] as $host) {
        $this->putJson('/api/v1/printing/configuration', ['mode' => 'network', 'printers' => ['caisse' => [...$this->endpoint, 'host' => $host], 'cuisine' => $this->endpoint]])->assertUnprocessable();
    }
    $this->putJson('/api/v1/printing/configuration', ['mode' => 'network', 'printers' => []])->assertUnprocessable();
    $this->putJson('/api/v1/printing/configuration', $this->configuration)->assertOk();
    $this->assertDatabaseHas('evenements_audit', ['action' => 'impression.configuration']);
});

it('pauses the queue in browser mode and blocks replica writes', function (): void {
    PrintConfiguration::current()->update(['mode' => 'browser']);
    $this->postJson('/api/v1/printing/documents', $this->document)->assertUnprocessable();
    expect(app(NetworkPrintService::class)->dispatchPending())->toBe(0);
    config(['sync.mode' => 'replica']);
    $this->postJson('/api/v1/printing/documents', $this->document)->assertForbidden();
});

it('keeps independent results and never automatically retries success or uncertainty', function (): void {
    $this->postJson('/api/v1/printing/documents', $this->document)->assertOk();
    $transport = Mockery::mock(NetworkPrinterTransport::class);
    $transport->shouldReceive('send')->once()->withArgs(fn ($ep, $bytes) => $ep['host'] === '192.168.1.51' && str_starts_with($bytes, "\x1b\x40"))->andReturnNull();
    $transport->shouldReceive('send')->once()->withArgs(fn ($ep) => $ep['host'] === '192.168.1.50')->andThrow(new NetworkPrintTransferException(true));
    $this->app->instance(NetworkPrinterTransport::class, $transport);
    expect(app(NetworkPrintService::class)->dispatchPending())->toBe(2);
    expect(NetworkPrintJob::orderBy('id')->pluck('status')->all())->toBe(['sent', 'uncertain']);
    $this->postJson('/api/v1/printing/documents', $this->document)->assertOk();
    expect(app(NetworkPrintService::class)->dispatchPending())->toBe(0);
    $this->postJson('/api/v1/printing/jobs/' . NetworkPrintJob::latest('id')->value('id') . '/retry')->assertUnprocessable();
});

it('requires an explicit retry for failed connections and uses the new printer configuration', function (): void {
    $this->postJson('/api/v1/printing/documents', $this->document)->assertOk();
    $transport = Mockery::mock(NetworkPrinterTransport::class);
    $transport->shouldReceive('send')->twice()->andThrow(new NetworkPrintTransferException(false));
    $this->app->instance(NetworkPrinterTransport::class, $transport);
    app(NetworkPrintService::class)->dispatchPending();
    $job = NetworkPrintJob::first();
    expect($job->status)->toBe('failed');
    expect(app(NetworkPrintService::class)->dispatchPending())->toBe(0);
    PrintConfiguration::current()->update(['printers' => ['cuisine' => [...$this->endpoint, 'host' => '192.168.1.99'], 'caisse' => $this->endpoint]]);
    $this->postJson('/api/v1/printing/jobs/' . $job->id . '/retry')->assertOk();
    expect($job->fresh()->endpoint['host'])->toBe('192.168.1.99');
    $this->postJson('/api/v1/printing/jobs/' . $job->id . '/retry')->assertUnprocessable();
});

it('requires motivated explicit duplicates and deduplicates their request keys', function (): void {
    $this->postJson('/api/v1/printing/documents', $this->document)->assertOk();
    $job = NetworkPrintJob::first();
    $job->update(['status' => 'uncertain']);
    $payload = ['cle_idempotence' => (string) Str::uuid(), 'motif' => 'Papier contrôlé, aucune sortie'];
    $path    = '/api/v1/printing/jobs/' . $job->id . '/duplicates';
    $this->postJson($path, [...$payload, 'motif' => ''])->assertUnprocessable();
    $id = $this->postJson($path, $payload)->assertOk()->json('job.id');
    $this->postJson($path, $payload)->assertOk()->assertJsonPath('job.id', $id);
    $this->postJson($path, [...$payload, 'motif' => 'Autre motif'])->assertUnprocessable();
    expect(NetworkPrintJob::find($id)->content)->toStartWith("DUPLICATA\n");
    expect(NetworkPrintJob::find($id)->layout['blocks'][0]['text'])->toBe('DUPLICATA');
    expect($job->fresh()->status)->toBe('uncertain');
    $this->assertDatabaseCount('network_print_jobs', 3);
    postAsUser($path, ['cle_idempotence' => (string) Str::uuid(), 'motif' => 'Autre caissier'], $this->cashier)->assertForbidden();
});

it('marks stale interrupted sends uncertain without resending', function (): void {
    $this->postJson('/api/v1/printing/documents', $this->document)->assertOk();
    NetworkPrintJob::query()->update(['status' => 'sending', 'updated_at' => now()->subMinutes(3)]);
    expect(app(NetworkPrintService::class)->dispatchPending())->toBe(0);
    expect(NetworkPrintJob::pluck('status')->unique()->all())->toBe(['uncertain']);
});

it('prints only the cashier own historical receipt without another charge', function (): void {
    Sanctum::actingAs($this->cashier, ['api:access']);
    $id = $this->postJson('/api/v1/encaissements', ['session_caisse_id' => $this->cash->id, 'order_ids' => [$this->orderId], 'montant' => '1500', 'mode' => 'especes', 'montant_recu' => '2000', 'cle_idempotence' => (string) Str::uuid()])->assertCreated()->json('id');
    $this->postJson('/api/v1/printing/documents', ['type' => 'receipt', 'id' => $id])->assertOk();
    expect(NetworkPrintJob::first()->content)->toContain('TOTAL ENCAISSÉ : 1500.00', 'MONNAIE RENDUE : 500.00', 'Sans piment');
    postAsUser('/api/v1/printing/documents', ['type' => 'receipt', 'id' => $id], $this->server)->assertForbidden();
    $this->postJson('/api/v1/printing/documents', ['type' => 'receipt', 'id' => $id])->assertOk();
    $this->assertDatabaseCount('network_print_jobs', 1);
    $this->assertDatabaseCount('encaissements', 1);
});

it('prints a table snapshot for its server and reuses unchanged content', function (): void {
    $payload = ['type' => 'table', 'order_ids' => [$this->orderId]];
    $this->postJson('/api/v1/printing/documents', $payload)->assertOk()->assertJsonPath('jobs.0.destination', 'caisse');
    $this->postJson('/api/v1/printing/documents', $payload)->assertOk();
    expect(NetworkPrintJob::first()->content)->toContain('RESTE À PAYER : 1500.00');
    $this->assertDatabaseCount('network_print_jobs', 1);
});

it('isolates job history and requires the cashier open session', function (): void {
    $this->postJson('/api/v1/printing/documents', $this->document)->assertOk();
    $this->getJson('/api/v1/printing')->assertOk()->assertJsonCount(2, 'jobs')->assertJsonPath('printers', null);
    Sanctum::actingAs($this->cashier, ['api:access']);
    $this->getJson('/api/v1/printing')->assertOk()->assertJsonCount(0, 'jobs');
    app(CaisseService::class)->cloturer($this->cash->id, $this->cashier->id, '10000', null);
    $this->postJson('/api/v1/printing/documents', $this->document)->assertForbidden();
    Sanctum::actingAs($this->admin, ['api:access']);
    $this->getJson('/api/v1/printing')->assertOk()->assertJsonCount(2, 'jobs')->assertJsonPath('can_configure', true);
});

it('resolves mobile print documents without enqueueing server jobs', function (): void {
    $response = $this->postJson('/api/v1/printing/documents/resolve', $this->document)->assertOk()->assertJsonCount(2, 'documents')->json('documents');
    expect(array_column($response, 'destination'))->toBe(['cuisine', 'caisse']);
    expect($response[0])->toHaveKeys(['key', 'type', 'destination', 'content', 'layout', 'guard']);
    expect($response[0]['layout']['version'])->toBe(1);
    $kitchenItems = collect($response[0]['layout']['blocks'])->where('type', 'item')->pluck('name')->all();
    expect($kitchenItems)->toBe(['Riz épicé']);
    expect($response[0]['content'])->toContain('Riz épicé', 'Sans piment')->not->toContain('Canette');
    expect($response[1]['content'])->toContain('Canette', '1500');
    $this->assertDatabaseCount('network_print_jobs', 0);

    $table = $this->postJson('/api/v1/printing/documents/resolve', ['type' => 'table', 'order_ids' => [$this->orderId]])->assertOk()->assertJsonCount(1, 'documents')->json('documents.0');
    expect($table['type'])->toBe('ticket_table');
    expect($table['content'])->toContain('RESTE À PAYER');
    $this->assertDatabaseCount('network_print_jobs', 0);

    postAsUser('/api/v1/printing/documents/resolve', $this->document, $this->admin)->assertForbidden();
    $this->postJson('/api/v1/printing/documents/resolve', [...$this->document, 'key' => (string) Str::uuid()])->assertNotFound();
    $this->postJson('/api/v1/printing/documents/resolve', ['type' => 'table', 'order_ids' => []])->assertUnprocessable();
})->group('mobile-print');

it('renders accents as bounded raster graphics and supports the cutter option', function (): void {
    $renderer = app(EscPosRenderer::class);
    expect($renderer->render('Été — Riz épicé', 576, true))->toStartWith("\x1b\x40\x1d\x76\x30\x00")->toEndWith("\x1d\x56\x42\x00");
    expect($renderer->render('Sans coupe', 416, false))->toEndWith("\x1b\x64\x04");
    expect(fn () => $renderer->render('Invalide', 900, true))->toThrow(RuntimeException::class);
});

it('blocks a queued obsolete preparation before any network write', function (): void {
    $this->postJson('/api/v1/printing/documents', $this->document)->assertOk();
    App\Models\OrderItem::query()->where('order_id', $this->orderId)->update(['status' => 'cancelled']);
    $transport = Mockery::mock(NetworkPrinterTransport::class);
    $transport->shouldNotReceive('send');
    $this->app->instance(NetworkPrinterTransport::class, $transport);
    app(NetworkPrintService::class)->dispatchPending();
    expect(NetworkPrintJob::pluck('status')->unique()->all())->toBe(['obsolete']);
});

it('queues distinct test tickets without touching business ledgers', function (): void {
    $payload = ['cle_idempotence' => (string) Str::uuid()];
    $this->postJson('/api/v1/printing/test/caisse', $payload)->assertForbidden();
    Sanctum::actingAs($this->admin, ['api:access']);
    $id = $this->postJson('/api/v1/printing/test/caisse', $payload)->assertOk()->json('job.id');
    $this->postJson('/api/v1/printing/test/caisse', $payload)->assertOk()->assertJsonPath('job.id', $id);
    $this->postJson('/api/v1/printing/test/cuisine', $payload)->assertUnprocessable();
    expect(NetworkPrintJob::find($id)->content)->toContain('TEST D’IMPRESSION', 'CAISSE', 'Été');
    $this->assertDatabaseCount('network_print_jobs', 1);
    $this->assertDatabaseCount('encaissements', 0);
});

it('requires manual resumption of held jobs after switching back from browser printing', function (): void {
    $this->postJson('/api/v1/printing/documents', $this->document)->assertOk();
    Sanctum::actingAs($this->admin, ['api:access']);
    $this->putJson('/api/v1/printing/configuration', [...$this->configuration, 'mode' => 'browser'])->assertOk();
    expect(NetworkPrintJob::pluck('status')->unique()->all())->toBe(['paused']);
    $this->putJson('/api/v1/printing/configuration', $this->configuration)->assertOk();
    expect(app(NetworkPrintService::class)->dispatchPending())->toBe(0);
    Sanctum::actingAs($this->server, ['api:access']);
    $this->postJson('/api/v1/printing/jobs/' . NetworkPrintJob::first()->id . '/retry')->assertOk()->assertJsonPath('job.status', 'pending');
});
