<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class SyncProtocol
{
    public const PATH = '/api/v1/sync/events';

    public const TABLES = ['users', 'articles', 'famillies', 'tables', 'orders', 'order_items', 'sessions_caisse', 'encaissements', 'paiements', 'mouvements_stock', 'annulations', 'remboursements', 'decaissements', 'evenements_audit', 'bons_preparation', 'impressions'];

    /** @param array<mixed> $data */
    public static function encode(array $data): string
    {
        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = self::normalize($value);
            }
        }
        unset($value);
        if (! array_is_list($data)) {
            ksort($data, SORT_STRING);
        }

        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @param array<mixed> $data
     * @return array<mixed>
     */
    private static function normalize(array $data): array
    {
        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = self::normalize($value);
            }
        }
        unset($value);
        if (! array_is_list($data)) {
            ksort($data, SORT_STRING);
        }

        return $data;
    }

    public static function signature(string $body, string $source, string $timestamp, ?string $requestHash = null): string
    {
        $configured = (string) config('sync.key');
        $key        = str_starts_with($configured, 'base64:') ? base64_decode(substr($configured, 7), true) : $configured;
        if (! is_string($key) || strlen($key) !== 32) {
            throw new RuntimeException('SYNC_SHARED_KEY doit contenir une clé de 32 octets.');
        }
        $context = $requestHash === null ? "POST\n" . self::PATH : "ACK\n" . $requestHash;

        return hash_hmac('sha256', "v1\n{$context}\n{$source}\n{$timestamp}\n" . hash('sha256', $body), $key);
    }
}
