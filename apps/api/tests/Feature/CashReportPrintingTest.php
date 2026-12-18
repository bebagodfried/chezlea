<?php

declare(strict_types=1);

use App\Models\Decaissement;
use App\Models\Encaissement;
use App\Models\NetworkPrintJob;
use App\Models\PrintConfiguration;
use App\Models\User;
use App\Services\CaisseService;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);

    $this->cashier = User::factory()->create(['username' => 'caissier-rapport']);
    $this->cashier->assignRole('caissier');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->otherCashier = User::factory()->create();
    $this->otherCashier->assignRole('caissier');

    $this->session = app(CaisseService::class)->ouvrir($this->cashier->id, '10000.00', now()->toDateString());

    $endpoint = ['host' => '192.168.1.50', 'port' => 9100, 'dots' => 576, 'cut' => true];
    PrintConfiguration::current()->update([
        'mode'     => 'network',
        'printers' => ['caisse' => $endpoint, 'cuisine' => [...$endpoint, 'host' => '192.168.1.51']],
    ]);

    Encaissement::query()->create([
        'uuid'              => (string) Str::uuid(),
        'cle_idempotence'   => (string) Str::uuid(),
        'session_caisse_id' => $this->session->id,
        'user_id'           => $this->cashier->id,
        'montant'           => '500.00',
        'remise'            => '0.00',
        'mode'              => 'especes',
        'order_ids'         => [],
        'details'           => [],
        'encaisse_le'       => now(),
    ]);
    Decaissement::query()->create([
        'uuid'              => (string) Str::uuid(),
        'cle_idempotence'   => (string) Str::uuid(),
        'session_caisse_id' => $this->session->id,
        'user_id'           => $this->cashier->id,
        'montant'           => '250.00',
        'categorie'         => 'autre',
        'motif'             => 'Petite caisse du midi',
        'survenu_le'        => now(),
    ]);
    app(CaisseService::class)->cloturer($this->session->id, $this->cashier->id, '9740.00', 'Billet froissé non compté');
});

it('lets the cashier read and print the closed cash report', function (): void {
    Sanctum::actingAs($this->cashier, ['api:access']);

    $this->get('/api/v1/caisse/' . $this->session->id . '/rapport')
        ->assertOk()
        ->assertSee('RAPPORT DE CAISSE')
        ->assertSee('Petite caisse du midi')
        ->assertSee('data-print-transport="network"', false);

    $this->postJson('/api/v1/printing/documents', ['type' => 'cash_report', 'id' => $this->session->id])
        ->assertOk()
        ->assertJsonPath('jobs.0.document_type', 'rapport_caisse')
        ->assertJsonPath('jobs.0.destination', 'caisse');

    $content = NetworkPrintJob::query()->firstOrFail()->content;
    expect($content)->toContain('RAPPORT DE CAISSE', 'Petite caisse du midi', 'Motif écart : Billet froissé non compté');

    $documents = $this->postJson('/api/v1/printing/documents/resolve', ['type' => 'cash_report', 'id' => $this->session->id])
        ->assertOk()
        ->assertJsonCount(1, 'documents')
        ->json('documents');

    expect($documents[0]['destination'])->toBe('caisse')->and($documents[0]['type'])->toBe('rapport_caisse');
    $this->assertDatabaseCount('network_print_jobs', 1);
});

it('lets an admin print another cashier closed report but refuses another cashier', function (): void {
    postAsUser('/api/v1/printing/documents', ['type' => 'cash_report', 'id' => $this->session->id], $this->admin)
        ->assertOk()
        ->assertJsonPath('jobs.0.destination', 'caisse');

    postAsUser('/api/v1/printing/documents', ['type' => 'cash_report', 'id' => $this->session->id], $this->otherCashier)
        ->assertForbidden();

    postAsUser('/api/v1/printing/documents/resolve', ['type' => 'cash_report', 'id' => $this->session->id], $this->admin)
        ->assertOk()
        ->assertJsonPath('documents.0.destination', 'caisse');

    $this->assertDatabaseCount('network_print_jobs', 1);
});
