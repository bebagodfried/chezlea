<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

class NetworkPrinterTransport
{
    public static function isPrivateAddress(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }
        $parts = array_map('intval', explode('.', $host));

        return $parts[0] === 10 || ($parts[0] === 172 && $parts[1] >= 16 && $parts[1] <= 31) || ($parts[0] === 192 && $parts[1] === 168);
    }

    /** @param array{host:string, port:int, dots:int, cut:bool} $endpoint */
    public function send(array $endpoint, string $bytes): void
    {
        if (! self::isPrivateAddress($endpoint['host']) || $endpoint['port'] < 1 || $endpoint['port'] > 65535 || strlen($bytes) > 2_000_000 || $bytes === '') {
            throw new InvalidArgumentException('Destination ou document invalide.');
        }
        $socket = @stream_socket_client('tcp://' . $endpoint['host'] . ':' . $endpoint['port'], $code, $message, 5);
        if ($socket === false) {
            throw new NetworkPrintTransferException(false, sprintf('code %d : %s', $code, trim($message)));
        }
        $writing = false;
        try {
            stream_set_timeout($socket, 5);
            stream_set_write_buffer($socket, 0);
            $offset   = 0;
            $deadline = microtime(true) + 15;
            while ($offset < strlen($bytes)) {
                if (microtime(true) >= $deadline) {
                    throw new NetworkPrintTransferException($writing);
                }
                $writing = true;
                $written = @fwrite($socket, substr($bytes, $offset, 16384));
                if ($written === false || $written === 0 || stream_get_meta_data($socket)['timed_out']) {
                    throw new NetworkPrintTransferException(true);
                }
                $offset += $written;
            }
            if (! @fflush($socket)) {
                throw new NetworkPrintTransferException(true);
            }
        } finally {
            fclose($socket);
        }
    }
}
