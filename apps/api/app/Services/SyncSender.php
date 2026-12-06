<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EvenementSynchronisation;
use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

class SyncSender
{
    /** @return array{state: string, confirmed: int} */
    public function push(): array
    {
        if (config('sync.mode') !== 'local') {
            return ['state' => 'disabled', 'confirmed' => 0];
        }

        return Cache::store(config('sync.lock_store'))->lock('sync:push', 120)->get(fn (): array => $this->send()) ?: ['state' => 'busy', 'confirmed' => 0];
    }

    /** @return array{state: string, confirmed: int} */
    private function send(): array
    {
        $url     = (string) config('sync.remote_url');
        $parts   = parse_url($url);
        $testUrl = app()->environment('testing') && ($parts['scheme'] ?? '') === 'http' && ($parts['host'] ?? '') === '127.0.0.1';
        if (! is_array($parts) || (! $testUrl && ($parts['scheme'] ?? '') !== 'https') || empty($parts['host']) || ($parts['path'] ?? '') !== SyncProtocol::PATH || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('Configurez SYNC_REMOTE_URL avec une adresse HTTPS complète vers /api/v1/sync/events.');
        }
        $source = Setting::query()->where('key', 'sync_source_uuid')->value('value');
        if (! is_string($source) || ! Str::isUuid($source)) {
            throw new RuntimeException('Identifiant durable de cette installation absent.');
        }
        SyncProtocol::signature('', $source, (string) now()->timestamp);
        $pending = EvenementSynchronisation::query()->whereNull('confirme_le')->orderByRaw('CASE WHEN sequence IS NULL THEN 0 ELSE 1 END')->orderBy('sequence')->orderBy('id')->limit(50)->get();
        $batch   = [];
        $events  = [];
        foreach ($pending as $event) {
            if ($event->prochaine_tentative_le?->isFuture()) {
                break;
            }
            $envelope = $event->payload['envelope'] ?? null;
            if (! is_array($envelope) || ($envelope['source_uuid'] ?? null) !== $source || ($envelope['event_uuid'] ?? null) !== $event->uuid || (int) ($envelope['sequence'] ?? 0) !== (int) $event->sequence || (int) $event->sequence < 1) {
                if ($batch !== []) {
                    break;
                }
                $this->failed([$event], 'invalid_envelope');

                return ['state' => 'invalid_envelope', 'confirmed' => 0];
            }
            $candidate = ['schema_version' => 1, 'source_uuid' => $source, 'events' => [...$events, $envelope]];
            if (strlen(SyncProtocol::encode($candidate)) > (int) config('sync.max_bytes')) {
                if ($batch === []) {
                    $this->failed([$event], 'event_too_large');

                    return ['state' => 'event_too_large', 'confirmed' => 0];
                }
                break;
            }
            $batch[]  = $event;
            $events[] = $envelope;
        }
        if ($batch === []) {
            return ['state' => $pending->isEmpty() ? 'idle' : 'deferred', 'confirmed' => 0];
        }
        $body      = SyncProtocol::encode(['schema_version' => 1, 'source_uuid' => $source, 'events' => $events]);
        $timestamp = (string) now()->timestamp;
        try {
            $response = Http::connectTimeout(5)->timeout(15)->withoutRedirecting()->withOptions(['verify' => true])
                ->withHeaders(['Accept' => 'application/json', 'X-Sync-Source' => $source, 'X-Sync-Timestamp' => $timestamp, 'X-Sync-Signature' => SyncProtocol::signature($body, $source, $timestamp)])
                ->withBody($body, 'application/json')->post($url);
        } catch (ConnectionException) {
            $this->failed($batch, 'connection_failed');

            return ['state' => 'connection_failed', 'confirmed' => 0];
        }
        if ($response->status() !== 200) {
            $state = 'http_' . $response->status();
            $this->failed($batch, $state);

            return ['state' => $state, 'confirmed' => 0];
        }
        $expected = array_column($events, 'event_uuid');
        try {
            $ack = json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $ack = null;
        }
        if (strlen($response->body()) > (int) config('sync.max_bytes') || ! is_array($ack) || ($ack['schema_version'] ?? null) !== 1 || ($ack['source_uuid'] ?? null) !== $source || ($ack['request_sha256'] ?? null) !== hash('sha256', $body) || ($ack['accepted'] ?? null) !== $expected || ! hash_equals(SyncProtocol::signature($response->body(), $source, $timestamp, hash('sha256', $body)), $response->header('X-Sync-Response-Signature') ?? '')) {
            $this->failed($batch, 'invalid_ack');

            return ['state' => 'invalid_ack', 'confirmed' => 0];
        }
        EvenementSynchronisation::query()->whereIn('id', array_map(fn (EvenementSynchronisation $event): int => $event->id, $batch))->whereNull('confirme_le')->update(['statut' => 'confirme', 'confirme_le' => now(), 'prochaine_tentative_le' => null, 'erreur' => null, 'tentatives' => \Illuminate\Support\Facades\DB::raw('tentatives + 1')]);

        return ['state' => 'confirmed', 'confirmed' => count($batch)];
    }

    /** @param list<EvenementSynchronisation> $events */
    private function failed(array $events, string $code): void
    {
        foreach ($events as $event) {
            $attempt = $event->tentatives + 1;
            $event->forceFill(['statut' => 'en_attente', 'tentatives' => $attempt, 'erreur' => $code, 'prochaine_tentative_le' => now()->addSeconds(min(3600, 30 * (2 ** min($attempt - 1, 7))))])->save();
        }
    }
}
