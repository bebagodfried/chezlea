<?php

declare(strict_types=1);

use App\Models\NetworkPrintJob;
use App\Models\PrintConfiguration;
use App\Models\User;
use App\Services\NetworkPrinterTransport;
use App\Services\NetworkPrintService;
use Mockery\MockInterface;

it('rejects unknown destinations before starting', function (): void {
    $this->artisan('printing:work', ['destination' => 'inconnue', '--once' => true])->assertFailed();
});

it('picks up work after an idle poll within three seconds without a scheduler', function (): void {
    $this->mock(NetworkPrintService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('dispatchPending')->with(1, 'cuisine')->twice()->andReturn(0, 1);
    });
    $started = hrtime(true);
    $this->artisan('printing:work', ['destination' => 'cuisine', '--max-jobs' => 1])->assertSuccessful();
    expect((hrtime(true) - $started) / 1_000_000_000)->toBeLessThan(3);
});

it('processes only its destination and does not replay a completed job', function (): void {
    $this->seed(Database\Seeders\RoleSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $endpoint = ['host' => '192.168.1.50', 'port' => 9100, 'dots' => 576, 'cut' => true];
    PrintConfiguration::current()->update(['mode' => 'network', 'printers' => ['caisse' => $endpoint, 'cuisine' => [...$endpoint, 'host' => '192.168.1.51']]]);
    $service = app(NetworkPrintService::class);
    $service->testPrinter($admin, 'caisse', (string) Illuminate\Support\Str::uuid());
    $service->testPrinter($admin, 'cuisine', (string) Illuminate\Support\Str::uuid());
    $transport = Mockery::mock(NetworkPrinterTransport::class);
    $transport->shouldReceive('send')->once()->withArgs(fn ($ep, $bytes) => $ep['host'] === '192.168.1.50' && str_contains($bytes, "\x1d\x76\x30"))->andReturnNull();
    $this->app->instance(NetworkPrinterTransport::class, $transport);
    $this->artisan('printing:work', ['destination' => 'caisse', '--once' => true])->assertSuccessful();
    expect(NetworkPrintJob::where('destination', 'caisse')->value('status'))->toBe('sent');
    expect(NetworkPrintJob::where('destination', 'cuisine')->value('status'))->toBe('pending');
    $this->artisan('printing:work', ['destination' => 'caisse', '--once' => true])->assertSuccessful();
});
