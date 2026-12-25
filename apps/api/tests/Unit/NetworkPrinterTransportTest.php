<?php

declare(strict_types=1);

use App\Services\NetworkPrinterTransport;
use App\Services\NetworkPrintTransferException;

it('sends the exact binary ticket to a local fake TCP printer', function (): void {
    $host = gethostbyname(gethostname());
    expect(NetworkPrinterTransport::isPrivateAddress($host))->toBeTrue();
    $listener = stream_socket_server('tcp://' . $host . ':0', $code, $message);
    expect($listener)->not->toBeFalse();
    $port  = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
    $bytes = "\x1b\x40FAUX TICKET\n\x1d\x56\x42\x00";
    try {
        app(NetworkPrinterTransport::class)->send(['host' => $host, 'port' => $port, 'dots' => 576, 'cut' => true], $bytes);
        $client = stream_socket_accept($listener, 2);
        expect($client)->not->toBeFalse();
        stream_set_timeout($client, 2);
        expect(stream_get_contents($client))->toBe($bytes);
        fclose($client);
    } finally {
        fclose($listener);
    }
});

it('classifies a refused connection as a failure before any bytes were sent', function (): void {
    $host     = gethostbyname(gethostname());
    $listener = stream_socket_server('tcp://' . $host . ':0', $code, $message);
    $port     = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
    fclose($listener);
    try {
        app(NetworkPrinterTransport::class)->send(['host' => $host, 'port' => $port, 'dots' => 576, 'cut' => true], 'test');
        $this->fail('La connexion devait échouer.');
    } catch (NetworkPrintTransferException $error) {
        expect($error->uncertain)->toBeFalse();
        expect($error->getMessage())->toContain('Détail TCP : code ');
    }
});

it('delivers a formatted worker ticket to a fake local printer within three seconds', function (): void {
    $host     = gethostbyname(gethostname());
    $listener = stream_socket_server('tcp://' . $host . ':0', $code, $message);
    $port     = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
    try {
        $this->seed(Database\Seeders\RoleSeeder::class);
        $admin = App\Models\User::factory()->create();
        $admin->assignRole('admin');
        $endpoint = ['host' => $host, 'port' => $port, 'dots' => 576, 'cut' => true];
        App\Models\PrintConfiguration::current()->update(['mode' => 'network', 'printers' => ['caisse' => $endpoint, 'cuisine' => $endpoint]]);
        $job     = app(App\Services\NetworkPrintService::class)->testPrinter($admin, 'caisse', (string) Illuminate\Support\Str::uuid());
        $started = hrtime(true);
        $this->artisan('printing:work', ['destination' => 'caisse', '--once' => true])->assertSuccessful();
        $client = stream_socket_accept($listener, 1);
        expect($client)->not->toBeFalse();
        stream_set_timeout($client, 1);
        $bytes = stream_get_contents($client);
        fclose($client);
        $seconds = (hrtime(true) - $started) / 1_000_000_000;
        expect($seconds)->toBeLessThan(3);
        expect($job->fresh()->status)->toBe('sent');
        expect($bytes)->toStartWith("\x1b\x40\x1d\x76\x30\x00")->toEndWith("\x1d\x56\x42\x00");
        if ($directory = getenv('THERMAL_PREVIEW_DIR')) {
            if (! is_dir($directory)) {
                mkdir($directory, 0770, true);
            }
            file_put_contents($directory . '/latency.json', json_encode(['seconds' => $seconds, 'bytes' => strlen($bytes), 'target_seconds' => 3]));
        }
    } finally {
        fclose($listener);
    }
});
