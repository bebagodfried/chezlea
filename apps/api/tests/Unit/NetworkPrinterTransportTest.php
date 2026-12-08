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
    }
});
