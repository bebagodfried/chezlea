<?php

declare(strict_types=1);

use App\Models\NetworkPrintJob;
use App\Models\User;
use App\Services\NetworkPrinterTransport;
use App\Services\NetworkPrintService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

it('persists and resumes printing safely on an isolated PostgreSQL database', function (): void {
    $database      = 'chezlea_print_test_' . str_replace('-', '', (string) Str::uuid());
    $configuration = [...config('database.connections.pgsql'), 'url' => null, 'database' => 'postgres'];
    config(['database.connections.print_maintenance' => $configuration]);
    $maintenance = DB::connection('print_maintenance');
    $maintenance->statement('CREATE DATABASE "' . $database . '" TEMPLATE template0');
    $original = config('database.default');
    try {
        config(['database.connections.print_fixture' => [...$configuration, 'database' => $database], 'telescope.storage.database.connection' => 'print_fixture']);
        $this->artisan('migrate', ['--database' => 'print_fixture', '--force' => true])->assertSuccessful();
        DB::setDefaultConnection('print_fixture');
        $this->seed(Database\Seeders\RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Sanctum::actingAs($admin, ['api:access']);
        $endpoint = ['host' => '192.168.1.50', 'port' => 9100, 'dots' => 576, 'cut' => true];
        $settings = ['mode' => 'network', 'printers' => ['caisse' => $endpoint, 'cuisine' => [...$endpoint, 'host' => '192.168.1.51']]];
        $this->putJson('/api/v1/printing/configuration', $settings)->assertOk();
        $key = (string) Str::uuid();
        $job = $this->postJson('/api/v1/printing/test/caisse', ['cle_idempotence' => $key])->assertOk()->json('job.id');
        $this->postJson('/api/v1/printing/test/caisse', ['cle_idempotence' => $key])->assertOk()->assertJsonPath('job.id', $job);
        $transport = Mockery::mock(NetworkPrinterTransport::class);
        $transport->shouldReceive('send')->once()->andReturnNull();
        $this->app->instance(NetworkPrinterTransport::class, $transport);
        expect(app(NetworkPrintService::class)->dispatchPending())->toBe(1);
        expect(NetworkPrintJob::findOrFail($job)->status)->toBe('sent');
        expect(app(NetworkPrintService::class)->dispatchPending())->toBe(0);
        $payload = ['cle_idempotence' => (string) Str::uuid(), 'motif' => 'Contrôle du duplicata de test'];
        $copy    = $this->postJson('/api/v1/printing/jobs/' . $job . '/duplicates', $payload)->assertOk()->json('job.id');
        $this->postJson('/api/v1/printing/jobs/' . $job . '/duplicates', $payload)->assertOk()->assertJsonPath('job.id', $copy);
        $this->putJson('/api/v1/printing/configuration', [...$settings, 'mode' => 'browser'])->assertOk();
        expect(NetworkPrintJob::findOrFail($copy)->status)->toBe('paused');
        $this->assertDatabaseCount('network_print_jobs', 2);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('encaissements', 0);
    } finally {
        DB::setDefaultConnection($original);
        DB::purge('print_fixture');
        $maintenance->statement('DROP DATABASE IF EXISTS "' . $database . '" WITH (FORCE)');
        DB::purge('print_maintenance');
    }
})->skip(getenv('PRINT_POSTGRES_TEST') !== '1', 'Requires an explicitly enabled disposable PostgreSQL database.');
